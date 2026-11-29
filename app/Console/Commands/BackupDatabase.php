<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Sauvegarde de la base MySQL/MariaDB (§ 3.5) : export compressé horodaté, rotation des anciennes copies.
 * Le mot de passe est transmis par variable d'environnement (jamais sur la ligne de commande).
 * Les fichiers privés (storage/app/private) sont à sauvegarder séparément (rsync, voir README).
 *
 * Exemple : php artisan zaoki:backup        (XAMPP : MYSQLDUMP_PATH=/opt/lampp/bin/mysqldump)
 */
class BackupDatabase extends Command
{
    protected $signature = 'zaoki:backup
        {--keep= : Nombre de jours de conservation (défaut : config zaoki.backup.keep_days)}
        {--routines : Inclure procédures et fonctions stockées (l\'application n\'en utilise pas)}';

    protected $description = 'Sauvegarde compressée de la base de données ZAOKI';

    public function handle(): int
    {
        $connection = config('database.connections.'.config('database.default'));

        if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error('Sauvegarde prise en charge uniquement pour MySQL / MariaDB.');

            return self::FAILURE;
        }

        $dir = config('zaoki.backup.directory');
        File::ensureDirectoryExists($dir, 0700);

        $file = $dir.'/zaoki-'.$connection['database'].'-'.now()->format('Ymd-His').'.sql.gz';

        $dump = new Process(array_values(array_filter([
            config('zaoki.backup.mysqldump'),
            '--host='.$connection['host'],
            '--port='.$connection['port'],
            '--user='.$connection['username'],
            '--single-transaction', '--quick', '--triggers', '--no-tablespaces',
            $this->option('routines') ? '--routines' : null,
            '--default-character-set=utf8mb4',
            $connection['database'],
        ])), null, ['MYSQL_PWD' => (string) $connection['password']], null, 1800);

        $out = gzopen($file, 'wb6');
        $dump->run(function (string $type, string $buffer) use ($out) {
            if ($type === Process::OUT) {
                gzwrite($out, $buffer);
            }
        });
        gzclose($out);

        if (! $dump->isSuccessful()) {
            File::delete($file);
            $this->error('Échec de la sauvegarde : '.trim($dump->getErrorOutput()));

            return self::FAILURE;
        }

        @chmod($file, 0600);
        $removed = $this->rotate($dir, (int) ($this->option('keep') ?? config('zaoki.backup.keep_days')));

        $this->info(sprintf('Sauvegarde créée : %s (%s Ko). %d ancienne(s) copie(s) supprimée(s).', $file, number_format(filesize($file) / 1024, 0, ',', ' '), $removed));

        return self::SUCCESS;
    }

    private function rotate(string $dir, int $keepDays): int
    {
        $limit = now()->subDays(max($keepDays, 1))->getTimestamp();
        $removed = 0;

        foreach (File::glob($dir.'/zaoki-*.sql.gz') as $old) {
            if (filemtime($old) < $limit) {
                File::delete($old);
                $removed++;
            }
        }

        return $removed;
    }
}
