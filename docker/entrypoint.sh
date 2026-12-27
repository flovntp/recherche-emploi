#!/bin/sh
# Entrypoint du conteneur d'Emploi : enveloppe celui de l'image (docker-php-entrypoint).
#
# Pour TOUT conteneur (web, worker) : génère une fois les secrets de l'instance
# s'ils ne sont pas fournis par l'environnement. Le noyau Symfony les relit à
# chaque démarrage (App\Donnees\ConfigurationInstance), donc aussi pour
# `docker compose exec … php bin/console`.
#
# Quand le conteneur va servir le web (aucune commande, ou les options de
# Caddy) : crée les dossiers inscriptibles, installe les dépendances au premier
# démarrage (vendor/ absent ; sur le VPS le déploiement l'a déjà fait), puis
# applique les migrations. Tout échec arrête le conteneur avec un message net,
# au lieu de servir une appli sans tables. Toute autre commande passe directement.
set -eu

DATA_DIR=${DATA_DIR:-/var/lib/emploi}
INSTANCE_CONF="$DATA_DIR/instance.conf"

fail() {
	echo "emploi-entrypoint: $*" >&2
	exit 1
}

log() {
	echo "emploi-entrypoint: $*"
}

# add_instance_value <NOM> <valeur> : ajoute NOM=valeur au fichier de l'instance
# si l'environnement ne le fournit pas et que le fichier ne l'a pas encore.
add_instance_value() {
	eval "provided=\${$1:-}"
	[ -z "$provided" ] || return 0
	grep -q "^$1=." "$INSTANCE_CONF" 2>/dev/null && return 0
	printf '%s=%s\n' "$1" "$2" >> "$INSTANCE_CONF"
	log "$1 généré dans $INSTANCE_CONF"
}

# Secrets de l'instance : APP_SECRET en hexadécimal, APP_CLE_SECRETS en base64
# de 32 octets (format de app:secrets:generer-cle), fichier en mode 600.
ensure_instance_secrets() {
	mkdir -p "$DATA_DIR" || fail "impossible de créer $DATA_DIR"
	[ -w "$DATA_DIR" ] || fail "$DATA_DIR n'est pas inscriptible par $(id -un)"
	(
		umask 077
		add_instance_value APP_SECRET "$(php -r 'echo bin2hex(random_bytes(32));')"
		add_instance_value APP_CLE_SECRETS "$(php -r 'echo base64_encode(random_bytes(32));')"
	)
}

# Symfony Dotenv plante sans fichier .env (absent du dépôt) : un fichier vide suffit.
ensure_symfony_env() {
	[ -f .env ] || printf '# Fichier exigé par Symfony Dotenv. Vide : la configuration vient de l%senvironnement.\n' "'" > .env \
		|| fail "impossible de créer .env dans $(pwd)"
}

install_dependencies() {
	[ -f vendor/autoload.php ] && return 0
	log "premier démarrage : installation des dépendances, 2 à 3 minutes"
	composer install --no-dev --optimize-autoloader --no-interaction \
		|| fail "composer install a échoué"
	php bin/console importmap:install || fail "importmap:install a échoué"
	php bin/console asset-map:compile || fail "asset-map:compile a échoué"
	log "dépendances installées"
}

prepare_and_migrate() {
	mkdir -p var || fail "impossible de créer var dans $(pwd)"
	[ -w var ] || fail "var n'est pas inscriptible par $(id -un)"
	ensure_symfony_env
	install_dependencies

	log "application des migrations"
	php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration \
		|| fail "les migrations ont échoué, le serveur web ne démarre pas"
}

ensure_instance_secrets

case "${1:-}" in
	-* | frankenphp) prepare_and_migrate ;;
esac

exec docker-php-entrypoint "$@"
