# Fournisseurs d'IA (CLI) sur un serveur sans interface

VNTP Emploi génère CV et lettres en appelant la **CLI officielle** d'un fournisseur, avec l'abonnement que vous avez déjà. Mistral Vibe, en mode programmatique, utilise une clé d'API.

> **Cadre d'usage.** Un abonnement est personnel. Utilisez-le uniquement pour votre propre usage, dans le respect des conditions de chaque fournisseur. Ne partagez pas vos identifiants.

## Dans Docker : Claude Code et Codex

L'image Docker contient les CLI **Claude Code** (version 2.1.358) et **Codex** (ChatGPT, version 0.180.0), en versions figées dont l'empreinte est vérifiée. Gemini et Mistral Vibe ne sont pas dans l'image : ils apparaissent « Introuvable » dans l'assistant et ne sont pas utilisables sans modifier l'image.

- Avec Claude Code comme avec Codex, l'appli analyse le CV, calcule la concordance, rédige et répond par texte dans la discussion.
- Seul Claude Code peut aussi chercher des offres sur le web et préparer des notes dans l'appli depuis la discussion (la personne confirme avant chaque écriture).
- Hors Docker, les quatre CLI savent analyser le CV, calculer la concordance, rédiger et répondre par texte dans la discussion.
- Forfait Claude requis pour Claude Code : Pro, Max, Team ou Enterprise. Pour Codex : un compte ChatGPT.
- L'abonnement de l'IA qui vous aide à installer l'appli n'a pas à être celui de l'appli.

## Principe commun

1. Installer la CLI et s'y connecter sur une machine **avec navigateur**, ou utiliser la méthode headless du fournisseur.
2. Transférer l'identifiant prévu vers le serveur (jeton, fichier ou variable d'environnement).
3. Vérifier la connexion sur le serveur.

Ne jamais commiter un identifiant. Traitez-le comme un mot de passe.

