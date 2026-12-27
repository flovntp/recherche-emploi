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

Stack : Symfony 7.4, PHP 8.3+, PostgreSQL (SQLite hors Docker), Symfony UX, PWA.

## Installer sur votre ordinateur

Ce guide installe VNTP Emploi sur votre ordinateur, pas à pas. Aucune connaissance en informatique n'est nécessaire. Vous tapez des commandes dans une fenêtre de texte : copiez-les exactement, puis appuyez sur Entrée.

**Ce qu'il vous faut :** un ordinateur Mac ou Windows, une connexion Internet, et un compte Claude avec abonnement si vous voulez générer des CV et des lettres (étape 6).

### 1. Installer Docker Desktop

Docker fait tourner l'appli dans une boîte isolée. Vous n'installez rien d'autre.

1. Ouvrez https://www.docker.com/products/docker-desktop/ et téléchargez la version de votre ordinateur :
   - **Mac** : cliquez sur le menu  (la pomme, en haut à gauche), puis « À propos de ce Mac ». Si la puce commence par « Apple M » (M1, M2, M3, M4…), choisissez « Apple silicon ». Si elle est écrite « Intel », choisissez « Intel ».
   - **Windows** : choisissez « Windows ».
2. Installez-le comme n'importe quel logiciel, puis lancez **Docker Desktop**.
3. Attendez que la baleine de Docker (dans la barre de menus ou la barre des tâches) indique « running » (Mac) ou « Engine running » (Windows). Cela peut prendre une minute.
4. Sous Windows, si Docker demande d'installer WSL, acceptez, puis redémarrez l'ordinateur.

Vous devez voir : la baleine indique « running » ou « Engine running ».

### 2. Télécharger le projet

1. Ouvrez https://github.com/flovntp/recherche-emploi dans votre navigateur.
2. Cliquez sur le bouton vert **Code**, puis sur **Download ZIP**.
3. Double-cliquez sur le fichier ZIP téléchargé pour le décompresser. Vous obtenez un dossier (il porte souvent le nom `recherche-emploi-main`).
4. Rangez ce dossier, par exemple dans **Documents**.

**Ne renommez pas le dossier et ne le déplacez plus** après cette étape : l'appli s'y retrouve grâce à son emplacement.

### 3. Ouvrir un terminal dans ce dossier

Le terminal est la fenêtre où vous tapez les commandes. Il doit être ouvert **dans le dossier du projet**.

- **Mac** : faites un clic droit sur le dossier dans le Finder, puis **Services** > **Nouveau terminal au dossier**.
  - Si cette entrée n'existe pas : ouvrez l'application **Terminal**, tapez `cd` suivi d'une espace (sans appuyer sur Entrée), glissez le dossier du projet dans la fenêtre, puis appuyez sur Entrée.
- **Windows** : ouvrez le dossier du projet, faites un clic droit dans un espace vide, puis **Ouvrir dans le Terminal**.

Vérification : tapez `ls` (Mac) ou `dir` (Windows), puis Entrée. Vous devez voir la liste des fichiers du projet, dont `compose.yaml`.

### 4. Lancer l'appli

Tapez cette commande, puis Entrée :

```bash
docker compose up -d
```

