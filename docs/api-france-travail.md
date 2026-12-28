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
- Limites d'usage : la clé gratuite (usage personnel) est limitée à **25 appels par mois** (chiffre affiché dans le compte Adzuna).
- Sources : <https://developer.adzuna.com/overview> et <https://developer.adzuna.com/docs/search>.

Dans `.env` :

```dotenv
ADZUNA_APP_ID=exemple-app-id
ADZUNA_APP_KEY=exemple-app-key
ADZUNA_COUNTRY=fr
ADZUNA_APPELS_PAR_MOIS=25
```

**Plafond mensuel.** Le nombre d'appels du mois calendaire est compté **en base** (table `appel_source`, pas dans le cache,
qui est vidé à chaque déploiement). Chaque critère (intitulé + zone) n'est réinterrogé qu'après un intervalle
d'au moins 4 h, calculé pour tenir le quota du mois (détail dans `docs/notifications.md`) ; entre deux appels, les offres du dernier appel sont renvoyées, en
résultat non complet (aucune offre n'expire à tort). Quota atteint, ou réponse HTTP 429 d'Adzuna : la source se tait sans
erreur jusqu'au mois suivant. Le bouton « Tester » fait un vrai appel, qui compte dans le quota. L'assistant (étape 3)
affiche « X appels utilisés sur 25 ce mois-ci ».

## 3 quater. Sources d'offres en télétravail (sans clé)

Actives par défaut, uniquement pour les recherches full remote ; chacune se coupe par `REMOTIVE_ENABLED`, `HIMALAYAS_ENABLED`
ou `JOBICY_ENABLED` (`false`). Les listes sont gardées 6 h en cache, filtrées localement par intitulé ; chaque offre
renvoie vers l'annonce d'origine, avec le nom de la source sur le bouton (sauf Himalayas, qui ne demande que le lien).

- **Remotive** : `https://remotive.com/api/remote-jobs`.
- **Himalayas** : `https://himalayas.app/jobs/api/search` (mot-clé `q`, pays `country=FR`). Conditions : lien visible vers
  l'annonce sur himalayas.app, lien de candidature repris tel quel, pas de redistribution, offres expirées retirées.
  Une clé gratuite facultative (60 requêtes/min) n'est pas utilisée. **Chemin, paramètres et champs non vérifiés dans la
  documentation officielle** (<https://himalayas.app/api.md>) : constantes en tête de `src/Offre/Source/Himalayas.php`.
- **Jobicy** : `https://jobicy.com/api/v2/remote-jobs?count=50&geo=france` (endpoint historique ; le nouvel endpoint
  `/api/jobs` n'a pas été vérifié). Conditions : citer Jobicy, garder le lien vers sa page, ne pas présenter les offres
  comme les nôtres. Une synchro par heure au plus est conseillée (cache de 6 h).

## 3 bis. Réglages côté code (lot 2)

Variables optionnelles (défauts dans `config/services.yaml`) : `FRANCE_TRAVAIL_TOKEN_URL` (URL du jeton, realm `/partenaire`),
`FRANCE_TRAVAIL_API_URL`, `FRANCE_TRAVAIL_SCOPES` (offres), `FRANCE_TRAVAIL_EVENTS_SCOPES` et `FRANCE_TRAVAIL_EVENTS_PATH`
(événements). Les défauts sont les valeurs habituelles ; **à vérifier sur la fiche de chaque API** après souscription,
surtout pour les événements (chemin, paramètres `commune`/`distance`, scope). Le nom de la ville est
converti en code INSEE par l'API ouverte geo.api.gouv.fr (mise en cache 30 jours).

## 3 ter. Recherche par l'IA (source « Recherche par l'IA »)

Quand les API d'offres sont fermées ou limitées, l'agent du fournisseur d'IA choisi dans les Réglages peut chercher lui-même les offres sur le web. Aujourd'hui, seul **Claude Code** le permet (`claude -p` avec les seuls outils `WebSearch` et `WebFetch` : ni commande, ni écriture de fichier, ni MCP).

- La source s'active toute seule dès que Claude est le fournisseur choisi et installé.
- Elle ne tourne que dans la **veille planifiée** (planning ou commande), jamais dans une requête web : un appel dure plusieurs minutes (délai maximal : 10 min).
- **Toutes les 6 h au plus et par recherche** : tous les intitulés d'une recherche partent dans une seule requête, reliés par « ou ». Le résultat est gardé entre deux appels. Chaque appel **consomme votre abonnement Claude**.
- Seules les offres de moins de 30 jours, avec un lien http(s), sont gardées. Le site d'origine apparaît dans la description (« via … »).
- **À vérifier vous-même** : l'IA peut se tromper. Elle ne prouve jamais qu'une offre a disparu, donc elle ne fait expirer aucune offre.
- Le bouton « Lancer » d'une recherche et le guidage n'affichent que les résultats déjà en cache.

## 4. Déclaration de démarche (étape ultérieure)

L'API « Déclaration de démarche » (France Travail Connect, en écriture) reste « à venir » au 24/12/2026, avec accès conditionné sur demande (formulaire ci-dessus). **Non implémentée.**
