# Recherches enregistrées et notifications

## Offres nouvelles par recherche

Une offre reste unique (fusion par empreinte : entreprise + intitulé + commune, ou « remote »), mais chaque recherche garde la liste de ce
qu'elle a déjà vu (table `recherche_offre`, une ligne par couple, supprimée avec la recherche). Une offre est **nouvelle pour une
recherche** tant que ce lien n'existe pas : une offre déjà vue par une autre recherche compte donc comme nouvelle pour la seconde.

## Cadence de la veille

Le planning se réveille toutes les 10 minutes. Ensuite :

- **Pause de nuit** : aucun passage de 22 h à 7 h, heure de Paris (quel que soit le fuseau du serveur). Les lancements manuels
  (bouton « Lancer », `app:veille:lancer`) ne sont pas bloqués.
- **Fréquence globale** (Réglages, 4 fois par jour par défaut) : Himalayas, Jobicy et Remotive suivent cette fréquence.
- **Adzuna** : chaque critère a son intervalle, d'au moins **4 h**, calculé pour tenir le quota du mois. Le compteur en base reste
  prioritaire : quota atteint, plus aucun appel.
- **Recherche par l'IA** : toutes les **6 h** par recherche, en une seule requête avec tous les intitulés reliés par « ou ».

Un passage n'interroge que les sources **dues** pour un critère ; les autres ne donnent que leur cache et ne coûtent rien.

### Intervalle Adzuna

Les appels n'ont lieu que pendant 15 h de jour par jour (la nuit est en pause). L'intervalle d'un critère est :

`max(4 h, heures de jour restantes du mois × critères actifs ÷ appels restants, converti en temps réel)`

Le « converti en temps réel » (× 24/15) tient compte du fait que la nuit passe aussi : l'expression se réduit à
*temps restant du mois × critères actifs ÷ appels restants*. Il est recalculé à chaque appel.

- 25 appels par mois, un critère, début de mois : environ 29 h, soit à peu près un jour. **C'est voulu** : le quota est petit.
- 1 000 appels par mois : le plancher de 4 h s'applique.
- Plus il y a de critères actifs, plus l'intervalle de chacun s'allonge (le quota se partage).

## Notifications push

1. Sur chaque appareil, ouvrir l'étape 5 du guidage (ou la page Recherches) et toucher « Activer les notifications ». Au tout premier
   abonnement, l'appli crée elle-même les clés (la privée est chiffrée dans le coffre) : aucune commande à lancer.
2. Recommandé : renseigner `VAPID_SUJET` (voir `.env.example`), de préférence `mailto:vous@exemple.fr`, sinon `DEFAULT_URI` est utilisée.

Sur iPhone et iPad, l'appli doit d'abord être installée (Safari : Partager, puis « Sur l'écran d'accueil ») et ouverte depuis son icône.

Depuis le web, des clés existantes ne sont **jamais** remplacées (cela désabonnerait tout le monde). Solution de secours en ligne de
commande : `php bin/console app:notifications:generer-cles` crée les clés si elles manquent ; `--forcer` les remplace (clés perdues,
illisibles ou incomplètes), après quoi chaque appareil doit réactiver ses notifications. Dans tous les cas, la clé de chiffrement des
secrets (`APP_CLE_SECRETS`, voir `.env.example`) doit être en place.

L'étape 5 du guidage passe à « fait » dès qu'un appareil s'abonne.

À la fin du passage d'une recherche dont `notifier` est vrai, s'il reste N ≥ 1 offres nouvelles qui passent les filtres (salaire,
concordance), une seule notification part : « N nouvelles offres de <titre> » (« 1 nouvelle offre de … » au singulier). Toucher la
notification ouvre directement l'offre s'il n'y en a qu'une, avec un retour vers sa recherche ; sinon, la liste de la recherche. Un
abonnement répondu 404 ou 410 est supprimé ; un échec d'envoi est journalisé et n'interrompt jamais la veille.

Le salaire d'une recherche est en euros. Une offre dans une autre devise est convertie au dernier taux de la
[Banque centrale européenne](https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml) (sans clé, gardé 24 h), pour la
liste comme pour les notifications. Un salaire en texte libre (« $75k - $95k », « $14 - $20/hour » chez Remotive) est lu et
ramené à l'année. Devise inconnue : le montant est compté comme des euros ; aucun taux disponible : l'offre n'est pas masquée.
La liste n'affiche que des euros : « 50 – 60 k€/an », « ≈ 49 – 62 k€/an » s'il est converti, « ≈ 33 – 47 €/h (≈ 60 – 85 k€/an) » s'il est à l'heure. Le texte
d'origine ne reste que s'il ne peut pas être converti.

### Contrat HTTP (JSON, même origine)

