# API France Travail et Adzuna

Vérifié le 24/12/2026 sur data.gouv.fr et les portails cités.

## 1. Catalogue des API France Travail

| API | Accès | Limite | Source |
|-----|-------|--------|--------|
| Offres d'emploi v2 | **Accès restreint** : plus exposée en libre-service sur francetravail.io, le temps d'analyser ses conditions de diffusion et de réutilisation. Particuliers : « ne peut pas accéder aux données ». Les demandes passent par instruction préalable ; les applications déjà autorisées fonctionnent encore. | 10 appels/s | [data.gouv.fr](https://www.data.gouv.fr/dataservices/api-offres-demploi) |
| Mes Évènements Emploi | **Ouvert** : inscription sur [francetravail.io/inscription](https://francetravail.io/inscription) | 10 appels/s | [data.gouv.fr](https://www.data.gouv.fr/dataservices/api-mes-evenements-emploi) |
| Marché du travail | **Ouvert** (non utilisé pour l'instant) | 10 appels/s | [data.gouv.fr](https://www.data.gouv.fr/dataservices/api-marche-du-travail) |
| Déclaration de démarche (France Travail Connect, écriture) | **« à venir »** au 24/12/2026 ; accès sur demande : [formulaire](https://francetravail.io/produits-partages/cas-usage/dispositif-france-travail-connect/demande-acces) | — | [data.gouv.fr](https://www.data.gouv.fr/dataservices/dispositif-api-france-travail-connect) |

**Conséquence pour l'outil.** Le connecteur France Travail est **optionnel** : il ne s'active que si l'utilisateur dispose d'identifiants autorisés. Adzuna est la source principale. La décision sur d'éventuelles sources distantes supplémentaires est en attente.

## 2. Identifiants France Travail

Les valeurs du jeton OAuth2 (URL, `realm`, scopes) se lisent sur la fiche de l'API dans l'espace développeur, **après souscription** : la documentation de francetravail.io n'est lisible qu'une fois connecté.

L'outil les prend dans `.env` :

```dotenv
FRANCE_TRAVAIL_CLIENT_ID=exemple-client-id
FRANCE_TRAVAIL_CLIENT_SECRET=exemple-secret
FRANCE_TRAVAIL_SCOPES=exemple-scopes-a-copier-depuis-la-fiche
```

Ne jamais commiter ces valeurs.

## 3. Adzuna

- Inscription : <https://developer.adzuna.com/signup> (on obtient `app_id` et `app_key`).
- Recherche (pays `fr`) :
  `https://api.adzuna.com/v1/api/jobs/fr/search/{page}?app_id=…&app_key=…&what=…&where=…&distance=…`
- Limites d'usage : non publiées sur les pages de documentation ; voir les conditions d'utilisation.
- Sources : <https://developer.adzuna.com/overview> et <https://developer.adzuna.com/docs/search>.

Dans `.env` :

```dotenv
ADZUNA_APP_ID=exemple-app-id
ADZUNA_APP_KEY=exemple-app-key
ADZUNA_COUNTRY=fr
```

## 3 bis. Réglages côté code (lot 2)

Variables optionnelles (défauts dans `config/services.yaml`) : `FRANCE_TRAVAIL_TOKEN_URL` (URL du jeton, realm `/partenaire`),
`FRANCE_TRAVAIL_API_URL`, `FRANCE_TRAVAIL_SCOPES` (offres), `FRANCE_TRAVAIL_EVENTS_SCOPES` et `FRANCE_TRAVAIL_EVENTS_PATH`
(événements). Les défauts sont les valeurs habituelles ; **à vérifier sur la fiche de chaque API** après souscription,
surtout pour les événements (chemin, paramètres `commune`/`distance`, scope). Le nom de la ville est
converti en code INSEE par l'API ouverte geo.api.gouv.fr (mise en cache 30 jours).

## 4. Déclaration de démarche (étape ultérieure)

L'API « Déclaration de démarche » (France Travail Connect, en écriture) reste « à venir » au 24/12/2026, avec accès conditionné sur demande (formulaire ci-dessus). **Non implémentée.**
