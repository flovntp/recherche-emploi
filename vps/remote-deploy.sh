#!/bin/bash
# Exécuté SUR LE VPS, depuis ~/emploi, appelé par ../deploy-vps.sh une fois le
# commit copié dans ~/emploi/incoming (app/, vps/) :
#   remote-deploy.sh files             les fichiers compose, le Dockerfile,
#                                      docker/ et ~/emploi/.env seulement
#                                      (première installation, rien ne démarre)
#   remote-deploy.sh deploy <commit>   le déploiement complet
# Le déploiement : image reconstruite (correctifs Debian du jour), code
# remplacé, Composer, AssetMapper, migrations, conteneurs mis à jour et php
# redémarré. En cas d'échec, le code précédent (app.previous/) est remis.
# Emploi n'est joignable que par Tailscale : https://emploi.<tailnet>.ts.net.
set -eEuo pipefail
cd ~/emploi

MODE=${1:?usage : remote-deploy.sh files|deploy <commit>}
HEAD=${2:-}
IN=incoming
COMPOSE="docker compose"
CLI="$COMPOSE run --rm -T --no-deps -u www-data php"
PHP_CONTAINER=emploi-php-1
TS_CONTAINER=emploi-tailscale-1

# Les fichiers du commit ne remplacent jamais ce que le serveur fabrique ou
# garde : dépendances, cache, assets compilés, .env de Symfony (hors de git).
APP_EXCLUDES=(
    --exclude=/vendor/ --exclude=/var/ --exclude=/.env --exclude=/.env.local
    --exclude=/public/assets/ --exclude=/assets/vendor/
)
SNAPSHOT_EXCLUDES=(
    --exclude=/var/ --exclude=/.env --exclude=/.env.local
)

fail() {
    echo "✗ $*" >&2
    exit 1
}

# env_value <fichier> <nom> : une valeur d'un fichier .env, sans ses guillemets.
env_value() {
    sed -n "s/^$2=//p" "$1" 2>/dev/null | tail -n 1 | tr -d "\"'"
}

# make_env : créé une fois, avec les secrets générés ici. APP_CLE_SECRETS est
# au format de ChiffreurSecrets : 32 octets aléatoires en base64 (comme
# `php bin/console app:secrets:generer-cle`).
make_env() {
    [ -f .env ] && return 0
    local host_name
    host_name=$(hostname -s)
    umask 077
    cat > .env <<ENV
# Réglages d'Emploi sur le VPS (mode 600). Créé par remote-deploy.sh.
EMPLOI_APP_ENV=prod
EMPLOI_APP_SECRET=$(openssl rand -hex 32)
# Clé maîtresse du chiffrement des secrets saisis dans l'appli. À RECOPIER dans
# un gestionnaire de mots de passe : sans elle, les secrets enregistrés en base
# (clés Adzuna, jeton Claude, jeton MCP…) sont perdus. Ne la changer que par
# php bin/console app:secrets:rotation.
EMPLOI_APP_CLE_SECRETS=$(openssl rand -base64 32)
# Adresse de l'instance sur le tailnet, à REMPLIR : https://emploi.<tailnet>.ts.net
EMPLOI_DEFAULT_URI=
EMPLOI_APP_TIMEZONE=Europe/Paris
# Hôtes supplémentaires acceptés par /mcp, séparés par des virgules (adresse
# Tailscale 100.x.y.z, nom court). Vide : seul l'hôte de EMPLOI_DEFAULT_URI.
MCP_HOTES_AUTORISES=
# Base PostgreSQL du projet (jamais publiée) ; nom et utilisateur : emploi par défaut.
EMPLOI_DB_PASSWORD=$(openssl rand -hex 24)
# Clé d'authentification Tailscale (étiquetée), pour le premier démarrage du nœud « emploi » seulement (la vider ensuite).
TS_AUTHKEY=
ENV
    echo "emploi : ~/emploi/.env créé (machine ${host_name})."
    echo "  1. Recopiez EMPLOI_APP_CLE_SECRETS dans un gestionnaire de mots de passe."
    echo "  2. Renseignez TS_AUTHKEY et EMPLOI_DEFAULT_URI avant le premier déploiement (--force)."
}

# install_files : tout sauf le code de l'appli, depuis incoming/.
install_files() {
    [ -d "$IN/vps" ] || fail "~/emploi/incoming manque : lancez deploy-vps.sh depuis le Mac."
    rsync -rlt --delete "$IN/app/docker/" docker/
    rsync -rlt "$IN/app/compose.yaml" "$IN/app/Dockerfile" "$IN/app/.dockerignore" ./
    rsync -rlt "$IN/vps/compose.override.yaml" "$IN/vps/tailscale-serve.json" "$IN/vps/remote-deploy.sh" ./
    chmod +x remote-deploy.sh
    make_env
    chmod 600 .env
}

check_prerequisites() {
    local default_uri
    default_uri=$(env_value .env EMPLOI_DEFAULT_URI)
    [ -n "$default_uri" ] || fail "EMPLOI_DEFAULT_URI est vide dans ~/emploi/.env."
    if ! docker volume inspect emploi_tailscale-state >/dev/null 2>&1 && ! grep -q '^TS_AUTHKEY=.\+' .env; then
        echo "! Le nœud « emploi » n'a jamais rejoint le tailnet et TS_AUTHKEY est vide dans ~/emploi/.env : l'appli ne sera pas joignable." >&2
    fi
}

