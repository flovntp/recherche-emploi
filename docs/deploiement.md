# Déploiement sur un serveur (Docker + Tailscale)

Cette page décrit le dispositif technique. Pour l'installation pas à pas, voir la section « Installer VNTP Emploi » du [README](../README.md).

Cible : un serveur Linux (Debian ou Ubuntu) où l'appli tourne dans Docker. Elle n'est joignable que par Tailscale, en HTTPS, à `https://emploi.<tailnet>.ts.net`. **Aucun port n'est publié** sur le serveur : ni l'appli, ni la base.

Exemples fictifs : remplacez `VOTRE-TAILNET` et `utilisateur@adresse-du-serveur` par vos valeurs.

## 1. Ce qu'il faut

- Un serveur Linux avec un accès SSH par clé, et `sudo` sans mot de passe.
- Docker avec le plugin `docker compose`, et `rsync` et `openssl`.
- Un compte Tailscale, avec MagicDNS et HTTPS Certificates activés.
- Sur l'ordinateur d'où vous déployez : Mac ou Linux, avec `git`, `ssh` et `rsync`.

## 2. Le script `deploy-vps.sh`

Il s'exécute **sur votre ordinateur**, dans le dépôt cloné. Il exige `EMPLOI_VPS=utilisateur@hote` (hôte SSH du serveur).

Il envoie le **dernier commit** (`HEAD`), pas l'arbre de travail : un changement non commité ne part pas. Les fichiers arrivent dans `~/emploi/incoming/` sur le serveur, puis `vps/remote-deploy.sh` s'exécute là-bas.

| Commande | Effet |
|----------|-------|
| `./deploy-vps.sh` | Déploie seulement si le code a changé depuis le dernier déploiement (marqueur `.deployed-emploi-vps`). Ne fait rien la première fois : le script l'indique et s'arrête. Les changements qui ne touchent que `docs/`, `tests/` ou `README.md` ne déclenchent rien. |
| `./deploy-vps.sh --force` | Déploie même sans changement. C'est le premier déploiement, une fois `~/emploi/.env` rempli. |
| `./deploy-vps.sh --files` | Installe seulement les fichiers (compose, Dockerfile, `docker/`, `.env`). Rien ne démarre. C'est la première étape. |

Le déploiement complet, sur le serveur :

