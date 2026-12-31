# VNTP Emploi

> **English summary.** VNTP Emploi is a self-hosted, single-user job-search tool (MIT licence). It searches job offers from Adzuna (with your own free key), three remote-job sources without a key (Remotive, Himalayas, Jobicy, for full-remote searches only), the web through Claude Code, and France Travail offers only if you already hold authorised credentials. It also shows France Travail employment events, generates CVs and cover letters as PDF with an AI CLI you already pay for, and tracks applications (dashboard, reminders, CSV export for your career adviser). Designed to run on any Linux server reachable only through Tailscale.

## Présentation

VNTP Emploi est un outil de veille emploi et de suivi des candidatures, **auto-hébergé** et **pour un seul utilisateur** par instance. Vos données restent sur votre serveur.

Il permet de :

- chercher des offres :
  - sur Adzuna, avec une clé gratuite personnelle (25 appels par mois) ;
  - sur trois sites de télétravail sans clé (Remotive, Himalayas, Jobicy), pour les recherches « Full remote » seulement ;
  - sur le web, par l'IA, avec Claude Code ;
  - sur France Travail, seulement si vous avez déjà des identifiants autorisés (cette API est à accès restreint) ;
- afficher les événements emploi de France Travail (inscription gratuite) ;
- générer un CV et une lettre de motivation en PDF, avec l'IA de votre choix, via la CLI officielle de votre abonnement ([guide](docs/fournisseurs-ia.md)) ;
- suivre vos candidatures : tableau de bord, relances, export CSV pour votre conseiller France Travail ;
- discuter avec l'IA, qui propose de noter dans l'appli ; rien n'est écrit sans votre accord ([guide](docs/discussion.md)).

Stack : Symfony 7.4, PHP 8.3+, PostgreSQL (SQLite hors Docker), Symfony UX, PWA.

## Installer VNTP Emploi

### Installer avec votre IA

Ce bloc sert si vous utilisez Claude Code, Codex, ou Claude ou ChatGPT sur le web : l'IA installe l'appli avec vous, pas à pas. Copiez cette phrase dans votre IA :

```text
Installe VNTP Emploi pour mon usage personnel en suivant https://github.com/flovntp/recherche-emploi/blob/main/INSTALL_IA.md
```

L'IA vous demande votre accord avant chaque étape. Ne collez jamais de mot de passe, de clé ou de jeton dans la discussion. Les deux guides manuels ci-dessous restent en place.

Deux façons d'installer. **Sur votre ordinateur** : le plus simple, mais l'appli ne marche que lorsque l'ordinateur est allumé. **Sur un serveur** : l'appli reste disponible depuis n'importe quel appareil de votre réseau Tailscale, par exemple votre téléphone ; cela demande un serveur Linux et un compte Tailscale. Ouvrez le bloc qui vous correspond.

<details open><summary><strong>Sur votre ordinateur (Docker)</strong></summary>

Ce guide installe VNTP Emploi sur votre ordinateur, pas à pas. Aucune connaissance en informatique n'est nécessaire. Vous tapez des commandes dans une fenêtre de texte : copiez-les exactement, puis appuyez sur Entrée.

**Ce qu'il vous faut :** un ordinateur Mac ou Windows, une connexion Internet, et un compte Claude ou ChatGPT si vous voulez générer des CV et des lettres (étape 6).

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

#### 6. Connecter l'IA (pour générer CV et lettres)

Cette étape sert à générer les CV et les lettres. Choisissez l'IA dont vous avez le compte : **Claude** ou **ChatGPT**. Suivez la procédure correspondante. Elle se fait dans le même terminal que l'étape 4.

##### Avec Claude

1. Tapez :

   ```bash
   docker compose exec -it php claude
   ```

2. Suivez les instructions à l'écran. Tapez `/login`, puis Entrée. Aucun navigateur ne s'ouvre tout seul, car l'appli tourne dans un conteneur. Ouvrez le lien affiché dans votre navigateur, connectez-vous à votre compte Claude. Le code s'affiche **sur la page web** : recopiez-le **dans le terminal**.
3. Quand la connexion est faite, tapez `/exit`, puis Entrée.
4. Dans l'appli, allez dans **Réglages**, choisissez **Claude Code**, puis cliquez sur **Enregistrer et tester**.

