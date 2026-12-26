#!/bin/bash
# Déploie Emploi sur le VPS, depuis ce Mac : les fichiers commités (HEAD, jamais
# l'arbre de travail) sont copiés dans ~/emploi/incoming là-bas, puis
# vps/remote-deploy.sh lance le déploiement.
#   ./deploy-vps.sh           seulement si les fichiers ont changé depuis le dernier
#                             déploiement (.deployed-emploi-vps) ; jamais s'il n'y en a pas
#                             encore eu (pas de première installation par surprise)
#   ./deploy-vps.sh --force   quand même : le premier déploiement, une fois ~/emploi/.env rempli
#   ./deploy-vps.sh --files   les fichiers compose, le Dockerfile, docker/ et ~/emploi/.env
#                             seulement (première étape)
# EMPLOI_VPS=utilisateur@machine est obligatoire (hôte SSH du VPS, par Tailscale).
# Seuls ces fichiers vont au VPS :
#   app/   le dépôt (le code ; compose.yaml, Dockerfile et docker/ aussi)
#   vps/   vps/ (fichier override, configuration de Tailscale serve)
set -euo pipefail
{
cd "$(dirname "$0")"

# Hôte SSH (utilisateur@machine), joignable par Tailscale : obligatoire, aucun
# nom de machine n'est écrit dans le dépôt.
HOST=${EMPLOI_VPS:?définir EMPLOI_VPS=utilisateur@machine (hôte SSH du VPS)}
MARKER=.deployed-emploi-vps
HEAD=$(git rev-parse HEAD)
MODE=deploy
SSH=(ssh -o BatchMode=yes)
# Ce qui, modifié, justifie un déploiement.
WATCHED=(. ':(exclude)docs' ':(exclude)tests' ':(exclude)README.md')

case "${1:-}" in
    "") ;;
    --force) MODE=force ;;
    --files) MODE=files ;;
    *) echo "✗ Option inconnue : $1 (--force, --files)" >&2; exit 1 ;;
esac

if [ "$MODE" = deploy ]; then
    if [ ! -f "$MARKER" ]; then
        echo "emploi : jamais déployée depuis ici : ./deploy-vps.sh --files, remplir ~/emploi/.env, puis --force."
        exit 0
    fi
    if git cat-file -e "$(cat "$MARKER")^{commit}" 2>/dev/null \
        && git diff --quiet "$(cat "$MARKER")" HEAD -- "${WATCHED[@]}"; then
        echo "emploi : inchangée depuis son dernier déploiement sur le VPS."
        exit 0
    fi
fi

echo "▸ emploi → VPS"
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
OUT=$TMP/out
mkdir -p "$OUT/app"
git archive HEAD | tar -x -C "$OUT/app"
[ -d "$OUT/app/vps" ] || { echo "✗ vps/ n'est pas commité." >&2; exit 1; }
cp -R "$OUT/app/vps" "$OUT/vps"

# --delete garde incoming/ identique au commit.
"${SSH[@]}" "$HOST" 'mkdir -p ~/emploi/incoming'
rsync -rlt --delete -e "ssh -o BatchMode=yes" "$OUT/" "$HOST:emploi/incoming/"

if [ "$MODE" = files ]; then
    "${SSH[@]}" "$HOST" 'bash ~/emploi/incoming/vps/remote-deploy.sh files'
    exit 0
fi

"${SSH[@]}" "$HOST" "bash ~/emploi/incoming/vps/remote-deploy.sh deploy $HEAD"
echo "$HEAD" > "$MARKER"
exit
}
