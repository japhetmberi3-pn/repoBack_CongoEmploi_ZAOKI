#!/usr/bin/env bash
# Finalise la sécurisation du MySQL de XAMPP (nécessite les droits administrateur).
#   sudo bash docs/securite/finaliser-mysql.sh
#
# 1. MySQL n'écoute plus que la machine locale (avant : tout le réseau, port 3307).
# 2. phpMyAdmin demande un identifiant et un mot de passe (avant : connexion automatique en root sans mot de passe).
# 3. Redémarrage de MySQL.
# Le mot de passe root n'est PAS changé ici : d'autres projets (eduverse, devis_leads_api, laravel) l'utilisent
# peut-être sans mot de passe. Voir la fin de docs/securite/securiser-mysql.sql.
set -euo pipefail

MYCNF=/opt/lampp/etc/my.cnf
PMA=/opt/lampp/phpmyadmin/config.inc.php

[ "$(id -u)" -eq 0 ] || { echo "Lancez ce script avec sudo."; exit 1; }

[ -e "$MYCNF.avant-zaoki" ] || cp "$MYCNF" "$MYCNF.avant-zaoki"
[ -e "$PMA.avant-zaoki" ] || cp "$PMA" "$PMA.avant-zaoki"

# 1. bind-address = 127.0.0.1 dans la section [mysqld]
if grep -qE '^\s*bind-address' "$MYCNF"; then
  sed -i -E 's/^\s*bind-address\s*=.*/bind-address = 127.0.0.1/' "$MYCNF"
else
  sed -i '0,/^\[mysqld\]/s//[mysqld]\nbind-address = 127.0.0.1/' "$MYCNF"
fi

# 2. phpMyAdmin : formulaire de connexion au lieu de la connexion automatique root
SECRET=$(head -c 32 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 32)
sed -i -E "s/\\\$cfg\['Servers'\]\[\\\$i\]\['auth_type'\] = '[a-z]+';/\$cfg['Servers'][\$i]['auth_type'] = 'cookie';/" "$PMA"
sed -i -E "s/\\\$cfg\['Servers'\]\[\\\$i\]\['AllowNoPassword'\] = true;/\$cfg['Servers'][\$i]['AllowNoPassword'] = false;/" "$PMA"
# Clé de chiffrement des cookies phpMyAdmin : celle livrée par XAMPP est publique, on la remplace
sed -i -E "s/(\\\$cfg\['blowfish_secret'\] = )'[^']*'/\1'$SECRET'/" "$PMA"

# 3. Redémarrage
/opt/lampp/xampp stopmysql
/opt/lampp/xampp startmysql

echo
echo "Vérification (doit afficher 127.0.0.1:3307) :"
ss -ltn | grep 3307 || true
echo "Sauvegardes : $MYCNF.avant-zaoki et $PMA.avant-zaoki"
