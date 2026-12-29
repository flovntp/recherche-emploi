<?php

declare(strict_types=1);

namespace App\Offre\Source;

use App\Configuration\CoffreSecrets;
use App\Devise\ConvertisseurEuros;
use App\Offre\ChercheLesOffres;
use App\Offre\ErreurSource;
use App\Offre\OffreBrute;
use App\Offre\PeriodeSalaire;
use App\Offre\Quota\BudgetAdzuna;
use App\Offre\ResultatSource;
use App\Offre\SourceCadencee;
use App\Recherche\CritereRecherche;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Source principale : API Adzuna (app_id / app_key). En full remote, la recherche demande le mot-clé télétravail ou remote.
 * La clé gratuite est limitée à quelques appels par mois (BudgetAdzuna) : chaque critère n'est réinterrogé qu'après un
 * intervalle, ses dernières offres sont renvoyées entre deux appels (résultat non complet : rien n'expire à tort), et
 * quand le quota est atteint (ou sur un HTTP 429) la source se tait sans erreur jusqu'au mois suivant.
 */
final class Adzuna implements SourceCadencee
{
    use ChercheLesOffres;

    public const IDENTIFIANT = 'adzuna';

    private const RESULTATS_PAR_PAGE = 50;
    private const JOURS_MAX = 30;
    private const MOTS_TELETRAVAIL = 'télétravail remote';
    private const CONTRATS = ['permanent' => 'CDI', 'contract' => 'CDD'];
    private const HTTP_QUOTA = 429;
    private const CLE_DERNIERES = 'adzuna.dernieres.';
    private const DUREE_DERNIERES = 3024000;
    private const CRITERE_TEST = 'développeur';

    public function __construct(
        #[Autowire(service: 'adzuna.client')] private readonly HttpClientInterface $client,
        private readonly CoffreSecrets $coffre,
        #[Autowire('%env(ADZUNA_COUNTRY)%')] private readonly string $pays,
        private readonly BudgetAdzuna $budget,
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function identifiant(): string
    {
        return self::IDENTIFIANT;
    }

    public function nom(): string
    {
        return 'Adzuna';
    }

    public function estConfiguree(): bool
    {
        return null !== $this->coffre->lire(CoffreSecrets::ADZUNA_APP_ID) && null !== $this->coffre->lire(CoffreSecrets::ADZUNA_APP_KEY);
    }

    public function accepte(CritereRecherche $critere): bool
    {
        return true;
    }

    /** Due si le quota du mois le permet et que l'intervalle du budget est écoulé pour ce critère. */
    public function due(CritereRecherche $critere): bool
    {
        return !$this->budget->atteint() && $this->budget->reinterrogeable($critere);
    }

    public function rechercher(CritereRecherche $critere): ResultatSource
    {
        if (!$this->due($critere)) {
            return $this->enCache($critere);
        }
        $this->budget->noterAppel($critere);
        $resultat = $this->appeler($critere);
        if (null === $resultat) {
            return $this->enCache($critere);
        }
        $this->cache->save($this->cache->getItem(self::CLE_DERNIERES.BudgetAdzuna::cle($critere))->set($resultat->offres)->expiresAfter(self::DUREE_DERNIERES));

        return $resultat;
    }

    /**
     * Test de connexion (bouton « Tester ») : un vrai appel, qui compte dans le quota.
     *
     * @throws ErreurSource clés refusées, source injoignable ou quota du mois atteint
     */
    public function verifier(): void
    {
        $message = sprintf('Le quota mensuel d\'Adzuna est atteint (%s) : reprise le mois prochain.', $this->budget->libelle());
        if ($this->budget->atteint()) {
            throw new ErreurSource($message);
        }
        $this->budget->noterAppel(null);
        if (null === $this->appeler(new CritereRecherche(self::CRITERE_TEST, true))) {
            throw new ErreurSource($message);
        }
    }

    /** Texte de la carte de l'assistant : « 3 appels utilisés sur 25 ce mois-ci ». */
    public function libelleQuota(): string
    {
        return $this->budget->libelle();
    }

    /** Le plafond mensuel (réglage ADZUNA_APPELS_PAR_MOIS). */
    public function quotaMensuel(): int
    {
        return $this->budget->quota();
    }

    /** Les offres du dernier appel pour ce critère (cache), toujours en résultat incomplet. */
    public function enCache(CritereRecherche $critere): ResultatSource
    {
        $item = $this->cache->getItem(self::CLE_DERNIERES.BudgetAdzuna::cle($critere));

        return new ResultatSource($item->isHit() && is_array($item->get()) ? $item->get() : [], false);
    }

    /** @return ?ResultatSource null si Adzuna répond 429 (quota du mois épuisé : le compteur est alors saturé) */
    private function appeler(CritereRecherche $critere): ?ResultatSource
    {
        $reponse = $this->client->request('GET', sprintf('/v1/api/jobs/%s/search/1', rawurlencode($this->pays)), [
            'query' => $this->parametres($critere),
            'headers' => ['Accept' => 'application/json'],
        ]);
        if ($this->quotaDepasse($reponse)) {
            $this->budget->saturer();

            return null;
        }
        $donnees = ReponseJson::lire($reponse, $this->nom());

        $recus = is_array($donnees['results'] ?? null) ? $donnees['results'] : [];
        $total = $donnees['count'] ?? null;

        return new ResultatSource($this->mapper($recus, $critere->remote), !is_numeric($total) || (int) $total <= count($recus));
    }

    private function quotaDepasse(ResponseInterface $reponse): bool
    {
        try {
            return self::HTTP_QUOTA === $reponse->getStatusCode();
        } catch (TransportExceptionInterface) {
            return false; // ReponseJson::lire() en fera l'erreur « injoignable »
        }
    }

    /** @return array<string, string|int> */
    private function parametres(CritereRecherche $critere): array
    {
        $parametres = [
            'app_id' => (string) $this->coffre->lire(CoffreSecrets::ADZUNA_APP_ID),
            'app_key' => (string) $this->coffre->lire(CoffreSecrets::ADZUNA_APP_KEY),
            'what' => $critere->intitule,
            'results_per_page' => self::RESULTATS_PAR_PAGE,
            'max_days_old' => self::JOURS_MAX,
            'sort_by' => 'date',
        ];
        if ($critere->remote) {
            $parametres['what_or'] = self::MOTS_TELETRAVAIL;
        } elseif (null !== $critere->ville) {
            $parametres['where'] = $critere->ville;
            $parametres['distance'] = $critere->rayonKm ?? 0;
        }

        return $parametres;
    }

    /**
     * @param array<mixed> $resultats
     *
     * @return list<OffreBrute>
     */
    private function mapper(array $resultats, bool $remote): array
    {
        $offres = [];
        foreach ($resultats as $r) {
            if (!is_array($r) || null === ReponseJson::texte($r['id'] ?? null) || null === ReponseJson::texte($r['title'] ?? null)) {
                continue;
            }
            $offres[] = $this->offre($r, $remote);
        }

        return $offres;
    }

    /** @param array<mixed> $r */
    private function offre(array $r, bool $remote): OffreBrute
    {
        $predit = '1' === (string) ($r['salary_is_predicted'] ?? '0');
        $min = $predit ? null : TexteSalaire::entier($r['salary_min'] ?? null);
        $max = $predit ? null : TexteSalaire::entier($r['salary_max'] ?? null);
        $periode = PeriodeSalaire::deviner($max ?? $min ?? 0, ReponseJson::texte($r['title'] ?? null).' '.ReponseJson::texte($r['description'] ?? null));
        $connue = PeriodeSalaire::Inconnue !== $periode;

        return new OffreBrute(
            source: self::IDENTIFIANT,
            idExterne: (string) ReponseJson::texte($r['id']),
            intitule: (string) ReponseJson::texte($r['title']),
            entreprise: ReponseJson::texte($r['company']['display_name'] ?? null),
            lieu: $remote ? null : ReponseJson::texte($r['location']['display_name'] ?? null),
            remote: $remote,
            contrat: self::CONTRATS[(string) ($r['contract_type'] ?? '')] ?? null,
            publieeLe: ReponseJson::date($r['created'] ?? null),
            salaireTexte: $this->texteSalaire($min, $max, $periode),
            salaireMin: $connue ? TexteSalaire::versAnnuel($min, $periode->code()) : null,
            salaireMax: $connue ? TexteSalaire::versAnnuel($max, $periode->code()) : null,
            url: ReponseJson::url($r['redirect_url'] ?? null),
            description: ReponseJson::texte($r['description'] ?? null),
            // Seul Adzuna France est sûrement en euros ; pour un autre pays, la devise reste inconnue.
            salaireDevise: 'fr' === $this->pays ? ConvertisseurEuros::EURO : null,
        );
    }

    /** Adzuna ne dit pas la période : elle est écrite si on la devine, et « par an » n'est jamais affirmé d'un montant trop bas. */
    private function texteSalaire(?int $min, ?int $max, PeriodeSalaire $periode): ?string
    {
        $montants = TexteSalaire::montants($min, $max);

        return null === $montants ? null : $montants.match ($periode) {
            PeriodeSalaire::Annuelle => ' € brut/an',
            PeriodeSalaire::Mensuelle => ' € brut/mois',
            PeriodeSalaire::Journaliere => ' €/jour',
            PeriodeSalaire::Horaire => ' € brut/heure',
            PeriodeSalaire::Inconnue => ' €',
        };
    }
}
