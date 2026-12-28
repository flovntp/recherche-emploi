# FrankenPHP (Caddy + PHP dans un seul processus) pour VNTP Emploi, PHP 8.5.
# Le code n'est PAS dans l'image : il est monté en volume (compose.yaml).
# L'image ne contient que PHP, ses extensions, Composer, les CLI Claude Code et
# Codex (ChatGPT), et les réglages (docker/php.ini, docker/entrypoint.sh).
# Configuration du serveur : docker/Caddyfile (monté en lecture seule).
# Le service « worker » (compose.yaml, profil « scheduler ») utilise le PHP CLI
# de cette même image.
FROM dunglas/frankenphp:1.14.0-php8.5-trixie

# Pas de terminal pendant un build.
ARG DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends git unzip curl ca-certificates sqlite3 \
    && rm -rf /var/lib/apt/lists/*

# install-php-extensions est fourni par l'image FrankenPHP. sodium et pdo_sqlite
# sont déjà compilés dans PHP (l'appel ne fait alors rien) : ils sont listés pour
# que l'exigence reste visible (pdo_sqlite : les tests tournent en SQLite en mémoire).
# pdo_pgsql : la base est PostgreSQL. Les en-têtes du noyau (outils de compilation)
# partent : rien ne se compile à l'exécution.
RUN install-php-extensions intl pdo_pgsql pdo_sqlite opcache sodium zip \
    && apt-get purge -y --auto-remove linux-libc-dev \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# CLI Claude Code : binaire natif publié par Anthropic, dans /usr/local/bin
# (accessible à www-data, dans le PATH), version figée et empreinte SHA-256
# vérifiée avant installation. Sa connexion vit dans le volume « claude »
# (HOME=/claude, voir compose.yaml). Pas de mise à jour automatique. Pour
# changer de version, reprendre les deux empreintes (linux-x64, linux-arm64) de
# https://downloads.claude.ai/claude-code-releases/<version>/manifest.json
ENV DISABLE_AUTOUPDATER=1
ARG CLAUDE_VERSION=2.1.358
ARG CLAUDE_SHA256_X64=b4867406bbf4053e627d466a46dde08b509962e4f0cd240deefc08ed440617d5
ARG CLAUDE_SHA256_ARM64=8e28298e689f84b8fbe66f09ecf9acade601a50383a2bf4631bb33dd1c21c401
RUN set -eu; \
    case "$(dpkg --print-architecture)" in \
        amd64) plateforme=linux-x64; empreinte="$CLAUDE_SHA256_X64" ;; \
        arm64) plateforme=linux-arm64; empreinte="$CLAUDE_SHA256_ARM64" ;; \
        *) echo "Claude Code : architecture non prise en charge ($(dpkg --print-architecture)), seules amd64 et arm64 le sont." >&2; exit 1 ;; \
    esac; \
    tmp="$(mktemp -d)"; \
    curl -fsSL -o "$tmp/claude" "https://downloads.claude.ai/claude-code-releases/${CLAUDE_VERSION}/${plateforme}/claude"; \
    echo "${empreinte}  $tmp/claude" | sha256sum -c -; \
    install -m 755 "$tmp/claude" /usr/local/bin/claude; \
    rm -rf "$tmp"; \
    HOME=/tmp/claude-install claude --version; \
    rm -rf /tmp/claude-install

# CLI Codex (ChatGPT) : binaire autonome publié par OpenAI (sans Node), version
# figée et empreinte SHA-256 vérifiée avant extraction. Sa connexion vit dans
# ~/.codex, donc dans le volume « claude » (HOME=/claude). Pour changer de
# version, reprendre aussi les deux empreintes.
ARG CODEX_VERSION=0.180.0
ARG CODEX_SHA256_X86_64=5e71d014a798f154f0bf569f7b3b580b6506ddc3981fadbe8c7947c9bb8ea008
ARG CODEX_SHA256_AARCH64=4ed8e88d543f90fb5d695303f739f3ec50a515cf1d8cf04f6c24e3d5c9b7409c
RUN set -eu; \
    case "$(dpkg --print-architecture)" in \
        amd64) arch=x86_64; empreinte="$CODEX_SHA256_X86_64" ;; \
        arm64) arch=aarch64; empreinte="$CODEX_SHA256_AARCH64" ;; \
        *) echo "Codex : architecture non prise en charge ($(dpkg --print-architecture)), seules amd64 et arm64 le sont." >&2; exit 1 ;; \
    esac; \
    nom="codex-${arch}-unknown-linux-musl"; \
    tmp="$(mktemp -d)"; \
    curl -fsSL -o "$tmp/codex.tar.gz" "https://github.com/openai/codex/releases/download/rust-v${CODEX_VERSION}/${nom}.tar.gz"; \
    echo "${empreinte}  $tmp/codex.tar.gz" | sha256sum -c -; \
    tar -xzf "$tmp/codex.tar.gz" -C "$tmp" "$nom"; \
    install -m 755 "$tmp/$nom" /usr/local/bin/codex; \
    rm -rf "$tmp"; \
    HOME=/tmp/codex-install codex --version; \
    rm -rf /tmp/codex-install

# Le dossier personnel de www-data (/var/www) appartient à root dans l'image de
# base : cache Composer accessible en écriture, et dossier de connexion des IA.
RUN mkdir -p /var/www/.composer/cache /claude \
    && chown -R www-data:www-data /var/www/.composer /claude

# Correctifs de sécurité Debian publiés depuis la construction de l'image de
# base. DEBIAN_REFRESH (le jour) refait cette couche quand il change ; placée
# après les extensions pour ne pas les recompiler.
ARG DEBIAN_REFRESH=""
RUN echo "Paquets Debian au ${DEBIAN_REFRESH:-moment du build}" \
    && apt-get update && apt-get upgrade -y && rm -rf /var/lib/apt/lists/*

# Exécuté en www-data (uid 33) : Caddy écoute sur le port 8080 sans privilège,
# ses dossiers d'état et les données de l'appli (SQLite, PDF) lui appartiennent.
# /var/lib/emploi = DATA_DIR (volume nommé) ; /data est celui de Caddy.
RUN mkdir -p /data/caddy /config/caddy /var/lib/emploi && chown -R www-data:www-data /data /config /var/lib/emploi

# Préfixe zz- : chargé après les réglages par défaut de php.net, il l'emporte.
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-emploi.ini

# Enveloppe l'entrypoint de l'image (docker-php-entrypoint) : migrations avant
# le serveur web. Redéfinir ENTRYPOINT réinitialise le CMD hérité : celui de
# l'image de base est répété (même chemin que le montage de compose.yaml).
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/emploi-entrypoint
ENTRYPOINT ["emploi-entrypoint"]
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]

USER www-data

WORKDIR /var/www/html
