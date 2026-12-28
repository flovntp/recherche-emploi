# VNTP Emploi

> **English summary.** VNTP Emploi is a self-hosted, single-user job-search tool (MIT licence). It polls the France Travail "Offres d'emploi" API and Adzuna, shows employment events, generates CVs and cover letters as PDF with an AI CLI you already pay for, and tracks applications (dashboard, reminders, CSV export for your career adviser). Designed to run on any Linux server reachable only through Tailscale.

## Présentation

VNTP Emploi est un outil de veille emploi et de suivi des candidatures, **auto-hébergé** et **pour un seul utilisateur** par instance. Vos données restent sur votre serveur.

Il permet de :

- chercher des offres via l'API France Travail (Offres d'emploi v2) et Adzuna ;
- afficher les événements emploi (API France Travail) ;
- générer un CV et une lettre de motivation en PDF, avec l'IA de votre choix, via la CLI officielle de votre abonnement ([guide](docs/fournisseurs-ia.md)) ;
- suivre vos candidatures : tableau de bord, relances, export CSV pour votre conseiller France Travail ;
- discuter avec l'IA, qui propose de noter dans l'appli ; rien n'est écrit sans votre accord ([guide](docs/discussion.md)).

Stack : Symfony 7.4, PHP 8.3+, PostgreSQL (SQLite hors Docker), Symfony UX, PWA.

## Installer VNTP Emploi

Deux façons d'installer. **Sur votre ordinateur** : le plus simple, mais l'appli ne marche que lorsque l'ordinateur est allumé. **Sur un serveur** : l'appli reste disponible depuis n'importe quel appareil de votre réseau Tailscale, par exemple votre téléphone ; cela demande un serveur Linux et un compte Tailscale. Ouvrez le bloc qui vous correspond.

<details open><summary><strong>Sur votre ordinateur (Docker)</strong></summary>

Ce guide installe VNTP Emploi sur votre ordinateur, pas à pas. Aucune connaissance en informatique n'est nécessaire. Vous tapez des commandes dans une fenêtre de texte : copiez-les exactement, puis appuyez sur Entrée.

**Ce qu'il vous faut :** un ordinateur Mac ou Windows, une connexion Internet, et un compte Claude avec abonnement si vous voulez générer des CV et des lettres (étape 6).

#### 1. Installer Docker Desktop

Docker fait tourner l'appli dans une boîte isolée. Vous n'installez rien d'autre.

1. Ouvrez https://www.docker.com/products/docker-desktop/ et téléchargez la version de votre ordinateur :
   - **Mac** : cliquez sur le menu  (la pomme, en haut à gauche), puis « À propos de ce Mac ». Si la puce commence par « Apple M » (M1, M2, M3, M4…), choisissez « Apple silicon ». Si elle est écrite « Intel », choisissez « Intel ».
   - **Windows** : choisissez « Windows ».
2. Installez-le comme n'importe quel logiciel, puis lancez **Docker Desktop**.
3. Attendez que la baleine de Docker (dans la barre de menus ou la barre des tâches) indique « running » (Mac) ou « Engine running » (Windows). Cela peut prendre une minute.
4. Sous Windows, si Docker demande d'installer WSL, acceptez, puis redémarrez l'ordinateur.

Vous devez voir : la baleine indique « running » ou « Engine running ».

#### 2. Télécharger le projet

1. Ouvrez https://github.com/flovntp/recherche-emploi dans votre navigateur.
2. Cliquez sur le bouton vert **Code**, puis sur **Download ZIP**.
3. Double-cliquez sur le fichier ZIP téléchargé pour le décompresser. Vous obtenez un dossier (il porte souvent le nom `recherche-emploi-main`).
4. Rangez ce dossier, par exemple dans **Documents**.

**Ne renommez pas le dossier et ne le déplacez plus** après cette étape : l'appli s'y retrouve grâce à son emplacement.

#### 3. Ouvrir un terminal dans ce dossier

Le terminal est la fenêtre où vous tapez les commandes. Il doit être ouvert **dans le dossier du projet**.

- **Mac** : faites un clic droit sur le dossier dans le Finder, puis **Services** > **Nouveau terminal au dossier**.
  - Si cette entrée n'existe pas : ouvrez l'application **Terminal**, tapez `cd` suivi d'une espace (sans appuyer sur Entrée), glissez le dossier du projet dans la fenêtre, puis appuyez sur Entrée.
