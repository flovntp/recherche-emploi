# VNTP Emploi

> **English summary.** VNTP Emploi is a self-hosted, single-user job-search tool (MIT licence). It polls the France Travail "Offres d'emploi" API and Adzuna, shows employment events, generates CVs and cover letters as PDF with an AI CLI you already pay for, tracks applications (dashboard, reminders, CSV export for your career adviser), and exposes an MCP server (HTTP streamable, token-protected). Designed to run on any Linux server reachable only through Tailscale.

## Présentation

VNTP Emploi est un outil de veille emploi et de suivi des candidatures, **auto-hébergé** et **pour un seul utilisateur** par instance. Vos données restent sur votre serveur.

Il permet de :

- chercher des offres via l'API France Travail (Offres d'emploi v2) et Adzuna ;
- afficher les événements emploi (API France Travail) ;
- générer un CV et une lettre de motivation en PDF, avec l'IA de votre choix, via la CLI officielle de votre abonnement ([guide](docs/fournisseurs-ia.md)) ;
- suivre vos candidatures : tableau de bord, relances, export CSV pour votre conseiller France Travail ;
- piloter tout cela depuis Claude ou un autre client, grâce à un serveur MCP ([guide](docs/mcp.md)).

Stack : Symfony 7.4, PHP 8.3+, SQLite, Symfony UX, PWA.

## Captures

<!-- Captures à venir : remplacer les lignes ci-dessous par de vraies images. -->
- `docs/captures/tableau-de-bord.png` — tableau de bord des candidatures *(à venir)*
- `docs/captures/offres.png` — liste des offres *(à venir)*
- `docs/captures/generation-cv.png` — génération d'un CV *(à venir)*

## Documentation

| Page | Contenu |
|------|---------|
| [API France Travail et Adzuna](docs/api-france-travail.md) | Accès, inscription, identifiants, limites |
| [Fournisseurs IA](docs/fournisseurs-ia.md) | Connexion des CLI d'IA sur un serveur sans interface |
| [Déploiement](docs/deploiement.md) | Serveur Linux, systemd, Tailscale, sauvegarde |
| [MCP](docs/mcp.md) | Outils MCP et branchement aux clients |

## Installation locale (développement)

```bash
git clone <url-du-depot> emploi && cd emploi
composer install
cp .env.example .env   # puis adaptez les valeurs (le .env n'est jamais versionné)
php bin/console app:secrets:generer-cle   # affiche la clé maîtresse (voir ci-dessous)
php bin/console doctrine:migrations:migrate
symfony server:start   # ou : php -S 127.0.0.1:8000 -t public
```

Les tests : `vendor/bin/phpunit`.

## Chiffrement des secrets

Les clés et jetons saisis dans l'outil (Adzuna, France Travail, jeton Claude Code, clé Mistral) sont **chiffrés en base** avec libsodium (XChaCha20-Poly1305).

- La clé maîtresse s'appelle `APP_CLE_SECRETS`.
- Une variable d'environnement remplie reste **prioritaire** sur la valeur en base.

### Générer et sauvegarder la clé

À faire **avant** de saisir une clé dans l'outil :

```bash
php bin/console app:secrets:generer-cle
```

La commande affiche la ligne `APP_CLE_SECRETS=…` et n'écrit aucun fichier.

1. Ajoutez cette ligne à `.env.local`, jamais au dépôt.
2. Sauvegardez la clé hors du serveur, dans un gestionnaire de mots de passe.

Autre option, avec le coffre de secrets Symfony :

```bash
php bin/console secrets:set APP_CLE_SECRETS --env=prod
```

Le coffre peut être versionné, mais sa clé de déchiffrement (`config/secrets/prod/prod.decrypt.private.php`) ne doit jamais l'être : elle est déjà dans `.gitignore`.

> **Sans clé sauvegardée, les secrets enregistrés sont perdus.** Il faudra les saisir de nouveau.

Sans clé maîtresse, l'application fonctionne avec les variables d'environnement. Elle refuse en revanche d'enregistrer une clé depuis l'interface, et affiche la commande à lancer.

### Rotation de la clé

1. Placez la nouvelle clé dans `APP_CLE_SECRETS_NOUVELLE`, en la passant par `.env.local` et non en argument de commande, pour qu'elle ne reste pas dans l'historique du shell.
2. Lancez :

   ```bash
   php bin/console app:secrets:rotation
   ```

3. Remplacez `APP_CLE_SECRETS` par la nouvelle clé, puis retirez `APP_CLE_SECRETS_NOUVELLE`.
4. Sauvegardez la nouvelle clé hors du serveur.

La rotation se fait **tout ou rien** : si une valeur est illisible, la commande s'arrête sans rien modifier.

### Mise à jour d'une instance existante

Si votre instance avait déjà des clés en clair en base, définissez `APP_CLE_SECRETS` **avant** la migration, dans `.env.local` ou l'environnement (la migration ne lit pas le coffre de secrets Symfony) :

```bash
php bin/console doctrine:migrations:migrate
```

La migration chiffre les valeurs en clair. Si la clé manque, elle échoue et indique quoi faire ; relancez-la ensuite.

## Données personnelles

- **Où.** Tout ce qui est personnel (candidatures, CV, lettres, identifiants d'API, jeton MCP) est stocké dans le dossier `DATA_DIR`, hors du dépôt, et dans le fichier `.env` local.
- **Rien dans git.** `.env`, `DATA_DIR` et les PDF générés ne doivent jamais être commités. Le dépôt ne contient que du code et des exemples fictifs.
- **Sauvegarde.** Sauvegardez `DATA_DIR` (voir [déploiement](docs/deploiement.md#8-sauvegarde)).
- **Tiers.** Les requêtes partent vers France Travail et Adzuna (recherches), et vers la CLI d'IA choisie (contenu envoyé pour générer CV et lettres). Chaque fournisseur applique ses propres conditions.

## Licence

MIT.