Les jetons saisis dans l'outil sont chiffrés en base : générez et sauvegardez d'abord la clé maîtresse, voir [Chiffrement des secrets](../README.md#chiffrement-des-secrets).

## Ce que l'appli retire à l'IA

Les annonces viennent d'Internet et peuvent contenir des instructions piégées. L'appli n'attend que du texte : elle lance donc chaque CLI sans outil.

| CLI | Options ajoutées à chaque appel |
|-----|--------------------------------|
| Claude Code | `--tools ""`, `--setting-sources ""`, et une configuration MCP vide (`--strict-mcp-config`) |
| Codex | voir plus bas |
| Gemini CLI | `--policy config/ia/gemini-sans-outil.toml` (tout refuser), `--extensions none`, `--skip-trust` |
| Mistral Vibe | `--enabled-tools aucun-outil --disabled-tools 're:.*'` : Vibe annonce encore ses outils à l'IA, mais refuse de les exécuter |

- Deux exceptions, avec Claude Code seulement : la recherche d'offres garde les outils web, et la discussion garde les outils internes de l'appli (chaque écriture se confirme).
- Options de Gemini et de Mistral essayées sur Gemini CLI 0.74.1 et Vibe 3.2.9, face à un faux serveur, sans compte réel. Une version plus ancienne peut refuser ces options.

## Où trouver le programme

Le programme lancé ne se choisit pas dans l'appli, pour qu'aucune page web ne puisse le changer. S'il n'est pas dans le `PATH` du serveur, indiquez son chemin complet dans `.env` : `CLAUDE_BIN`, `CODEX_BIN`, `GEMINI_BIN` ou `VIBE_BIN`.

## Où saisir le jeton ou la clé

L'assistant de configuration (`/assistant`, étape 1) permet de coller le jeton Claude Code (`CLAUDE_CODE_OAUTH_TOKEN`) ou la clé Mistral (`MISTRAL_API_KEY`). La valeur est gardée en base, dans `DATA_DIR` (hors du dépôt), et n'est jamais réaffichée : seul l'état « configurée » ou « absente » apparaît. Si la variable d'environnement correspondante est remplie sur le serveur, **elle reste prioritaire** sur la valeur saisie dans l'interface. Codex et Gemini se connectent par leur propre commande sur le serveur : l'assistant donne seulement la commande à copier.

## Claude Code

- Sur une machine avec navigateur : `claude setup-token` génère un jeton OAuth valable un an. Il n'est enregistré nulle part : copiez-le.
- Sur le serveur, dans `.env` :

```dotenv
CLAUDE_CODE_OAUTH_TOKEN=exemple-jeton-a-remplacer
```

- Prérequis : forfait Pro, Max, Team ou Enterprise.
- Sortie structurée : `claude -p --output-format json` (et `--json-schema`).
- Source : <https://code.claude.com/docs/en/authentication#generate-a-long-lived-token>

## Codex CLI (abonnement ChatGPT)

Version dans l'image Docker : codex-cli 0.180.0, testée sur un serveur Docker. Vérifié sur codex-cli 0.178 pour le reste des commandes.

- Dans Docker, connexion par code d'appareil : activer ce réglage dans les paramètres de sécurité de ChatGPT (sinon la connexion est refusée), puis, dans le dossier du projet, `docker compose exec -it php codex login --device-auth`. Le terminal affiche un lien et un code : le code se saisit **sur la page ChatGPT**, et non dans le terminal (à l'inverse de Claude). Procédure pas à pas : README, étape 6.
- Vérifier dans Docker : `docker compose exec php codex login status`.
- La connexion est rangée dans `~/.codex`, donc dans le volume `claude` de Docker, et survit aux mises à jour.
- L'appli lance toujours Codex en le privant du shell, du web, de la lecture d'images et des connecteurs du compte, sans lire la configuration locale, dans un dossier vide propre à chaque appel. Cela réduit fortement le risque qu'une annonce piégée lui fasse lire des clés.
- Serveur sans navigateur : `codex login --device-auth`.
- Alternative : copier `~/.codex/auth.json` de la machine connectée vers le même chemin du serveur.
- Vérifier : `codex login status`.
- Non interactif : `codex exec` avec `--json`, `-o/--output-last-message <fichier>`, `--output-schema <fichier>`, `--skip-git-repo-check`.
- Sources : <https://github.com/openai/codex> et `codex exec --help`.

## Gemini CLI (compte Google)

> **Changement.** Le site indique que Gemini CLI a été remplacé par **Antigravity CLI** le 18 juin 2026 pour les comptes gratuits et Google One. Vérifiez quelle CLI votre compte utilise avant d'installer.

- La connexion Google exige un navigateur sur une machine qui communique avec le terminal.
- En mode sans interface, Gemini utilise un identifiant déjà en cache, sinon :
  - une clé `GEMINI_API_KEY` ;
  - ou Vertex AI : `GOOGLE_CLOUD_PROJECT`, `GOOGLE_CLOUD_LOCATION`, `GOOGLE_APPLICATION_CREDENTIALS`.
- Non interactif : `-p/--prompt`, `--output-format json`.
- Sources : <https://geminicli.com/docs/get-started/authentication/> et <https://geminicli.com/docs/cli/headless/>

## Mistral Vibe

- Installation : `curl -LsSf https://mistral.ai/vibe/install.sh | bash` ou `uv tool install mistral-vibe`.
- Non interactif : `vibe --prompt "…" --output json --max-turns N`.
- En mode programmatique, la CLI utilise `MISTRAL_API_KEY`, créée sur chat.mistral.ai (Code > Extensions > Vibe CLI).

```dotenv
MISTRAL_API_KEY=exemple-cle-a-remplacer
```

- La connexion par forfait Mistral n'est documentée que pour l'usage interactif : **non documenté officiellement** pour l'usage sans interface.
- Sources : <https://docs.mistral.ai/vibe/code/cli/work-with-cli> et <https://docs.mistral.ai/vibe/code/cli/api-keys-profiles>
