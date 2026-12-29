# Discussion avec l'IA

L’icône de discussion (barre de chaque écran) ouvre un panneau : 400 px à droite dès 1000 px de large, plein écran en dessous. Sur ordinateur, sa largeur se règle en glissant son bord gauche (ou avec les flèches du clavier) ; elle est gardée dans le navigateur, et un double-clic rend celle d’origine. Échap ou l’icône le referme et rend le focus à l’icône.

La discussion utilise un serveur MCP interne à l'appli, lancé par elle : il n'y a rien à régler.

## Ce que fait l'IA

- **Claude Code** converse par `claude -p --output-format json --mcp-config <fichier> --strict-mcp-config --tools "" --allowedTools "mcp__vntp-emploi__*"`. Aucun outil intégré (ni shell, ni fichiers) : Claude n'agit que par les outils du serveur MCP de l'appli (`php bin/console app:mcp:serveur`, en stdio, sans jeton). Le fichier de configuration est temporaire, sans secret, et supprimé à la fin du tour.
- La discussion reprend par `--resume <session_id>` (identifiant lu dans l'enveloppe JSON, gardé en base). « Nouvelle discussion » efface le fil et la session ; ce qui est déjà noté reste noté.
- **Codex, Gemini, Mistral Vibe** reçoivent les derniers échanges dans le prompt, sans MCP : ils répondent mais ne peuvent proposer aucune écriture. Le panneau le dit.

## Parler d'une offre

Depuis « Postuler », une fois le CV adapté et la lettre générés, **En discuter avec l'IA** ouvre le même panneau, même fil, avec l'étiquette « À propos de : intitulé · entreprise », que l'on peut retirer. Poser ou retirer ce contexte n'appelle pas l'IA : rien ne part avant votre message.

L'IA reçoit alors l'annonce, la concordance, le CV adapté, la lettre et les instructions données (ni les notes, ni le contact, ni les échanges du suivi). Ce bloc n'apparaît pas dans le fil et n'y est pas conservé. Claude ne le reçoit qu'une fois par session, puis de nouveau s'il change (autre offre, CV ou lettre régénérés) ; les fournisseurs sans MCP le reçoivent à chaque message.

Pour retoucher la lettre ou le CV, l'IA donne le nouveau texte dans la discussion : copiez-le vous-même, l'appli ne le remplace pas.

« Nouvelle discussion » retire aussi le contexte, tout comme la suppression de l'offre.

## Confirmation

Les outils `proposer_*` ne modifient rien : ils déposent une `PropositionEcriture`. Le fil l'affiche en carte « Je vais noter… » (ancienne → nouvelle valeur, une case par écriture quand il y en a plusieurs). Seul le clic sur **Confirmer** appelle `AppliqueurPropositions::appliquer()` (`DecisionProposition`) ; **Annuler** ne change rien. Une proposition ne se traite qu'une fois, et seules celles affichées dans le fil peuvent l'être ici.

## Secrets et contenu non fiable

- Un message qui contient une clé ou un jeton (secret connu du coffre, forme `sk-…`, longue suite sans espace) est refusé : il n'est ni envoyé, ni conservé ; le fil renvoie vers Réglages.
- Tout texte conservé passe par `CoffreSecrets::masquer()`. Le texte d'un CV déposé n'est pas gardé.
- Le texte de l'IA est échappé par Twig (jamais `|raw`) ; le JavaScript n'insère que le texte de l'utilisateur, par `textContent`.

## CV

Un PDF (5 Mo au plus) glissé ou joint par le trombone est lu par `LecteurPdf`, puis son texte part à l'IA, qui propose le profil par `proposer_modification_profil` et pose ses questions une par une dans le fil. Rien n'est écrit dans le profil avant confirmation.

## Fichiers

`src/Discussion/` (historique, tour de parole, décision, vues), `src/Controller/DiscussionController.php`, `templates/discussion/`, `assets/controllers/discussion_controller.js`.
