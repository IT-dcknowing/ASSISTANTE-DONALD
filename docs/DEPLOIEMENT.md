# Déploiement sur le VPS

L'application tourne sur le VPS (après migration depuis AWS) : Ubuntu 24.04, Nginx, PHP 8.3-FPM, MySQL 8, Supervisor.

## 1. Système

```bash
sudo apt update && sudo apt install -y nginx mysql-server supervisor ufw fail2ban unzip git php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath php8.3-opcache
```
```bash
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

- SSH par clé uniquement (`PasswordAuthentication no`, `PermitRootLogin no`), fail2ban actif.
- `expose_php = Off` dans `/etc/php/8.3/fpm/php.ini`, OPcache activé (`opcache.validate_timestamps=0`).
- Base MySQL : utilisateur dédié avec droits limités à la base `donalde`, écoute sur `127.0.0.1` uniquement.

## 2. Application

```bash
cd /var/www && git clone <dépôt> donalde && cd donalde
```
```bash
composer install --no-dev --optimize-autoloader && npm ci && npm run build
```
```bash
cp .env.example .env && php artisan key:generate && chmod 600 .env
```

Dans `.env` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true`, `LOG_LEVEL=warning`, `DB_CONNECTION=mysql`, puis les clés (voir README).

```bash
php artisan migrate --force && php artisan db:seed --force && php artisan optimize
```
```bash
scripts/creer-acces.sh && rm scripts/acces.env
```

`scripts/acces.env` (jamais versionné) contient les deux accès initiaux : super administrateur et administrateur (KEYMAN Constant). Il est supprimé du serveur juste après.

Droits : propriétaire `www-data`, seuls `storage/` et `bootstrap/cache/` sont inscriptibles.

## 3. Nginx (HTTPS obligatoire)

```nginx
server {
    listen 443 ssl http2;
    server_name donalde.example.com;
    root /var/www/donalde/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/donalde.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/donalde.example.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;

    client_max_body_size 160m;   # dépôt de l'APK, fichiers de la discussion ; côté PHP : upload_max_filesize = post_max_size = 160M
    server_tokens off;
    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;

    location /build/ { expires 1y; add_header Cache-Control "public, immutable"; }
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
server { listen 80; server_name donalde.example.com; return 301 https://$host$request_uri; }
```

Certificat : `sudo certbot --nginx -d donalde.example.com`.

## 4. Tâches de fond

Planificateur (rituels 7 h, relances, 18 h 30, 21 h) — `crontab -e -u www-data` :

```
* * * * * cd /var/www/donalde && php artisan schedule:run >> /dev/null 2>&1
```

File d'attente (WhatsApp, e-mails) — `/etc/supervisor/conf.d/donalde.conf` :

```
[program:donalde-worker]
command=php /var/www/donalde/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
```

Agents (module Travaux) : ils travaillent chez Anthropic ; la file ne fait que relever leur avancement et répondre à leurs outils. Un seul processus suit donc plusieurs agents à tour de rôle. Leur nombre se règle par « Agents au travail en même temps » dans la console (ou `TRAVAUX_SIMULTANES`, 5 par défaut). Un second processus (`numprocs=2` et `process_name=%(program_name)s_%(process_num)02d`) est facultatif : il évite qu'un gros fichier en cours de dépôt retarde les e-mails.

## 5. Mise à jour

Sauvegardez la base, puis, dans le dossier de Donalde :

```bash
bash scripts/mettre-a-jour.sh
```

Le script récupère `main` (interface déjà compilée comprise), installe les bibliothèques PHP, puis lance `php artisan donalde:mise-a-jour` : ancien cache vidé, base à jour, mémoire de base chargée, nouveau cache, tâches de fond relancées. À la main, terminez toujours par `php artisan donalde:mise-a-jour`.

Un cache plus ancien que le code ou que le `.env` est retiré tout seul au démarrage (`bootstrap/cache_perime.php`) : une étape oubliée ne donne plus de page en erreur 500.

## 6. Sauvegardes

Chaque nuit : `mysqldump` + `storage/app`, chiffrés (age ou GPG) puis copiés hors du VPS ; 30 jours de rétention ; restauration testée chaque trimestre. Ne jamais sauvegarder `.env` en clair.