##### Avec ChatGPT (Codex)

1. Dans les paramètres de sécurité de votre compte ChatGPT, activez la **connexion par code d'appareil**. Sans ce réglage, la connexion est refusée.
2. Dans le terminal, tapez :

   ```bash
   docker compose exec -it php codex login --device-auth
   ```

3. Le terminal affiche un lien et un code. Ouvrez le lien dans votre navigateur, connectez-vous à ChatGPT, puis saisissez le code **dans la page web**. Ne le tapez pas dans le terminal : c'est l'inverse de Claude.
4. Vérifiez la connexion :

   ```bash
   docker compose exec php codex login status
   ```

   Le message doit confirmer la connexion. S'il signale une erreur, recommencez l'étape 2.
5. Dans l'appli, allez dans **Réglages**, choisissez **Codex CLI**, puis cliquez sur **Enregistrer et tester**.

Avec Codex, l'appli ne cherche pas d'offres sur le web et ne prépare pas de notes : seul Claude Code le fait.

Ne donnez ce code à personne, ni à l'IA qui vous aide : c'est vous qui le saisissez.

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

**Si vous avez téléchargé le ZIP** (le cas le plus courant) : la nouvelle version va dans un **nouveau dossier**. Ne la copiez pas par-dessus l'ancien : des fichiers retirés de l'appli y resteraient et pourraient l'empêcher de démarrer.

1. Téléchargez le nouveau ZIP (étape 2) et décompressez-le. Renommez tout de suite le nouveau dossier, par exemple `emploi-nouveau`, puis rangez-le à côté de l'ancien.
2. Ouvrez un terminal dans le **nouveau** dossier (étape 3).
3. Copiez le fichier caché `.env` de l'ancien dossier, qui garde vos réglages. Remplacez `ANCIEN-DOSSIER` par le nom de l'ancien dossier.
   - **Mac** :

     ```bash
     cp "../ANCIEN-DOSSIER/.env" .env
     ```

   - **Windows**, dans PowerShell :

     ```powershell
     Copy-Item "..\ANCIEN-DOSSIER\.env" .env
     ```

4. Tapez ces deux commandes, l'une après l'autre :

   ```bash
   docker compose build --pull
   ```

   ```bash
   docker compose up -d
   ```

5. Quand l'appli s'ouvre et que vous y retrouvez vos données, vous pouvez mettre l'ancien dossier à la corbeille. Le nouveau le remplace : ne le renommez plus et ne le déplacez plus.

**Si votre dossier vient de `git clone`** : dans ce dossier, tapez ces commandes, une par une, dans cet ordre :

```bash
git pull
```

```bash
docker compose build --pull
```

```bash
docker compose stop php worker
```

```bash
docker compose run --rm --no-deps php rm -rf vendor public/assets var/cache/prod
```

```bash
docker compose up -d
```

La quatrième commande efface trois dossiers que l'appli refabrique au démarrage. Ils ne contiennent aucune donnée personnelle.

Dans les deux cas, le démarrage reprend **3 à 5 minutes**. Suivez-le avec `docker compose logs -f php` (Ctrl+C pour sortir) : quand la ligne « dépendances installées » s'affiche, attendez quelques secondes, puis actualisez http://localhost:8088.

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
- **La page ne s'affiche pas, la première fois** : attendez. Tapez `docker compose logs -f php` : la ligne « premier démarrage : installation des dépendances » annonce le début de l'installation, « dépendances installées » annonce sa fin. Attendez cette seconde ligne, puis quelques secondes, et actualisez la page.
- **Linux (avancé)** : le dossier du projet doit être accessible en écriture à l'utilisateur 33 (www-data).

<details><summary><strong>Étape facultative : ouvrir l'appli sur mon téléphone</strong></summary>

Cette étape rend l'appli joignable depuis votre téléphone, par Tailscale, un réseau privé entre vos appareils. Elle est facultative. Les commandes se tapent dans le terminal du dossier du projet, sauf mention contraire.