- **Windows** : ouvrez le dossier du projet, faites un clic droit dans un espace vide, puis **Ouvrir dans le Terminal**.

Vérification : tapez `ls` (Mac) ou `dir` (Windows), puis Entrée. Vous devez voir la liste des fichiers du projet, dont `compose.yaml`.

#### 4. Lancer l'appli

Tapez cette commande, puis Entrée :

```bash
docker compose up -d
```

- **La première fois**, comptez 3 à 5 minutes : Docker télécharge et installe tout. Le terminal affiche des lignes de téléchargement, puis rend la main (vous revoyez l'invite de commande).
- **Les fois suivantes**, cela prend quelques secondes.

#### 5. Ouvrir l'appli

Ouvrez **http://localhost:8088** dans votre navigateur (Chrome, Safari, Firefox ou Edge).

Vous devez voir le guidage de première connexion : il vous accompagne pour votre profil, votre CV et vos recherches.

Si la page ne s'affiche pas tout de suite, attendez une ou deux minutes, puis actualisez-la. Voir le dépannage plus bas.

#### 6. Connecter Claude (pour générer CV et lettres)

Cette étape sert à générer les CV et les lettres avec Claude. Elle se fait dans le même terminal que l'étape 4.

1. Tapez :

   ```bash
   docker compose exec -it php claude
   ```

2. Suivez les instructions à l'écran. Tapez `/login`, puis Entrée. Un navigateur s'ouvre : connectez-vous à votre compte Claude. Si rien ne s'ouvre, copiez le lien affiché dans votre navigateur.
3. Quand la connexion est faite, tapez `/exit`, puis Entrée.
4. Dans l'appli, allez dans **Réglages**, choisissez **Claude Code**, puis cliquez sur **Tester**.

La connexion est gardée, même après un redémarrage de l'ordinateur. Vous ne la refaites pas à chaque fois.

#### 7. Sauvegarder la clé de chiffrement (une seule fois)

L'appli chiffre les clés d'accès que vous saisissez. La clé de chiffrement a été créée automatiquement au premier lancement. Il faut la copier, une seule fois :

1. Tapez :

   ```bash
   docker compose exec php cat /var/lib/emploi/instance.conf
   ```

2. Repérez la ligne qui commence par `APP_CLE_SECRETS=`. Copiez **cette ligne seulement**, puis collez-la dans un gestionnaire de mots de passe.

Pourquoi : sans cette clé, les clés d'accès enregistrées dans l'outil deviennent illisibles si l'installation est refaite.

#### Utilisation courante

| Action | Commande ou geste |
|--------|-------------------|
| Arrêter l'appli | `docker compose stop` |
| La relancer | `docker compose up -d`, ou dans Docker Desktop, le bouton lecture du projet « emploi » |
| Voir ce qui se passe | `docker compose logs -f php` (Ctrl+C pour sortir) |


#### Mettre à jour

1. Téléchargez le nouveau ZIP (étape 2), décompressez-le, puis remplacez le contenu de votre dossier du projet.
2. Dans le terminal, ouvert dans ce dossier, tapez :

   ```bash
   docker compose up -d --build
   ```

Vos données sont gardées : elles sont stockées dans Docker, pas dans le dossier du projet.

#### Désinstaller

- Pour arrêter et retirer l'appli **en gardant vos données** :

  ```bash
  docker compose down
  ```

- Pour **tout effacer** (profil, candidatures, CV) :

  > **Attention :** cette commande efface toutes vos données. Elles ne reviennent pas.

  ```bash
  docker compose down -v
  ```

#### En cas de problème

- **« docker: command not found »** ou **« Cannot connect to the Docker daemon »** : Docker Desktop n'est pas lancé. Lancez-le, attendez « running », puis recommencez la commande.
- **« port is already allocated »** : un autre programme utilise le port 8088. Fermez-le, puis tapez de nouveau `docker compose up -d`.
- **La page ne s'affiche pas, la première fois** : attendez. Tapez `docker compose logs -f php` : tant que l'installation n'est pas finie, la ligne « premier démarrage : installation des dépendances » s'affiche. Quand elle n'apparaît plus, actualisez la page.
- **Linux (avancé)** : le dossier du projet doit être accessible en écriture à l'utilisateur 33 (www-data).

</details>

<details><summary><strong>Sur un serveur, accessible de partout (Docker + Tailscale)</strong></summary>

Ce guide installe VNTP Emploi sur un serveur Linux. Il vous faut :

- un serveur Linux (Debian ou Ubuntu), avec un accès SSH par clé ;
- un compte Tailscale gratuit ;
- un ordinateur Mac ou Linux avec `git`. Sous Windows, utilisez WSL, car les scripts sont écrits en bash ;
- Tailscale installé sur les appareils qui ouvriront l'appli. L'appli n'est joignable que depuis votre réseau Tailscale, jamais depuis Internet.

#### 1. Préparer le serveur

Connectez-vous au serveur en SSH, puis tapez :

```bash
docker compose version
```

Vous devez voir un numéro de version (« Docker Compose version … »).

```bash
sudo -n true && echo "sudo OK"
```

Vous devez voir « sudo OK ». Sudo doit marcher sans mot de passe : le script l'appelle par SSH, sans terminal.

```bash
command -v rsync openssl
```

Vous devez voir deux chemins, un pour chaque programme.

Si Docker manque, tapez :

```bash
curl -fsSL https://get.docker.com | sudo sh
```

```bash
sudo usermod -aG docker $USER
```

Puis déconnectez-vous et reconnectez-vous en SSH. Vérifiez que Docker marche sans `sudo` :

```bash
docker ps
```

Vous devez voir une ligne d'en-tête (« CONTAINER ID … »), même vide.

Si rsync manque, tapez :

```bash
sudo apt install -y rsync
```

#### 2. Préparer Tailscale (dans la console d'administration, sur le navigateur)

1. Page **DNS** : activez **MagicDNS** et **HTTPS Certificates**. Notez le nom de votre réseau (tailnet), de la forme `xxxx.ts.net`.
2. Page **Machines** : vérifiez qu'aucune machine ne s'appelle déjà « emploi ». Sinon, le serveur prendrait le nom « emploi-1 ».
3. Page **Access controls** : ajoutez une étiquette. Dans le fichier de politique, ajoutez cette entrée dans l'objet principal (n'oubliez pas la virgule qui sépare les entrées) :

   ```json
   "tagOwners": { "tag:emploi": ["autogroup:admin"] }
   ```

