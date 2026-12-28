# Serveur MCP

VNTP Emploi expose un serveur MCP. Claude (ou un autre client) peut lire votre suivi et proposer des changements. Il ne modifie jamais rien seul.

Deux façons de le joindre :

- **HTTP** : le point `/mcp`, protégé par un jeton. C'est celui des clients (Claude Code, Claude Desktop…).
- **stdio** : la commande `php bin/console app:mcp:serveur`, lancée par l'appli elle-même pour la discussion. Pas de jeton : c'est un processus local.

## Ce que Claude peut faire

Le serveur expose **14 outils**. Aucun ne supprime quoi que ce soit.

### Lecture (8 outils)

| Outil | Rôle |
|-------|------|
| `lire_profil` | Lit le profil : identité, accroche, expériences (avec leur « id »), compétences, formations, langues, liens |
| `lister_recherches` | Liste les recherches d'offres enregistrées |
| `chercher_offres` | Cherche parmi les offres déjà trouvées par la veille (50 résultats au plus) |
| `lister_candidatures` | Liste les candidatures, avec filtres par statut ou texte (100 au plus) |
| `lire_candidature` | Lit une candidature en détail et son historique d'échanges |
| `relances_dues` | Candidatures à relancer d'ici dimanche, retards compris |
| `tableau_de_bord` | Chiffres du suivi : total, actives, entretiens, refus, taux de réponse… |
| `lister_bibliotheque` | Liste les métiers de la bibliothèque de CV (jamais le contenu des PDF) |

### Écriture par proposition (6 outils)

| Outil | Rôle |
|-------|------|
| `proposer_modification_profil` | Propose de modifier le profil |
| `proposer_recherche` | Propose de créer ou modifier une recherche d'offres |
| `proposer_candidature` | Propose d'ajouter une candidature au suivi |
| `proposer_mise_a_jour_candidature` | Propose de modifier des champs ou le statut d'une candidature |
| `proposer_echange` | Propose de noter un échange (mail, appel, entretien) |
| `proposer_metier` | Propose de créer un métier dans la bibliothèque de CV |

### Principe des propositions

Les outils `proposer_*` **ne modifient rien**. Ils déposent une proposition, avec un numéro et un résumé « ancien → nouveau ». Vous la confirmez dans l'appli : rien n'est enregistré avant votre accord.

Voir [Confirmer les propositions](#confirmer-les-propositions).

## Brancher Claude (dans l'appli)

Ouvrez la configuration à l'**étape 6, « Branchement dans Claude (MCP) »** (`/assistant/etape/6`), de préférence à l'adresse que le client utilisera : c'est elle qui est recopiée dans les réglages.

1. « Créer le jeton ».
2. Le jeton s'affiche **une seule fois**, masqué (« Afficher » le montre 30 secondes).
3. Copiez la commande **Claude Code** ou la configuration **Claude Desktop** : la copie contient le jeton, le texte à l'écran non.

Le jeton est enregistré **chiffré**. Ensuite, l'étape propose « Remplacer le jeton » et « Débrancher » : dans les deux cas, les clients déjà configurés cessent de fonctionner.

Si l'adresse consultée n'est pas acceptée par `/mcp`, l'étape le dit (voir [Adresse et hôtes acceptés](#adresse-et-hôtes-acceptés)).

Le chiffrement demande la clé maîtresse `APP_CLE_SECRETS`. Générez-la et sauvegardez-la avant, voir la section [Chiffrement des secrets](../README.md#chiffrement-des-secrets) du README.

## Confirmer les propositions

Les propositions d'un client branché sur `/mcp` arrivent sur l'écran **« À confirmer »** (`/propositions`, menu « Plus », avec le nombre en attente). La réponse de chaque outil `proposer_*` donne cette adresse (`adresse_confirmation`), pour que Claude vous la transmette.

Chaque carte montre l'ancienne et la nouvelle valeur. « Confirmer » (avec une case par écriture s'il y en a plusieurs) enregistre, « Annuler » ne change rien. Une proposition ne se traite qu'une fois.

Les propositions de la discussion intégrée restent dans son fil.

## Jeton : autres façons

**En secours, par la commande**

```bash
php bin/console app:mcp:generer-jeton
```

La commande génère le jeton, l'enregistre chiffré et l'affiche une seule fois, avec la ligne `claude mcp add` à copier. La relancer remplace le jeton.

**Par l'environnement du serveur**

```dotenv
# .env.local (valeur fictive)
MCP_TOKEN=exemple-jeton-a-remplacer
```

Une valeur dans l'environnement reste **prioritaire** sur celle enregistrée en base. Ne jamais commiter `.env.local`.

Les clients envoient le jeton dans l'en-tête `Authorization: Bearer <jeton>`.

### Réponses

- **503** : aucun jeton configuré. Le serveur est désactivé.
- **401** : jeton absent ou faux.

## Adresse et hôtes acceptés

`/mcp` accepte les requêtes en **POST**, en mode sans session : chaque requête est complète. `GET` et `DELETE` ne sont pas utilisés et reçoivent une erreur `405`.

Hôtes acceptés :

- `localhost` et `127.0.0.1` ;
- l'hôte de `DEFAULT_URI` ;
- les hôtes de `MCP_HOTES_AUTORISES`, séparés par des virgules. Exemple, pour une adresse Tailscale :

```dotenv
MCP_HOTES_AUTORISES=100.64.0.10,serveur-exemple.tailnet-exemple.ts.net
```

Tout autre hôte est refusé.

## Branchement à Claude Code

Commande produite par l'étape 6, ou par `app:mcp:generer-jeton` (adresse et jeton fictifs) :

```bash
claude mcp add --transport http vntp-emploi https://serveur-exemple.tailnet-exemple.ts.net/mcp \
  --header "Authorization: Bearer <jeton>"
```

La commande enregistre le serveur sans valider le jeton : vérifiez avec `claude mcp list`.
Source : <https://code.claude.com/docs/en/mcp>

## Branchement à Claude Desktop

Les « connecteurs personnalisés » (remote MCP) passent par le **cloud d'Anthropic**. Ils ne peuvent donc pas joindre un serveur accessible seulement par Tailscale.

Solution : un relais local dans `claude_desktop_config.json`, qui transmet vers l'URL Tailscale. La machine de Claude Desktop doit être sur le tailnet.

```json
{
  "mcpServers": {
    "vntp-emploi": {
      "command": "npx",
      "args": [
        "mcp-remote",
        "https://serveur-exemple.tailnet-exemple.ts.net/mcp",
        "--header",
        "Authorization: Bearer ${VNTP_MCP_TOKEN}"
      ],
      "env": { "VNTP_MCP_TOKEN": "<jeton>" }
    }
  }
}
```

Sur une adresse en `http://` autre que la machine elle-même, `mcp-remote` demande en plus l'argument `--allow-http` (l'étape 6 l'ajoute).

Source : <https://support.claude.com/en/articles/11175166-getting-started-with-custom-connectors-using-remote-mcp>

> Tailscale Funnel rendrait l'instance publique : ce n'est pas le réglage par défaut, c'est un choix assumé à faire en connaissance de cause.

## Autres clients

Utiliser l'URL `https://…/mcp` et l'en-tête `Authorization: Bearer <jeton>`. Documentation MCP : <https://modelcontextprotocol.io>.