**Sous Linux, cette étape ne marche pas telle quelle.** Le fichier `.env` est créé par l'appli dans le conteneur, au nom de l'utilisateur 33 (www-data). Votre compte ne peut donc pas le modifier, et l'étape 8 échoue. Ce guide est prévu pour Mac et Windows. Nous n'avons pas de contournement vérifié pour Linux : sur Linux, le serveur est la voie prévue pour le téléphone.

**Avant de commencer.** L'appli s'ouvre déjà sur http://localhost:8088. Elle ne sera joignable depuis le téléphone que si l'ordinateur est allumé, éveillé, avec Docker et Tailscale lancés.

Les faits de cette étape sont tirés de la documentation de Tailscale, relevée le 28/12/2026. Les liens sont donnés à chaque étape.

##### 1. Créer le compte Tailscale

- Ouvrez https://login.tailscale.com/start.
- Connectez-vous avec un compte existant (Google, Apple, Microsoft…).
- Choisissez **Personal use**. L'offre **Personal** est gratuite, pour un usage non commercial.
- Source : https://tailscale.com/kb/1017/install

##### 2. Installer Tailscale sur l'ordinateur

- **Mac (macOS 13 ou plus)** : ouvrez https://pkgs.tailscale.com/stable/Tailscale-latest-macos.pkg. C'est la variante « Standalone », celle que Tailscale recommande. N'utilisez pas la version de l'App Store, et n'installez jamais les deux.
- Suivez l'écran d'accueil de Tailscale. Il demande d'installer la configuration VPN : acceptez, puis les autorisations demandées par macOS.
- Pour que la commande `tailscale` marche dans le Terminal : dans l'appli Tailscale, ouvrez **Settings**, section **CLI integration**, cliquez sur **Show me how**, puis sur **Install Now**. Saisissez le mot de passe de votre Mac.
- Si la version de l'App Store est déjà installée : gardez-la, et utilisez `/Applications/Tailscale.app/Contents/MacOS/Tailscale` à la place de `tailscale` dans les commandes de cette étape.
- Sources : https://tailscale.com/kb/1065/macos-variants et https://tailscale.com/kb/1016/install-mac
- **Windows 10 ou plus** : ouvrez https://tailscale.com/download/windows, puis installez le fichier téléchargé.
- Repérez l'icône Tailscale près de l'horloge (cliquez sur la flèche vers le haut si elle est cachée). Faites un clic droit dessus, puis cliquez sur **Log in**.
- La commande `tailscale` se tape dans un terminal ouvert **après** l'installation.
- Source : https://tailscale.com/kb/1022/install-windows

##### 3. Installer Tailscale sur le téléphone, avec le MÊME compte

- **iPhone (iOS 16 ou plus)** : ouvrez https://apps.apple.com/app/tailscale/id1470499037 et installez Tailscale.
- Ouvrez Tailscale, touchez **Get Started**, acceptez la configuration VPN et les notifications, puis touchez **Log in**.
- Source : https://tailscale.com/kb/1020/install-ios
- **Android 8 ou plus** : ouvrez https://play.google.com/store/apps/details?id=com.tailscale.ipn et installez Tailscale.
- Ouvrez Tailscale, touchez **Get Started**, acceptez, puis touchez **Sign in with Google** ou **Sign in with other**.
- Source : https://tailscale.com/kb/1079/install-android

##### 4. Vérifier que les deux appareils se voient

- Ouvrez https://console.tailscale.com/admin/machines : votre ordinateur et votre téléphone doivent y figurer.
- Ou, dans un terminal sur l'ordinateur, tapez `tailscale status`.
- Si l'approbation des appareils est activée : dans le menu de l'appareil, cliquez sur **Approve**.

##### 5. Donner un nom simple à l'ordinateur (avant le HTTPS)

Le nom de l'ordinateur et celui du réseau deviennent visibles de tous dans un registre public de certificats. Seuls les noms sont visibles, pas l'accès à l'appli.