1. reconstruit l'image `emploi-php` avec les correctifs Debian du jour (`--pull`, `DEBIAN_REFRESH` = date du jour) ;
2. télécharge les images de `database` et `tailscale` ;
3. range le code courant dans `~/emploi/app.previous/` (s'il existe), puis copie le nouveau code dans `~/emploi/app/` ;
4. lance `composer install --no-dev`, `importmap:install` et `asset-map:compile` ;
5. applique les migrations (sauf lors d'un simple retour arrière) ;
6. vide et réchauffe le cache de production ;
7. démarre les conteneurs (`docker compose up -d --remove-orphans`) et attend que `php` soit sain ;
8. redémarre `php` et `worker`.

Le journal complet est écrit dans `~/emploi/.deploy.log`.

## 3. Le fichier `~/emploi/.env`

Créé une fois par `--files`, en mode 600. Il contient les secrets du serveur : ne le copiez pas, ne le commitez pas.

| Variable | Rôle |
|----------|------|
| `EMPLOI_APP_ENV` | `prod`. |
| `EMPLOI_APP_SECRET` | Secret Symfony (64 caractères hexadécimaux), généré par le script. |
| `EMPLOI_APP_CLE_SECRETS` | Clé de chiffrement des secrets saisis dans l'appli (32 octets en base64). À sauvegarder : sans elle, ces secrets sont perdus. |
| `EMPLOI_DEFAULT_URI` | Adresse de l'appli, `https://emploi.<tailnet>.ts.net`. À remplir avant le premier `--force`. |
| `EMPLOI_APP_TIMEZONE` | `Europe/Paris` par défaut. |
| `MCP_HOTES_AUTORISES` | Hôtes supplémentaires acceptés par `/mcp`, séparés par des virgules. Vide : seul l'hôte de `EMPLOI_DEFAULT_URI`. |
| `EMPLOI_DB_PASSWORD` | Mot de passe de PostgreSQL, généré par le script. |
| `TS_AUTHKEY` | Clé Tailscale, utilisée au premier démarrage du nœud seulement. La vider ensuite. |

Les réglages facultatifs (Adzuna, France Travail, MCP, etc.) se saisissent dans l'appli, où ils sont chiffrés en base. Une variable présente mais vide écrase la valeur saisie : ne la laissez pas vide.

## 4. Conteneurs et volumes

Le projet Compose s'appelle `emploi`. Les fichiers qui le décrivent sont dans `~/emploi` : `compose.yaml` (partie commune) et `compose.override.yaml` (partie serveur, copié de `vps/`).

| Service | Rôle | Remarques |
|---------|------|-----------|
| `php` | FrankenPHP (Caddy) sur le port 8080 du conteneur | Healthcheck sur `/healthz`. Code monté depuis `~/emploi/app`. |
| `worker` | Planificateur `scheduler_default` | Relancé par Docker toutes les heures (`--time-limit=3600`). |
| `database` | PostgreSQL 17 | Jamais publié. Seul le projet y accède. |
| `tailscale` | Nœud « emploi » du tailnet | Sert `/` en HTTPS vers `php:8080` (`tailscale-serve.json`). |

Volumes Docker (préfixés par `emploi_`) :

- `emploi_data` : dossier de données de l'appli (`/var/lib/emploi`) : PDF générés ou importés, et `instance.conf` (secrets générés au premier démarrage).
- `emploi_claude` : connexion de la CLI Claude, gardée entre les mises à jour.
- `emploi_database_data` : base PostgreSQL.
- `emploi_tailscale-state` : identité du nœud Tailscale.

Limites de taille, dans `docker/Caddyfile` : 12 Mo pour les requêtes (envoi des CV en PDF), 1 Mo pour `/mcp`. L'API d'administration de Caddy est désactivée.

## 5. Accès et sécurité

- **Aucun port publié.** L'appli est joignable seulement depuis le tailnet. Le HTTPS vient du nœud Tailscale.
- **Clé Tailscale.** `TS_AUTHKEY` ne sert qu'au premier démarrage du nœud. Videz-la une fois le nœud connecté.
- **Jeton de la CLI d'IA.** Si `CLAUDE_CODE_OAUTH_TOKEN` est défini, il est passé par l'environnement du conteneur. Il reste visible pour quiconque peut lancer `docker` sur le serveur.
- **Clé Adzuna.** Elle voyage dans l'adresse des requêtes vers Adzuna, comme l'impose leur API. N'enregistrez pas les adresses complètes si vous placez un proxy devant le serveur.
- **Journal d'accès.** Caddy écrit en JSON sur la sortie standard (`docker compose logs php`). Le Referer est retiré et le healthcheck ignoré.
- **En-têtes.** HSTS, `nosniff`, `X-Frame-Options: DENY` et une politique de permissions sont posés par Caddy.

## 6. Retour arrière et échecs

Si le déploiement échoue **après** le remplacement du code, le script remet `~/emploi/app.previous/` et redémarre. Il l'indique dans le message d'erreur.

- Les migrations déjà appliquées **ne sont pas annulées**.
- Si l'échec survient avant le remplacement du code, l'appli tourne toujours sur la version précédente.
- Si le retour arrière échoue, l'appli peut être arrêtée : voir l'état avec `docker compose ps`.

## 7. Journaux et état

Sur le serveur, dans `~/emploi` :

```bash
docker compose ps
```

```bash
docker compose logs -f php
```

Le journal de déploiement est `~/emploi/.deploy.log`. Ctrl+C quitte `logs -f` sans arrêter l'appli.

## 8. Sauvegarde

**Il n'y a pas de sauvegarde automatique de la base pour l'instant.** Les données sont dans les volumes `emploi_database_data` et `emploi_data` ; une sauvegarde reste à mettre en place par vos soins.

## 9. Mise à jour

Sur l'ordinateur, dans le dépôt cloné, avec `EMPLOI_VPS` défini :

```bash
git pull
```

```bash
./deploy-vps.sh
```

Le script ne déploie que si le code a changé. En cas d'échec, il revient à la version précédente (section 6).