| Appel | Réponse |
|---|---|
| `GET /notifications/cle` | `{"clePublique": "…" ou null, "jeton": "…"}` (null tant que les clés n'existent pas) ; ne crée rien |
| `POST /notifications/cles` | `{"clePublique": "…"}` ; 201 (créées), 200 (existaient, rien ne change), 403 (jeton), 503 `{"erreur": "…"}` (clé de chiffrement absente, ou clés incomplètes) |
| `POST /notifications/abonnements` | corps `PushSubscription.toJSON()` (`endpoint`, `keys.p256dh`, `keys.auth`) ; 201 (créé), 200 (clés mises à jour), 422 (service push inconnu ou clés manquantes), 403 (jeton) |
| `DELETE /notifications/abonnements` | corps `{"endpoint": "…"}` ; 200, idempotent |
| `POST /notifications/essai` | corps `{"endpoint": "…"}` (facultatif : celui de cet appareil) ; envoie à **tous** les appareils abonnés ; `{"envoyees": n, "supprimees": n, "echecs": n, "message": "…", "appareilAbonne": true, false ou null}` (`message` : le bilan en français, affiché tel quel ; `appareilAbonne` : l'endpoint est-il encore enregistré après l'envoi, null s'il n'est pas donné) ; 403 (jeton), 409 sans abonné, 503 sans clés (`{"erreur": "…"}`) |

Les quatre appels d'écriture exigent l'en-tête `X-CSRF-Token` avec le `jeton` reçu de `GET /notifications/cle`.
Seuls les services push connus sont acceptés comme `endpoint` (https ; `fcm.googleapis.com`, `updates.push.services.mozilla.com`,
`web.push.apple.com`, `*.push.apple.com`, `*.notify.windows.com`).

L'en-tête `Topic` envoyé au service push est un hachage du `tag` (32 caractères base64url) : un tag envoyé tel quel peut être
refusé (Apple répond 400 `BadWebPushTopic` à certaines longueurs, dont celle de « essai »).

Un envoi qui échoue apparaît dans le journal du conteneur sous « Notification push non remise », avec l'hôte du service push, le
statut HTTP et le code `reason` (jamais l'endpoint complet, qui est un secret).

### Message reçu par `public/sw.js`

```json
{"titre": "3 nouvelles offres de Développeur PHP", "corps": "…", "url": "/offres?recherche=12", "icone": "/icones/icone-192.png", "badge": "/icones/icone-192.png", "tag": "recherche-12"}
```

L'`url` est construite par le serveur à partir de l'identifiant de la recherche (jamais depuis une offre) ; le service worker
n'ouvre que la même origine. `/offres?recherche=ID` filtre la liste sur les offres vues par la recherche.

## Rappel des relances

Le matin, à partir de 9 h (heure de Paris) et jamais à partir de 20 h, une seule notification groupée annonce les relances arrivées
à échéance : « 2 relances à faire », les trois premières (entreprise — intitulé) dans le corps, un appui ouvre `/suivi`.

- Seuls les statuts relançables comptent (ni « À envoyer », ni « Refusée », ni « Offre reçue »).
- Chaque relance est annoncée une fois : sont retenues les dates prévues après le dernier rappel et jusqu'à aujourd'hui (au tout
  premier passage, celles d'aujourd'hui seulement).
- Le rappel est noté seulement si au moins un appareil a reçu la notification, ou s'il n'y avait rien à annoncer ; sinon il est
  retenté au réveil suivant du planning (10 minutes).
- Un seul rappel par jour : une relance fixée au jour même après le passage n'est pas annoncée.
- Se désactive dans Réglages, « Relance des candidatures ».

Il faut que le planificateur tourne (`php bin/console messenger:consume scheduler_default`).

## Concordance (point d'accroche)

`App\Offre\Concordance\EvaluateurConcordance` : `evaluer(Recherche, list<Offre>)` est appelée sur les offres nouvelles d'un passage, avant
le filtrage et la notification ; `score(Recherche, Offre): ?int` lit le score déjà calculé (nul = non calculé). Un score nul n'écarte
jamais une offre ; si `masquerSousSeuil` est vrai et que le score calculé est sous `seuilConcordance`, l'offre n'est pas notifiée
(et sera masquée de la liste). Implémentation du service : `EvaluateurConcordanceIa` (`EvaluateurConcordanceNul` ne sert plus qu'aux tests).

### Calcul par l'IA

- Une analyse par **offre** (table `analyse_concordance`), partagée par toutes les recherches : score 0–100, correspondances avec preuve,
  manques, compétences demandées (`couverte`, `proche`, `absente`, puis `ajoutee`), date de calcul, empreinte du profil utilisé.
  Niveau : `forte` ≥ 75, `moyenne` de 50 à 74, `faible` < 50.
- La veille calcule les offres nouvelles sans analyse, **un appel par lot de 5 offres**. Sans fournisseur d'IA ou avec un profil vide,
  rien n'est fait ; une erreur de l'IA est journalisée, arrête les lots suivants du passage et laisse l'offre « non calculée ».
- La réponse est bornée côté PHP : score entre 0 et 100, état inconnu → `absente`, libellés à 120 caractères, 20 compétences au plus,
  identifiant d'offre inconnu ignoré.
- `POST /offres/{id}/concordance` (jeton `concordance<id>`) recalcule tout de suite (une à deux minutes) ; sans fournisseur, le message
  flash l'explique. `POST /profil/competences` (jeton `competence`, champs `competence` et `offre`) ajoute la compétence au profil sans
  doublon (casse ignorée) et la passe à `ajoutee` dans toutes les analyses déjà calculées, sans appel à l'IA : le score ne bouge qu'au recalcul.
- Page `/offres?recherche=ID` : la case « Masquer les offres sous ce seuil » (proposée si la recherche a un seuil) est cochée à l'arrivée
  quand la recherche masque ; une fois le formulaire envoyé, la case décide. Un score absent ne masque jamais.
