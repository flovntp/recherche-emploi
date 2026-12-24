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
php bin/console doctrine:migrations:migrate
symfony server:start   # ou : php -S 127.0.0.1:8000 -t public
```

Les tests : `vendor/bin/phpunit`.

## Données personnelles

- **Où.** Tout ce qui est personnel (candidatures, CV, lettres, identifiants d'API, jeton MCP) est stocké dans le dossier `DATA_DIR`, hors du dépôt, et dans le fichier `.env` local.
- **Rien dans git.** `.env`, `DATA_DIR` et les PDF générés ne doivent jamais être commités. Le dépôt ne contient que du code et des exemples fictifs.
- **Sauvegarde.** Sauvegardez `DATA_DIR` (voir [déploiement](docs/deploiement.md#8-sauvegarde)).
- **Tiers.** Les requêtes partent vers France Travail et Adzuna (recherches), et vers la CLI d'IA choisie (contenu envoyé pour générer CV et lettres). Chaque fournisseur applique ses propres conditions.

## Licence

MIT.