4. Page **Settings**, puis **Keys**, puis **Generate auth key** : choisissez l'étiquette `tag:emploi` et ne cochez pas « Reusable » (non réutilisable). Cochez « Pre-approved » si l'approbation des appareils est activée.
5. Copiez la clé. Elle commence par `tskey-auth-`. Vous en aurez besoin à l'étape 4.

#### 3. Envoyer les fichiers depuis votre ordinateur

Dans un terminal sur votre ordinateur :

```bash
git clone https://github.com/flovntp/recherche-emploi emploi && cd emploi
```

```bash
export EMPLOI_VPS=utilisateur@adresse-du-serveur
```

Remplacez `utilisateur@adresse-du-serveur` par votre identifiant SSH et l'adresse de votre serveur.

```bash
ssh -o BatchMode=yes $EMPLOI_VPS true && echo "SSH OK"
```

Vous devez voir « SSH OK ». Si cela échoue, tapez une fois `ssh-copy-id $EMPLOI_VPS`, puis relancez la commande ci-dessus.

```bash
./deploy-vps.sh --files
```

Vous devez voir « ~/emploi/.env créé » et « fichiers installés dans ~/emploi ».

#### 4. Compléter les réglages sur le serveur

Sans éditeur : vous collez des commandes. Connectez-vous au serveur en SSH, puis tapez :

```bash
cd ~/emploi
```

Affichez la clé de chiffrement :

```bash
grep EMPLOI_APP_CLE_SECRETS= .env
```

Copiez ce qui suit le signe `=` dans un gestionnaire de mots de passe. Sans cette clé, les clés saisies dans l'appli sont perdues.

Indiquez l'adresse de votre appli. Remplacez `VOTRE-TAILNET` par le nom de votre réseau (étape 2, point 1) :

```bash
sed -i 's|^EMPLOI_DEFAULT_URI=.*|EMPLOI_DEFAULT_URI=https://emploi.VOTRE-TAILNET.ts.net|' .env
```

Enregistrez la clé Tailscale. Rien ne s'affiche quand vous la collez : c'est normal. La clé n'entre pas dans l'historique du terminal.

