# Mise à jour Congo Emploi → ZAOKI : traçabilité backend

Correspondance entre le **rapport de mise à jour du projet** et le backend. Le cahier des charges initial reste la
référence : rien n'a été retiré, les ajouts complètent l'existant.

Légende : ✅ en place · ➕ ajouté ou complété lors de la mise à jour · ⏳ hors backend ou à décider.

## 1. Changement de nom

| Point | État | Où |
|---|---|---|
| « Congo Emploi » → « ZAOKI » dans les messages, e-mails, SEO, commentaires | ➕ | `BaseNotification`, `config/zaoki.php`, `APP_NAME`, `SEO_SITE_NAME` |
| Configuration renommée | ➕ | `config/congo.php` → `config/zaoki.php` (`config('zaoki.…')`) |
| Commande renommée | ➕ | `congo:automation` → `zaoki:automation` |
| Adresses par défaut | ➕ | `admin@zaoki.local`, `support@zaoki.cg` (provisoire) |
| Nom de la base `congo_emploi`, dossier du dépôt | ⏳ conservés | Renommer impose de recréer la base : à faire au déploiement |
| Logo, domaine, e-mails pro, réseaux sociaux | ⏳ | Hors backend (`SEO_DEFAULT_IMAGE=/images/og-zaoki.png` attend le visuel) |
| Vérification OAPI / DANPI | ⏳ | Démarche juridique |

## 2. Fonctionnalités conservées

Toutes présentes et couvertes par les tests : comptes candidats et recruteurs, entreprises et vérification, offres
d'emploi et de stage, recherche, candidature, suivi, gestion par les recruteurs, entretiens, abonnements, quotas,
administration et modération, sécurité. Les candidats ne paient rien.

## 3. Compléments

### 3.1 Vérification et fiabilité

| Point | État | Détail |
|---|---|---|
| Procédure de vérification | ✅➕ | Dépôt → `pending` → examen de chaque justificatif → décision motivée et historisée |
| Justificatifs demandés | ➕ | RCCM obligatoire (configurable) ; NIU, attestation fiscale, pièce d'identité facultatifs ; liste publiée dans `GET /references` |
| Validation des offres avant publication | ✅ | Pré-modération systématique (`pending` → `published` / `rejected`) |
| Offres frauduleuses ou trompeuses | ➕ | Suspension conservatoire à 3 signalements ; sanctions à la résolution (offre, entreprise, compte) |
| Signalement par un candidat | ✅➕ | `POST /reports` ; anti-doublon ; l'auteur est informé de l'issue |

### 3.2 Candidatures et entretiens

| Point | État | Détail |
|---|---|---|
| Statuts de candidature | ✅ | Reçue, en cours d'examen, présélectionnée, entretien, retenue, refusée, retirée |
| Notifications au candidat | ✅ | Changement de statut, invitation, report, annulation, rappel |
| Consulter et trier les candidatures | ➕ | Filtres (statuts multiples, nom, ville, niveau, entretien) ; tri (récent, ancien, statut, nom) ; décompte par statut |
| Programmer un entretien | ✅ | Présentiel, téléphone, visio |
| Confirmer, reporter, annuler | ✅➕ | Le candidat confirme, demande un autre créneau ou **décline** ; le recruteur reporte ou **annule avec un motif** |
| Historique des échanges et décisions | ✅ | `application_status_histories` (notes internes masquées), entretiens, commentaires du candidat |

### 3.3 Abonnements et quotas

| Point | État | Détail |
|---|---|---|
| Formules d'abonnement | ➕ | Ponctuelle, Starter, Business, Enterprise (§ 4) |
| Nombre d'offres par formule | ➕ | 1 sur la période / 3 / 10 / sur mesure |
| Durée de publication | ➕ | 30 / 30 / 45 / 60 jours |
| Renouvellement et expiration | ➕ | Renouvellement à la suite de la période en cours ; relance 7 jours avant ; expiration notifiée |
| Paiements et factures | ➕ | Table `invoices`, numéro `ZAO-AAAA-NNNNNN`, paiement constaté par l'équipe (Mobile Money, virement, espèces) |
| Restrictions au quota atteint | ✅➕ | Soumission refusée avec message clair ; brouillon conservé ; sans formule = aucune soumission ; état visible sur `GET /companies/{id}/subscription` |

### 3.4 Notifications

Tous les événements listés par le rapport sont couverts (voir le tableau « Notifications » du README) : inscription,
décision sur l'entreprise, sur l'offre, candidature reçue, changement de statut, invitation et rappel d'entretien,
expiration d'offre et de formule. Canaux : plateforme + e-mail ; SMS prévu dans `BaseNotification::via()` (⏳ fournisseur).

### 3.5 Sécurité et protection des données

| Point | État | Détail |
|---|---|---|
| Protection des comptes | ✅➕ | Verrouillage après 5 échecs, limitation de débit, déconnexion de tous les appareils, alerte au changement de mot de passe |
| Rôles et autorisations | ✅ | Rôles + permissions + policies par ressource et par entreprise |
| Mots de passe | ✅➕ | bcrypt, 8 caractères min. lettres + chiffres ; changement avec l'ancien mot de passe |
| Informations personnelles | ✅➕ | Profil privé par défaut, fichiers privés, export JSON `GET /me/export` |
| Sauvegarde | ➕ | `php artisan zaoki:backup` chaque nuit, rotation 14 jours |
| Journalisation | ✅➕ | `audit_logs` étendu (compte, mot de passe, export, suppression, paiements, sanctions) |
| Suppression / modification du compte | ➕ | `PATCH /me`, `DELETE /me`, anonymisation après 365 jours (à valider juridiquement) |

## 4. Modèle économique

Tarifs du rapport chargés par `PlanSeeder` et publiés sur `GET /plans`. À valider avant le lancement commercial.

## 5 à 7. Plateformes, positionnement, documents

L'API REST est commune au web, au mobile (Android, iOS) et au bureau : les différences relèvent des interfaces (⏳ hors
backend). Documents mis à jour dans ce dépôt : README, [dossier de conception](conception/README.md) (règles RG23 à RG32,
MCD, MLD/MPD générés, classes, états, cas d'utilisation).

## Tests

`tests/Feature/Api/SubscriptionBillingTest.php` et `tests/Feature/Api/ZaokiFollowUpTest.php` couvrent les ajouts ; les
tests existants ont été adaptés aux nouvelles formules.
