# Déploiement

Cible : un serveur Linux, accessible **uniquement par Tailscale**. Le HTTPS est fourni par `tailscale serve`. Le serveur MCP et la PWA passent par la même adresse.

Exemples fictifs : remplacez `emploi` et `serveur-exemple` par vos valeurs.

## 1. Prérequis

- PHP 8.3 ou plus, avec les extensions de Symfony 7.4 : `ctype`, `iconv`, `pdo_sqlite`, `intl`, `mbstring`, `xml`, `zip`.
- Composer 2.
- Tailscale installé et connecté au réseau.

## 2. Installation du code

```bash
sudo mkdir -p /srv/emploi && sudo chown $USER /srv/emploi
git clone <url-du-depot> /srv/emploi/app
cd /srv/emploi/app
composer install --no-dev --optimize-autoloader
```

## 3. Configuration

```bash
cp .env.example .env
```

Adaptez ensuite les valeurs. Le `.env` n'est jamais versionné ; `.env.example` est générique et versionné.

Exemple de valeurs (fictives) :

```dotenv
APP_ENV=prod
APP_SECRET=remplacer-par-une-valeur-aleatoire
DATA_DIR=/srv/emploi/data
DATABASE_URL="sqlite:///${DATA_DIR}/emploi.db"
DEFAULT_URI=https://serveur-exemple.tailnet-exemple.ts.net
```

Générer `APP_SECRET` : `openssl rand -hex 32`.

**`DATA_DIR` doit être hors du dépôt**, par exemple `/srv/emploi/data`, avec les droits d'écriture pour l'utilisateur du service.

## 4. Base et migrations

```bash
mkdir -p /srv/emploi/data
APP_ENV=prod php bin/console doctrine:migrations:migrate --no-interaction
APP_ENV=prod php bin/console cache:clear
```

## 5. Serveur web : FrankenPHP

FrankenPHP est le choix le plus simple : un seul binaire, sans PHP-FPM ni Caddy séparés.

Documenté : `frankenphp php-server` sert le dossier courant. La racine se règle par `SERVER_ROOT` (défaut `public/`) et l'adresse par `SERVER_NAME`. `:80` ou `http://` désactive le HTTPS, ce qu'on veut derrière `tailscale serve`.

Lancer depuis la racine du projet :

```bash
SERVER_NAME=:8080 frankenphp php-server
```

Confirmer les options avec `frankenphp php-server --help`.
Source : <https://frankenphp.dev/docs/config/>

### Service systemd (serveur web)

`/etc/systemd/system/emploi-web.service` :

```ini
[Unit]
Description=VNTP Emploi (serveur web)
After=network.target

[Service]
User=emploi
WorkingDirectory=/srv/emploi/app
EnvironmentFile=/srv/emploi/app/.env
Environment=SERVER_NAME=:8080
ExecStart=/usr/bin/frankenphp php-server
Restart=on-failure

[Install]
WantedBy=multi-user.target
```

Le chemin `/usr/bin/frankenphp` dépend de l'installation : vérifiez-le avec `command -v frankenphp`.

## 6. Worker Messenger et Scheduler

Deux services : le worker traite les tâches asynchrones (transport `async`), le Scheduler lance les tâches planifiées (relances, veille), via le transport `scheduler_default`.

`/etc/systemd/system/emploi-worker.service` :

```ini
[Unit]
Description=VNTP Emploi (worker Messenger)
After=network.target

[Service]
User=emploi
WorkingDirectory=/srv/emploi/app
EnvironmentFile=/srv/emploi/app/.env
ExecStart=/usr/bin/php bin/console messenger:consume async --time-limit=3600
Restart=always

[Install]
WantedBy=multi-user.target
```

`/etc/systemd/system/emploi-scheduler.service` : même modèle, avec `Description=VNTP Emploi (Scheduler)` et `ExecStart=/usr/bin/php bin/console messenger:consume scheduler_default --time-limit=3600`.

Source : <https://symfony.com/doc/7.4/scheduler.html>

Activer :

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now emploi-web emploi-worker emploi-scheduler
```

## 7. HTTPS par Tailscale

```bash
sudo tailscale serve --bg --https=443 http://127.0.0.1:8080
tailscale serve status
```

L'application est joignable sur `https://serveur-exemple.tailnet-exemple.ts.net`, depuis les appareils de votre tailnet seulement. Le serveur MCP et la PWA utilisent cette même adresse.

## 8. Sauvegarde

Sauvegardez `DATA_DIR`. Pour SQLite, utilisez `.backup` (copie cohérente même si l'appli tourne) :

```bash
sqlite3 /srv/emploi/data/emploi.db ".backup '/srv/emploi/sauvegardes/emploi-$(date +%F).db'"
```

Conservez aussi les PDF générés, présents dans `DATA_DIR`. Une copie chiffrée hors du serveur est recommandée.

## 9. Mise à jour

```bash
cd /srv/emploi/app && git pull
composer install --no-dev --optimize-autoloader
APP_ENV=prod php bin/console doctrine:migrations:migrate --no-interaction
sudo systemctl restart emploi-web emploi-worker emploi-scheduler
```
