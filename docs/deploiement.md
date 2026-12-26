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

Générer la clé maîtresse des secrets enregistrés et la sauvegarder hors du serveur avant de saisir une clé dans l'outil : voir [Chiffrement des secrets](../README.md#chiffrement-des-secrets).

**`DATA_DIR` doit être hors du dépôt**, par exemple `/srv/emploi/data`, avec les droits d'écriture pour l'utilisateur du service.

**Faites tourner l'application sous un utilisateur dédié**, sur un serveur où vous seul avez un compte. Les jetons des CLI d'IA (Claude Code, Mistral) leur sont passés par variable d'environnement, comme ces CLI le prévoient : sous Linux, seuls cet utilisateur et root peuvent les lire. Les clés Adzuna voyagent dans l'adresse des requêtes, comme l'impose leur API : n'enregistrez pas les adresses complètes si vous placez un proxy devant le serveur.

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

### Limiter la taille des requêtes vers /mcp

L'appli limite déjà la taille de chaque champ et le nombre de propositions en attente (50). Il reste utile de plafonner le corps des requêtes au niveau du serveur web : une requête énorme ne consomme alors ni mémoire ni CPU avant les validations de l'appli.

Avec `frankenphp php-server` (section 5), il n'y a pas de `Caddyfile` : seule la limite globale de PHP (`post_max_size`, 8 Mo par défaut) s'applique, à tout le site. Elle doit rester au-dessus de 5 Mo pour l'envoi des CV en PDF. Pour une limite propre à `/mcp`, lancez FrankenPHP avec un `Caddyfile` (`frankenphp run --config Caddyfile`, lancé depuis le même dossier ; adaptez `ExecStart`). La directive `request_body` demande un FrankenPHP construit sur Caddy 2.10 ou plus récent :

```caddyfile
:8080 {
    root public/
    request_body /mcp {
        max_size 1MB
    }
    php_server
}
```

nginx placé en proxy devant l'appli :

```nginx
location /mcp {
    client_max_body_size 1m;
    proxy_pass http://127.0.0.1:8080;
}
```

Une requête trop grosse reçoit une erreur 413 avant d'atteindre l'appli. Vérifiez la configuration avant de la recharger : `nginx -t` pour nginx ; pour FrankenPHP, relancez le service et lisez son journal (`journalctl -u emploi-web -n 50`) : une erreur de `Caddyfile` l'empêche de démarrer.

Sources : <https://caddyserver.com/docs/caddyfile/directives/request_body>, <https://frankenphp.dev/docs/config/>, <https://nginx.org/en/docs/http/ngx_http_core_module.html#client_max_body_size>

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