- Si le nom de l'ordinateur contient un prénom ou un nom : ouvrez https://console.tailscale.com/admin/machines.
- Dans la ligne de l'ordinateur, ouvrez le menu à droite, puis cliquez sur **Edit machine name**.
- Décochez **Auto-generate from OS hostname**, puis mettez un nom neutre, par exemple `emploi-maison`.
- Source : https://tailscale.com/kb/1098/machine-names

##### 6. Activer MagicDNS et HTTPS

- Ouvrez https://console.tailscale.com/admin/dns.
- Si le bouton **Enable MagicDNS** est là, cliquez dessus. Il est déjà actif sur les réseaux récents.
- Dans **HTTPS Certificates**, cliquez sur **Enable HTTPS**, puis acceptez l'avertissement sur le registre public.
- Sources : https://tailscale.com/kb/1081/magicdns et https://tailscale.com/kb/1153/enabling-https

##### 7. Publier l'appli sur votre réseau privé

Tapez d'abord :

```bash
tailscale serve status
```

- Si la réponse montre déjà quelque chose sur le port 443 : arrêtez-vous, ne l'écrasez pas. Prenez un autre port :

  ```bash
  tailscale serve --bg --https=8443 8088
  ```

  L'adresse finira alors par `:8443`. Gardez cette fin partout où ce guide écrit `https://nom.reseau.ts.net`, y compris à l'étape 8.

- Sinon, tapez :

  ```bash
  tailscale serve --bg 8088
  ```

Pas besoin de `sudo`. Tapez de nouveau `tailscale serve status` : il affiche votre adresse, de la forme `https://nom.reseau.ts.net`. Ce partage reprend seul après un redémarrage.

`serve` reste privé. `funnel` rend l'appli publique : ne l'utilisez jamais.

- Sources : https://tailscale.com/kb/1312/serve et https://tailscale.com/kb/1242/tailscale-serve

##### 8. Dire à l'appli son adresse

Le fichier `.env`, à la racine du dossier du projet, est créé au premier démarrage. Docker Compose le lit tout seul. Vous y ajoutez **une seule ligne**, sans effacer le reste. Sans cette ligne, l'appli refuse de s'ouvrir par Tailscale : elle n'a pas de page de connexion, et ne répond donc qu'à `localhost` et à l'adresse que vous lui donnez. Remplacez `https://nom.reseau.ts.net` par l'adresse exacte affichée à l'étape 7, sans barre finale.

- **Mac**, dans le terminal :

  ```bash
  echo "" >> .env && echo "EMPLOI_DEFAULT_URI=https://nom.reseau.ts.net" >> .env
  ```

- **Windows**, dans PowerShell :

  ```powershell
  Add-Content -Encoding ascii .env ""
  Add-Content -Encoding ascii .env "EMPLOI_DEFAULT_URI=https://nom.reseau.ts.net"
  ```

  La première ligne termine proprement la dernière ligne du fichier, qui peut ne pas avoir de retour à la ligne.

- Contrôle, une seule fois : Mac, `grep -c '^EMPLOI_DEFAULT_URI=' .env` ; Windows, `Select-String -Pattern '^EMPLOI_DEFAULT_URI=' .env`. Vous devez voir une seule ligne.
- Puis tapez `docker compose up -d`.
- Contrôle : http://localhost:8088 répond toujours.

N'utilisez pas `.env.docker.local` pour cela : un `docker compose up -d` ordinaire l'oublierait. Lors d'une mise à jour, recopiez ce fichier `.env` (voir « Mettre à jour »).

##### 9. Ouvrir l'appli sur le téléphone

- Vérifiez que Tailscale est activé sur le téléphone.
- Ouvrez `https://nom.reseau.ts.net`. Vous devez voir le guidage de première connexion.
- **iPhone** : dans Safari, touchez **Partager**, puis **Sur l'écran d'accueil**. Ouvrez ensuite l'appli depuis cette icône.
- **Android** : dans Chrome, ouvrez le menu, puis touchez **Ajouter à l'écran d'accueil**.
- Dans l'appli, ouvrez **Réglages**, puis le bloc **Notifications**. Touchez **Activer les notifications sur cet appareil**, et acceptez.
- Touchez **Envoyer une notification d'essai**. Une ligne sous les boutons affiche le bilan de l'envoi. Une notification doit arriver sur le téléphone.