# ensure_symfony_env : le .env de Symfony n'est pas dans git et Dotenv plante
# sans lui. Vide (la configuration vient de l'environnement des conteneurs) ;
# jamais écrasé, jamais supprimé par le rsync.
ensure_symfony_env() {
    sudo test -f app/.env && return 0
    printf '# Fichier exigé par Symfony Dotenv. Vide : la configuration vient de l'"'"'environnement des conteneurs.\n' \
        | sudo tee app/.env >/dev/null
    sudo chown 33:33 app/.env
}

wait_healthy() {
    local _
    for _ in $(seq 1 45); do
        [ "$(docker inspect -f '{{.State.Health.Status}}' "$PHP_CONTAINER" 2>/dev/null)" = healthy ] && return 0
        sleep 2
    done
    $COMPOSE logs --tail 40 php >&2
    fail "$PHP_CONTAINER n'est pas sain (ses journaux sont ci-dessus : les migrations passent avant qu'il serve)."
}

# Sans API d'administration (pas de mode worker), on recharge par un redémarrage.
reload() {
    $COMPOSE restart php worker
    wait_healthy
}

# steps <migrations : 1|0>
steps() {
    $COMPOSE run --rm -T --no-deps -u root php sh -c '
        # Le conteneur Symfony compilé part ; pools/app reste : l'\''état du planificateur y est.
        [ ! -d var/cache/prod ] || find var/cache/prod -mindepth 1 -maxdepth 1 ! -name pools -exec rm -rf {} +
        rm -rf var/cache/prod/pools/system
        for d in vendor var public/assets assets/vendor /var/lib/emploi; do
            mkdir -p "$d"
            [ "$(stat -c %u "$d")" = 33 ] || chown -R 33:33 "$d"
        done'
    $CLI composer install --no-interaction --no-dev --optimize-autoloader
    # assets/vendor est ignoré par git : absent du commit, on le recrée.
    $CLI php bin/console importmap:install --env=prod --no-debug
    $CLI php bin/console asset-map:compile --env=prod --no-debug
    if [ "$1" = 1 ]; then
        $COMPOSE up -d --wait database
        $CLI php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --env=prod
    fi
    $CLI php bin/console cache:warmup --env=prod --no-debug
    $COMPOSE up -d --remove-orphans
    wait_healthy
    reload
}

rollback() {
    echo "Retour au code précédent…" >&2
    sudo rsync -a --delete "${SNAPSHOT_EXCLUDES[@]}" app.previous/ app/
    steps 0
}

on_failure() {
    local command=$1 line=$2 outcome
    trap - ERR
    set +e
    command=$(printf '%s' "$command" | sed -E 's/^\$CLI //; s/^\$COMPOSE //' | cut -c1-120)
    if [ "$PREVIOUS" = 1 ] && [ "$SWAPPED" = 1 ]; then
        if ( set -e; rollback ) >&2; then
            outcome="Retour à la version précédente : Emploi tourne de nouveau (les migrations déjà appliquées ne sont pas annulées)."
        else
            outcome="Retour arrière échoué : Emploi est peut-être arrêtée (docker compose ps dans ~/emploi)."
        fi
    elif [ "$SWAPPED" = 0 ]; then
        outcome="Le code n'a pas été remplacé : Emploi tourne toujours sur la version précédente."
    else
        outcome="Pas de version précédente : Emploi est peut-être arrêtée."
    fi
    echo "Déploiement échoué. Ligne $line : $command. $outcome" >&2
    exit 1
}

# tailnet_url : l'adresse du nœud lue dans le conteneur tailscale, sinon un texte générique.
tailnet_url() {
    local dns
    dns=$(docker exec "$TS_CONTAINER" tailscale status --json 2>/dev/null \
        | sed -n 's/.*"DNSName": *"\([^"]*\)".*/\1/p' | head -n 1 | sed 's/\.$//') || true
    echo "https://${dns:-emploi.<votre-tailnet>.ts.net}"
}

case "$MODE" in
    files)
        install_files
        echo "emploi : fichiers installés dans ~/emploi."
        exit 0
        ;;
    deploy) ;;
    *) fail "Mode inconnu : $MODE" ;;
esac

exec > >(tee .deploy.log) 2>&1
PREVIOUS=0; SWAPPED=0
trap 'on_failure "$BASH_COMMAND" "$LINENO"' ERR

install_files
check_prerequisites
sudo install -d -o 33 -g 33 app

# --pull : les tags des images de base sont figés mais republiés avec des
# correctifs de sécurité ; le jour en argument refait la couche Debian.
DEBIAN_REFRESH=$(date +%F) $COMPOSE build --pull php
# Seules les images venues d'un registre : php et worker partagent emploi-php,
# construite ci-dessus (le worker n'a pas de build, --ignore-buildable le tirerait).
$COMPOSE pull -q database tailscale

if sudo test -d app/vendor; then
    sudo rsync -a --delete "${SNAPSHOT_EXCLUDES[@]}" app/ app.previous/
    PREVIOUS=1
fi
sudo rsync -rlt -og --chown=33:33 --delete "${APP_EXCLUDES[@]}" "$IN/app/" app/
SWAPPED=1
ensure_symfony_env
steps 1

echo "✓ emploi ${HEAD:0:8} déployée sur le VPS : $(tailnet_url)"
