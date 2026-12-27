# FrankenPHP (Caddy + PHP dans un seul processus) pour VNTP Emploi, PHP 8.5.
# Le code n'est PAS dans l'image : il est monté en volume (compose.yaml).
# L'image ne contient que PHP, ses extensions, Composer, la CLI Claude Code et
# les réglages (docker/php.ini, docker/entrypoint.sh).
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

# CLI Claude Code (binaire natif), copiée dans /usr/local/bin : accessible à
# www-data, dans le PATH. Installée avec un HOME jetable, puis nettoyée ; sa
# connexion vit dans le volume « claude » (HOME=/claude, voir compose.yaml).
# Pas de mise à jour automatique : l'image est reconstruite à chaque déploiement.
ENV DISABLE_AUTOUPDATER=1
RUN HOME=/tmp/claude-install bash -c 'curl -fsSL https://claude.ai/install.sh | bash' \
    && cp -L /tmp/claude-install/.local/bin/claude /usr/local/bin/claude \
    && chmod 755 /usr/local/bin/claude \
    && rm -rf /tmp/claude-install \
    && claude --version

# Le dossier personnel de www-data (/var/www) appartient à root dans l'image de
# base : cache Composer accessible en écriture, et dossier de connexion Claude.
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