##### 10. Tester hors de la maison

- Coupez le wifi du téléphone, passez en 4G ou 5G, Tailscale restant activé.
- Rouvrez `https://nom.reseau.ts.net`. L'appli doit s'ouvrir.

##### 11. À savoir

- Les alertes ne partent que si l'ordinateur est éveillé. La veille ne passe pas de 22 h à 7 h, heure de Paris.
- Pour éviter la mise en veille, réglez l'économie d'énergie de l'ordinateur sur « jamais » quand il est branché. Les libellés changent selon la version du système : cherchez « veille » ou « sleep ».
- La connexion d'un appareil à Tailscale expire après 180 jours par défaut. Il faut alors vous reconnecter dans l'appli Tailscale. Source : https://tailscale.com/kb/1028/key-expiry

##### 12. Annuler

- Arrêter le partage : `tailscale serve --https=443 off`, ou avec le port choisi, par exemple `tailscale serve --https=8443 off`.
- Retirer la ligne `EMPLOI_DEFAULT_URI=` du fichier `.env`, puis taper `docker compose up -d`.
- Désinstaller Tailscale si vous n'en voulez plus.
- Ne tapez jamais `tailscale serve reset` : cela efface aussi les autres partages.

##### Dépannage Tailscale

- **Adresse introuvable** : vérifiez MagicDNS (étape 6), que Tailscale est activé sur le téléphone, et que les deux appareils utilisent le même compte.
- **Certificat absent** : vérifiez que HTTPS Certificates est activé (étape 6). Le premier chargement peut être long.
- **Appareil déconnecté ou session expirée** : ouvrez Tailscale sur l'appareil, puis reconnectez-vous.
- **Autre VPN actif** : un téléphone n'accepte qu'un VPN à la fois. Coupez l'autre. Source : https://tailscale.com/kb/1105/other-vpns
- **Ordinateur en veille** : réveillez-le. Sans lui, l'adresse ne répond pas.

</details>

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
3. Page **Access controls** (https://console.tailscale.com/admin/acls) : ajoutez une étiquette `tag:emploi`. Dans le fichier de politique, cherchez `tagOwners` :
   - s'il n'existe pas, ajoutez cette entrée dans l'objet principal (n'oubliez pas la virgule qui sépare les entrées) :

     ```json
     "tagOwners": { "tag:emploi": ["autogroup:admin"] }
     ```

   - s'il existe déjà, ajoutez seulement la ligne `"tag:emploi": ["autogroup:admin"]` dans cet objet.

   Cliquez sur **Save**. Source : https://tailscale.com/kb/1068/tags
   Par défaut, tous les appareils du réseau peuvent se joindre. Une règle personnalisée peut bloquer l'accès à `tag:emploi` : vérifiez-la si l'appli reste injoignable.