```bash
read -rsp "Clé Tailscale : " K && sed -i "s|^TS_AUTHKEY=.*|TS_AUTHKEY=$K|" .env && unset K && echo " enregistrée"
```

Vous devez voir « enregistrée ».

Vérifiez les deux réglages :

```bash
grep -E '^(EMPLOI_DEFAULT_URI|TS_AUTHKEY)=' .env | cut -c1-45
```

Vous devez voir votre adresse, et une ligne qui commence par `TS_AUTHKEY=tskey-auth-`.

Quittez le serveur :

```bash
exit
```

#### 5. Déployer

Sur votre ordinateur, dans le dossier `emploi`. Si vous avez ouvert un nouveau terminal, tapez d'abord la commande `export EMPLOI_VPS=…` de l'étape 3.

```bash
./deploy-vps.sh --force
```

Le déploiement prend quelques minutes.

Vous devez voir « ✓ emploi … déployée sur le VPS : https://emploi.VOTRE-TAILNET.ts.net ».

En cas d'échec, le script indique la ligne en cause et si l'ancienne version tourne toujours. Le journal complet est dans `~/emploi/.deploy.log`, sur le serveur.

#### 6. Ouvrir l'appli

Depuis un appareil connecté à votre réseau Tailscale, ouvrez **https://emploi.VOTRE-TAILNET.ts.net**.

Vous devez voir le guidage de première connexion.

Sur le serveur, effacez la clé Tailscale, qui ne sert plus :

```bash
cd ~/emploi && sed -i 's/^TS_AUTHKEY=.*/TS_AUTHKEY=/' .env
```

#### 7. Connecter Claude (sur le serveur)

Le serveur n'a pas de navigateur. Connectez-vous en SSH, puis tapez :

```bash
cd ~/emploi
```

```bash
docker compose exec -it php claude
```

1. Tapez `/login`, puis Entrée.
2. Ouvrez le lien affiché sur votre ordinateur, connectez-vous à votre compte Claude, puis recopiez le code qui s'affiche dans le terminal du serveur.
3. Tapez `/exit`, puis Entrée.
4. Dans l'appli, allez dans **Réglages**, choisissez **Claude Code**, puis cliquez sur **Tester**.

Vous devez voir « Claude Code répond correctement ». La connexion survit aux mises à jour.

#### Mettre à jour

Sur votre ordinateur, dans le dossier `emploi` (avec `EMPLOI_VPS` défini) :

```bash
git pull
```

```bash
./deploy-vps.sh
```

Le script ne déploie que si quelque chose a changé. En cas d'échec, il revient à la version précédente.

#### Sauvegarde

Il n'y a pas de sauvegarde automatique de la base pour l'instant.

Pour le détail technique (ce que fait le script, les réglages, les conteneurs), voir [Déploiement](docs/deploiement.md).

</details>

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
| [Déploiement](docs/deploiement.md) | Serveur Linux avec Docker et Tailscale : script, réglages, journaux, sauvegarde |
| [Discussion avec l'IA](docs/discussion.md) | Ce que fait l'IA dans l'appli, confirmation des écritures, secrets |

## Installation pour les développeurs

Ces commandes servent à travailler sur le code. Pour simplement utiliser l'appli, suivez [Installer VNTP Emploi](#installer-vntp-emploi).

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

La clé est **générée automatiquement** au premier démarrage, dans le fichier `/var/lib/emploi/instance.conf` du volume de données. Vous n'avez pas à lancer `app:secrets:generer-cle`. Il vous reste à la **sauvegarder** : voir l'étape 7 de [Installer VNTP Emploi](#installer-vntp-emploi).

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

- **Où.** Tout ce qui est personnel (candidatures, CV, lettres, identifiants d'API) est stocké dans le dossier `DATA_DIR`, hors du dépôt, et dans le fichier `.env` local.
- **Rien dans git.** `.env`, `DATA_DIR` et les PDF générés ne doivent jamais être commités. Le dépôt ne contient que du code et des exemples fictifs.
- **Sauvegarde.** Sauvegardez `DATA_DIR` (voir [déploiement](docs/deploiement.md#8-sauvegarde)).
- **Tiers.** Les requêtes partent vers France Travail et Adzuna (recherches), et vers la CLI d'IA choisie (contenu envoyé pour générer CV et lettres). Chaque fournisseur applique ses propres conditions.

## Licence

MIT.