- **La première fois**, comptez 3 à 5 minutes : Docker télécharge et installe tout. Le terminal affiche des lignes de téléchargement, puis rend la main (vous revoyez l'invite de commande).
- **Les fois suivantes**, cela prend quelques secondes.

### 5. Ouvrir l'appli

Ouvrez **http://localhost:8088** dans votre navigateur (Chrome, Safari, Firefox ou Edge).

Vous devez voir le guidage de première connexion : il vous accompagne pour votre profil, votre CV et vos recherches.

Si la page ne s'affiche pas tout de suite, attendez une ou deux minutes, puis actualisez-la. Voir le dépannage plus bas.

### 6. Connecter Claude (pour générer CV et lettres)

Cette étape sert à générer les CV et les lettres avec Claude. Elle se fait dans le même terminal que l'étape 4.

1. Tapez :

   ```bash
   docker compose exec -it php claude
   ```

2. Suivez les instructions à l'écran. Tapez `/login`, puis Entrée. Un navigateur s'ouvre : connectez-vous à votre compte Claude. Si rien ne s'ouvre, copiez le lien affiché dans votre navigateur.
3. Quand la connexion est faite, tapez `/exit`, puis Entrée.
4. Dans l'appli, allez dans **Réglages**, choisissez **Claude Code**, puis cliquez sur **Tester**.

La connexion est gardée, même après un redémarrage de l'ordinateur. Vous ne la refaites pas à chaque fois.

### 7. Sauvegarder la clé de chiffrement (une seule fois)

L'appli chiffre les clés d'accès que vous saisissez. La clé de chiffrement a été créée automatiquement au premier lancement. Il faut la copier, une seule fois :

1. Tapez :

   ```bash
   docker compose exec php cat /var/lib/emploi/instance.conf
   ```

2. Repérez la ligne qui commence par `APP_CLE_SECRETS=`. Copiez **cette ligne seulement**, puis collez-la dans un gestionnaire de mots de passe.

Pourquoi : sans cette clé, les clés d'accès enregistrées dans l'outil deviennent illisibles si l'installation est refaite.

### Utilisation courante

| Action | Commande ou geste |
|--------|-------------------|
| Arrêter l'appli | `docker compose stop` |
| La relancer | `docker compose up -d`, ou dans Docker Desktop, le bouton lecture du projet « emploi » |
| Voir ce qui se passe | `docker compose logs -f php` (Ctrl+C pour sortir) |


### Mettre à jour

1. Téléchargez le nouveau ZIP (étape 2), décompressez-le, puis remplacez le contenu de votre dossier du projet.
2. Dans le terminal, ouvert dans ce dossier, tapez :

   ```bash
   docker compose up -d --build
   ```

Vos données sont gardées : elles sont stockées dans Docker, pas dans le dossier du projet.

### Désinstaller

- Pour arrêter et retirer l'appli **en gardant vos données** :

  ```bash
  docker compose down
  ```

- Pour **tout effacer** (profil, candidatures, CV) :

  > **Attention :** cette commande efface toutes vos données. Elles ne reviennent pas.

  ```bash
  docker compose down -v
  ```

### En cas de problème

- **« docker: command not found »** ou **« Cannot connect to the Docker daemon »** : Docker Desktop n'est pas lancé. Lancez-le, attendez « running », puis recommencez la commande.
- **« port is already allocated »** : un autre programme utilise le port 8088. Fermez-le, puis tapez de nouveau `docker compose up -d`.
- **La page ne s'affiche pas, la première fois** : attendez. Tapez `docker compose logs -f php` : tant que l'installation n'est pas finie, la ligne « premier démarrage : installation des dépendances » s'affiche. Quand elle n'apparaît plus, actualisez la page.
- **Linux (avancé)** : le dossier du projet doit être accessible en écriture à l'utilisateur 33 (www-data).

Pour installer l'appli sur un serveur accessible de partout (avec Tailscale), voir [Déploiement](docs/deploiement.md).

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

## Installation pour les développeurs

Ces commandes servent à travailler sur le code. Pour simplement utiliser l'appli, suivez [Installer sur votre ordinateur](#installer-sur-votre-ordinateur).

Avec Docker, la base est **PostgreSQL** (service `database`, jamais publié). Pour une version de développement qui affiche les erreurs en détail : `EMPLOI_APP_ENV=dev docker compose up -d`. Sans Docker, `.env.example` utilise **SQLite** (`DATABASE_URL` dans `.env`).

Sans Docker :

```bash
git clone https://github.com/flovntp/recherche-emploi emploi && cd emploi
composer install
cp .env.example .env   # puis adaptez les valeurs (le .env n'est jamais versionné)
php bin/console app:secrets:generer-cle   # affiche la clé maîtresse (voir ci-dessous)
php bin/console doctrine:migrations:migrate
symfony server:start   # ou : php -S 127.0.0.1:8000 -t public
```

Les tests ne demandent pas Docker : ils tournent sur SQLite en mémoire (environnement `test`).

```bash
php bin/phpunit
```

## Chiffrement des secrets

Les clés et jetons saisis dans l'outil (Adzuna, France Travail, jeton Claude Code, clé Mistral) sont **chiffrés en base** avec libsodium (XChaCha20-Poly1305).

- La clé maîtresse s'appelle `APP_CLE_SECRETS`.
- Une variable d'environnement remplie reste **prioritaire** sur la valeur en base.

### Avec Docker (le cas courant)

La clé est **générée automatiquement** au premier démarrage, dans le fichier `/var/lib/emploi/instance.conf` du volume de données. Vous n'avez pas à lancer `app:secrets:generer-cle`. Il vous reste à la **sauvegarder** : voir l'étape 7 de [Installer sur votre ordinateur](#installer-sur-votre-ordinateur).

### Hors Docker : générer et sauvegarder la clé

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