4. Page **Settings**, puis **Keys** (https://console.tailscale.com/admin/settings/keys), puis **Generate auth key** :
   - mettez une description ;
   - ne cochez pas « Reusable » (non réutilisable) ;
   - choisissez une expiration de 1 à 90 jours (un jour suffit, c'est le premier démarrage qui compte) ;
   - dans **Tags**, choisissez `tag:emploi` ;
   - cochez **Pre-approved** si l'approbation des appareils est activée ;
   - laissez **Ephemeral** décochée ;
   - cliquez sur **Generate key**. Source : https://tailscale.com/kb/1085/auth-keys
5. Copiez la clé. Elle commence par `tskey-auth-`. Vous en aurez besoin à l'étape 4.

   Un appareil étiqueté n'expire pas, même si la clé expire (https://tailscale.com/kb/1028/key-expiry). Si le nom `emploi` est déjà pris, le serveur prend le nom `emploi-1` : dans ce cas, l'adresse à l'étape 4 commence par `https://emploi-1.`
6. Le nom du serveur et celui du réseau deviennent visibles dans un registre public de certificats (seulement les noms, pas l'accès à l'appli). N'y mettez ni prénom ni nom.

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

Vérifiez les deux réglages sans afficher la clé :

```bash
grep '^EMPLOI_DEFAULT_URI=' .env
```

Vous devez voir votre adresse, `https://emploi.VOTRE-TAILNET.ts.net`.

```bash
grep -c '^TS_AUTHKEY=tskey-auth-' .env
```

Vous devez voir `1`.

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

#### 7. Connecter l'IA (sur le serveur)

Le serveur n'a pas de navigateur. Connectez-vous en SSH, puis tapez :

```bash
cd ~/emploi
```

Choisissez l'IA dont vous avez le compte : **Claude** ou **ChatGPT**. Suivez la procédure correspondante, dans votre terminal sur le serveur.

##### Avec Claude

1. Tapez :

   ```bash
   docker compose exec -it php claude
   ```

2. Tapez `/login`, puis Entrée.
3. Ouvrez le lien affiché sur votre ordinateur, connectez-vous à votre compte Claude. Le code s'affiche **sur la page web** : recopiez-le **dans le terminal du serveur**.
4. Tapez `/exit`, puis Entrée.
5. Dans l'appli, allez dans **Réglages**, choisissez **Claude Code**, puis cliquez sur **Enregistrer et tester**.

Vous devez voir « Claude Code répond correctement ».

##### Avec ChatGPT (Codex)

1. Dans les paramètres de sécurité de votre compte ChatGPT, activez la **connexion par code d'appareil**. Sans ce réglage, la connexion est refusée.
2. Tapez :

   ```bash
   docker compose exec -it php codex login --device-auth
   ```

3. Le terminal du serveur affiche un lien et un code. Ouvrez le lien sur votre ordinateur, connectez-vous à ChatGPT, puis saisissez le code **dans la page web**. Ne le tapez pas dans le terminal : c'est l'inverse de Claude.
4. Vérifiez la connexion :

   ```bash
   docker compose exec php codex login status
   ```

   Le message doit confirmer la connexion. S'il signale une erreur, recommencez l'étape 2.
5. Dans l'appli, allez dans **Réglages**, choisissez **Codex CLI**, puis cliquez sur **Enregistrer et tester**.

Avec Codex, l'appli ne cherche pas d'offres sur le web et ne prépare pas de notes : seul Claude Code le fait.

Ne donnez ce code à personne, ni à l'IA qui vous aide : c'est vous qui le saisissez.

La connexion survit aux mises à jour.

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
| [Sources d'offres et d'événements](docs/api-france-travail.md) | Adzuna, télétravail, France Travail : accès, inscription, identifiants, limites |
| [Fournisseurs IA](docs/fournisseurs-ia.md) | Connexion des CLI d'IA sur un serveur sans interface |
| [Déploiement](docs/deploiement.md) | Serveur Linux avec Docker et Tailscale : script, réglages, journaux, sauvegarde |
| [Discussion avec l'IA](docs/discussion.md) | Ce que fait l'IA dans l'appli, confirmation des écritures, secrets |
| [INSTALL_IA.md](INSTALL_IA.md) | Pour l'IA qui vous aide à installer l'appli (à lire par l'IA, pas par vous) |

## Installation pour les développeurs

Ces commandes servent à travailler sur le code. Pour simplement utiliser l'appli, suivez [Installer VNTP Emploi](#installer-vntp-emploi).

Avec Docker, la base est **PostgreSQL** (service `database`, jamais publié). Pour une version de développement qui affiche les erreurs en détail : `EMPLOI_APP_ENV=dev docker compose up -d`. Sans Docker, `.env.example` utilise **SQLite** (`DATABASE_URL` dans `.env`).

Sans Docker :

```bash
git clone https://github.com/flovntp/recherche-emploi emploi && cd emploi
cp .env.example .env   # avant composer install, qui le lit ; adaptez les valeurs (le .env n'est jamais versionné)
composer install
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
- **Tiers.** Les requêtes partent vers Adzuna (si vous avez une clé), vers Remotive, Himalayas et Jobicy (recherches « Full remote »), vers France Travail (offres si vous avez des identifiants, événements), et vers la CLI d'IA choisie (contenu envoyé pour générer CV et lettres ; recherche sur le web avec Claude Code). Chaque fournisseur applique ses propres conditions.

## Licence

MIT.
