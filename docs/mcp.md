# Serveur MCP

VNTP Emploi expose un serveur MCP en **HTTP streamable**, protégé par un **jeton**. Il est joignable à la même adresse Tailscale que l'application (voir [déploiement](deploiement.md#7-https-par-tailscale)). Le chemin `/mcp` est celui retenu par le projet.

> **Squelette.** Les noms exacts des outils seront complétés avec le lot MCP. Les outils ci-dessous sont **prévus**, pas encore disponibles.

## Outils prévus

| Outil | Rôle |
|-------|------|
| `lister_offres` / `chercher_offres` | Lister et chercher des offres (Adzuna, et France Travail si activé) |
| `lister_candidatures` / `chercher_candidatures` | Lister et chercher des candidatures |
| `ajouter_candidature` / `mettre_a_jour_candidature` | Créer ou modifier une candidature |
| `noter_echange` | Noter un échange (mail, appel, entretien) |
| `relances_dues` | Relances à faire |
| `tableau_de_bord` | Synthèse des candidatures |
| `bibliotheque_cv` | Lister les CV disponibles |
| `generer_cv` / `generer_lettre` | Lancer une génération de CV ou de lettre (PDF) |

## Jeton

Défini dans `.env` (valeur fictive) :

```dotenv
MCP_TOKEN=exemple-jeton-a-remplacer
```

Générer une valeur : `openssl rand -hex 32`. Ne jamais la commiter. Les clients l'envoient dans l'en-tête `Authorization: Bearer <jeton>`.

## Branchement à Claude Code

```bash
claude mcp add --transport http vntp-emploi https://<machine>.<tailnet>.ts.net/mcp \
  --header "Authorization: Bearer <jeton>"
```

La commande enregistre le serveur sans valider le jeton : vérifiez avec `claude mcp list`.
Source : <https://code.claude.com/docs/en/mcp>

## Branchement à Claude Desktop

Les « connecteurs personnalisés » (remote MCP) acceptent un jeton Bearer, mais la connexion part du **cloud d'Anthropic**. Le serveur doit donc être public en HTTPS : un serveur joignable seulement par Tailscale ne l'est pas.

Solution retenue : un serveur local dans `claude_desktop_config.json` qui relaie vers l'URL Tailscale. La machine de Claude Desktop doit être sur le tailnet.

```json
{
  "mcpServers": {
    "vntp-emploi": {
      "command": "npx",
      "args": [
        "mcp-remote",
        "https://<machine>.<tailnet>.ts.net/mcp",
        "--header",
        "Authorization: Bearer ${VNTP_MCP_TOKEN}"
      ],
      "env": { "VNTP_MCP_TOKEN": "<jeton>" }
    }
  }
}
```

Source : <https://support.claude.com/en/articles/11175166-getting-started-with-custom-connectors-using-remote-mcp>

> Tailscale Funnel rendrait l'instance publique : ce n'est pas le réglage par défaut, c'est un choix assumé à faire en connaissance de cause.

## Autres clients

Utiliser l'URL `https://…/mcp` et l'en-tête `Authorization: Bearer …`. Documentation MCP : <https://modelcontextprotocol.io>.
