<?php

// Génère MLD et MPD (Markdown) à partir de information_schema
$outDir = __DIR__;
// Identifiants lus dans .env (jamais de compte root codé en dur)
$env = [];
foreach (file(dirname(__DIR__, 2).'/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (preg_match('/^\s*([A-Z_]+)\s*=\s*"?(.*?)"?\s*$/', $line, $m)) {
        $env[$m[1]] = $m[2];
    }
}
$db = $env['DB_DATABASE'] ?? 'zaoki';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=information_schema;charset=utf8mb4', $env['DB_HOST'] ?? '127.0.0.1', $env['DB_PORT'] ?? '3307'),
    $env['DB_USERNAME'] ?? 'root',
    $env['DB_PASSWORD'] ?? '',
);
$technical = ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations', 'sessions', 'password_reset_tokens', 'personal_access_tokens'];

$groups = [
    'Comptes et droits' => ['users', 'roles', 'permissions', 'permission_role', 'role_user'],
    'Référentiels' => ['departments', 'cities', 'sectors', 'skills', 'settings'],
    'Candidats' => ['candidate_profiles', 'educations', 'experiences', 'candidate_languages', 'certifications', 'candidate_skills', 'resumes'],
    'Entreprises' => ['companies', 'company_users', 'company_documents', 'company_verifications'],
    'Offres' => ['job_offers', 'job_skills', 'job_offer_status_histories', 'saved_job_offers'],
    'Candidatures et entretiens' => ['applications', 'application_status_histories', 'interviews'],
    'Administration' => ['notifications', 'reports', 'report_actions', 'plans', 'subscriptions', 'subscription_histories', 'invoices', 'audit_logs'],
];

$cols = [];
foreach ($pdo->query("SELECT TABLE_NAME t, COLUMN_NAME c, COLUMN_TYPE ty, IS_NULLABLE n, COLUMN_DEFAULT d, COLUMN_KEY k, EXTRA e FROM COLUMNS WHERE TABLE_SCHEMA='$db' ORDER BY TABLE_NAME, ORDINAL_POSITION") as $r) {
    $cols[$r['t']][] = $r;
}
$pk = [];
foreach ($pdo->query("SELECT TABLE_NAME t, COLUMN_NAME c FROM KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='$db' AND CONSTRAINT_NAME='PRIMARY' ORDER BY ORDINAL_POSITION") as $r) {
    $pk[$r['t']][] = $r['c'];
}
$fk = [];
foreach ($pdo->query("SELECT k.TABLE_NAME t, k.COLUMN_NAME c, k.REFERENCED_TABLE_NAME rt, k.REFERENCED_COLUMN_NAME rc, r.DELETE_RULE dr FROM KEY_COLUMN_USAGE k JOIN REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA='$db' AND k.REFERENCED_TABLE_NAME IS NOT NULL") as $r) {
    $fk[$r['t']][$r['c']] = $r;
}
$idx = [];
foreach ($pdo->query("SELECT TABLE_NAME t, INDEX_NAME i, NON_UNIQUE nu, INDEX_TYPE it, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cs FROM STATISTICS WHERE TABLE_SCHEMA='$db' GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE, INDEX_TYPE") as $r) {
    $idx[$r['t']][] = $r;
}
$tables = array_keys($cols);
$domain = array_merge(...array_values($groups));
$missing = array_diff($tables, $domain, $technical);
if ($missing) {
    fwrite(STDERR, 'Tables non classées : '.implode(', ', $missing)."\n");
    exit(1);
}

$rule = ['CASCADE' => 'suppression en cascade', 'SET NULL' => 'mise à NULL', 'RESTRICT' => 'suppression interdite', 'NO ACTION' => 'suppression interdite'];

// ---------- MLD
$m = "# MLD — Modèle logique des données\n\n";
$m .= 'Généré depuis la base `zaoki` le '.date('d/m/Y').". Notation Merise : <u>clé primaire</u> soulignée, `#clé_étrangère` précédée d'un dièse (→ table référencée).\n\n";
$m .= "> Ne pas modifier à la main : relancer `php docs/conception/generer-schema.php` après chaque migration.\n\n";
foreach ($groups as $g => $ts) {
    $m .= "## $g\n\n";
    foreach ($ts as $t) {
        $parts = [];
        foreach ($cols[$t] as $c) {
            $n = $c['c'];
            $isPk = in_array($n, $pk[$t] ?? [], true);
            $f = $fk[$t][$n] ?? null;
            $label = $f ? "#$n" : $n;
            $label = $isPk ? "<u>$label</u>" : $label;
            if ($f) {
                $label .= " → {$f['rt']}";
            }
            $parts[] = $label;
        }
        $m .= "- **$t** (".implode(', ', $parts).")\n";
    }
    $m .= "\n";
}
$m .= "## Tables techniques Laravel\n\n".implode(', ', array_map(fn ($t) => "`$t`", $technical)).". Elles servent au framework (cache, file d'attente, sessions, jetons) et ne portent pas de règle métier.\n";
file_put_contents("$outDir/03-merise-mld.md", $m);

// ---------- MPD
$p = "# MPD — Modèle physique des données (MySQL / MariaDB)\n\n";
$p .= 'Généré depuis la base `zaoki` le '.date('d/m/Y').". Moteur InnoDB, jeu de caractères `utf8mb4_unicode_ci`, dates en UTC.\n\n";
$p .= "> Ne pas modifier à la main : relancer `php docs/conception/generer-schema.php` après chaque migration.\n\n";
foreach ($groups as $g => $ts) {
    $p .= "## $g\n\n";
    foreach ($ts as $t) {
        $p .= "### `$t`\n\n| Colonne | Type | NULL | Défaut | Clé |\n| --- | --- | --- | --- | --- |\n";
        foreach ($cols[$t] as $c) {
            $key = in_array($c['c'], $pk[$t] ?? [], true) ? 'PK' : '';
            if (isset($fk[$t][$c['c']])) {
                $f = $fk[$t][$c['c']];
                $key .= ($key ? ', ' : '')."FK → {$f['rt']}.{$f['rc']}";
            }
            $def = $c['d'] === null || $c['d'] === 'NULL' ? '' : '`'.trim($c['d'], "'").'`';
            if (str_contains($c['e'], 'auto_increment')) {
                $def = 'auto';
            }
            $p .= "| `{$c['c']}` | `{$c['ty']}` | ".($c['n'] === 'YES' ? 'oui' : 'non')." | $def | $key |\n";
        }
        $extra = [];
        foreach ($idx[$t] ?? [] as $i) {
            if ($i['i'] === 'PRIMARY') {
                continue;
            }
            $kind = $i['it'] === 'FULLTEXT' ? 'FULLTEXT' : ($i['nu'] == 0 ? 'UNIQUE' : 'INDEX');
            $extra[] = "$kind (".str_replace(',', ', ', $i['cs']).')';
        }
        foreach ($fk[$t] ?? [] as $c => $f) {
            $extra[] = "FK `$c` → `{$f['rt']}` : ".($rule[$f['dr']] ?? $f['dr']);
        }
        if ($extra) {
            $p .= "\nIndex et contraintes : ".implode(' · ', array_unique($extra)).".\n";
        }
        $p .= "\n";
    }
}
file_put_contents("$outDir/04-merise-mpd.md", $p);
echo count($domain).' tables métier, '.count($technical)." techniques\n";
