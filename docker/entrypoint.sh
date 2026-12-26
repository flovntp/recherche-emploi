#!/bin/sh
# Entrypoint du conteneur d'Emploi : enveloppe celui de l'image (docker-php-entrypoint).
#
# Quand le conteneur va servir le web (aucune commande, ou les options de
# Caddy), il prépare les dossiers inscriptibles et applique les migrations
# avant. Tout échec arrête le conteneur avec un message net, au lieu de servir
# une appli sans tables. Toute autre commande (le worker Messenger, `composer`,
# `php bin/console`) passe directement.
set -eu

DATA_DIR=${DATA_DIR:-/var/lib/emploi}

fail() {
	echo "emploi-entrypoint: $*" >&2
	exit 1
}

prepare_and_migrate() {
	# Base SQLite et PDF (volume), cache et journaux de Symfony (var/).
	mkdir -p "$DATA_DIR" var || fail "impossible de créer $DATA_DIR et var dans $(pwd)"
	[ -w "$DATA_DIR" ] || fail "$DATA_DIR n'est pas inscriptible par $(id -un)"
	[ -w var ] || fail "var n'est pas inscriptible par $(id -un)"

	echo "emploi-entrypoint: application des migrations"
	php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration \
		|| fail "les migrations ont échoué, le serveur web ne démarre pas"
}

case "${1:-}" in
	-* | frankenphp) prepare_and_migrate ;;
esac

exec docker-php-entrypoint "$@"
