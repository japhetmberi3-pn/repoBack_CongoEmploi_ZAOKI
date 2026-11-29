-- =====================================================================
-- Sécurisation de MySQL / MariaDB pour ZAOKI
-- Lancer :  /opt/lampp/bin/mysql -h 127.0.0.1 -P 3307 -u root < docs/securite/securiser-mysql.sql
-- AVANT de lancer : remplacer les deux mots de passe ci-dessous (20 caractères ou plus).
-- APRÈS : mettre DB_USERNAME=zaoki_app et DB_PASSWORD=... dans .env, puis php artisan config:clear.
-- =====================================================================

-- 1. Compte dédié à l'application, limité à ses deux bases (jamais root).
--    Il peut lancer les migrations (CREATE, ALTER, INDEX…) mais n'a aucun droit global :
--    pas d'accès aux autres bases, aux comptes MySQL, aux fichiers du serveur (FILE) ni à SUPER.
CREATE USER IF NOT EXISTS 'zaoki_app'@'127.0.0.1' IDENTIFIED BY 'A_REMPLACER_mot_de_passe_application';
CREATE USER IF NOT EXISTS 'zaoki_app'@'localhost' IDENTIFIED BY 'A_REMPLACER_mot_de_passe_application';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES, TRIGGER
    ON zaoki.* TO 'zaoki_app'@'127.0.0.1', 'zaoki_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES, TRIGGER
    ON zaoki_test.* TO 'zaoki_app'@'127.0.0.1', 'zaoki_app'@'localhost';

-- En production, séparer : un compte « migration » (droits ci-dessus) utilisé au déploiement,
-- et un compte « exécution » limité à SELECT, INSERT, UPDATE, DELETE, LOCK TABLES.

-- 2. Supprimer le compte anonyme (connexion sans identifiant).
DROP USER IF EXISTS ''@'localhost';
DROP USER IF EXISTS ''@'japhet';

-- 3. Donner un mot de passe à root (XAMPP le livre sans mot de passe).
--    Ensuite, phpMyAdmin XAMPP demandera ce mot de passe (ou mettre à jour /opt/lampp/phpmyadmin/config.inc.php).
ALTER USER 'root'@'localhost' IDENTIFIED BY 'A_REMPLACER_mot_de_passe_root';
ALTER USER 'root'@'127.0.0.1' IDENTIFIED BY 'A_REMPLACER_mot_de_passe_root';
ALTER USER 'root'@'::1' IDENTIFIED BY 'A_REMPLACER_mot_de_passe_root';

FLUSH PRIVILEGES;

-- 4. Hors SQL — n'écouter que la machine locale. Dans /opt/lampp/etc/my.cnf, section [mysqld] :
--        bind-address = 127.0.0.1
--    puis : sudo /opt/lampp/lampp restartmysql
--    Vérification : ss -ltn | grep 3307   →  doit afficher 127.0.0.1:3307 et non *:3307
