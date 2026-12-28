<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Assistant\CarteSource;
use App\Assistant\ErreurAssistant;
use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Configuration\CoffreSecrets;
use App\Configuration\EtatSecret;
use App\FranceTravail\TestFranceTravail;
use App\Ia\ResultatTest;
use App\Offre\ErreurSource;
use App\Offre\SourceOffres;
use App\Offre\RegistreSources;
use App\Offre\Source\Adzuna;
use App\Offre\Source\FranceTravailOffres;
use App\Recherche\CritereRecherche;

/**
 * Étape 3 : clés Adzuna et France Travail (facultatif). Les clés vont dans le coffre de secrets ; « Tester » fait un appel
 * minimal avec la source existante (src/Offre/Source/). Remotive est déjà active, sans clé.
 */
class EtapeSources implements EtapeConfiguration
{
    private const TEST_INTITULE = 'développeur';

    private const SOURCES = [
        Adzuna::IDENTIFIANT => [
            'facultative' => false,
            'description' => 'Clé gratuite pour un usage personnel, limitée à %d recherches par mois.',
            'lien' => 'https://developer.adzuna.com/',
            'libelleLien' => 'Obtenir un app_id et un app_key (nouvel onglet)',
            'champs' => [CoffreSecrets::ADZUNA_APP_ID => 'app_id', CoffreSecrets::ADZUNA_APP_KEY => 'app_key'],
        ],
        FranceTravailOffres::IDENTIFIANT => [
            'facultative' => true,
            'description' => 'Pour voir les salons, forums et job datings de votre zone. L\'inscription est ouverte à tous. Les offres d\'emploi de France Travail, elles, sont en accès restreint : Adzuna s\'en charge.',
            'lien' => 'https://francetravail.io/inscription',
            'libelleLien' => 'S\'inscrire sur francetravail.io (nouvel onglet)',
            'demarche' => [
                'Inscrivez-vous sur francetravail.io, puis créez une application.',
                'Abonnez cette application à l\'API « Mes évènements emploi ».',
                'Copiez ici son identifiant client et sa clé secrète.',
            ],
            'champs' => [CoffreSecrets::FRANCE_TRAVAIL_CLIENT_ID => 'Identifiant client', CoffreSecrets::FRANCE_TRAVAIL_CLIENT_SECRET => 'Clé secrète'],
        ],
    ];

    public function __construct(
        private readonly RegistreSources $sources,
        private readonly CoffreSecrets $coffre,
        private readonly SuiviAssistant $suivi,
        private readonly TestFranceTravail $testFranceTravail,
    ) {
    }

    public function etape(): EtapeAssistant
    {
        return EtapeAssistant::Sources;
    }

    public function donnees(): array
    {
        $erreurs = $this->suivi->erreurs($this->etape());
        $cartes = [];
        foreach (self::SOURCES as $identifiant => $definition) {
            $adzuna = $this->adzuna($identifiant);
            $cartes[] = new CarteSource(
                $identifiant,
                ($this->sources->toutes()[$identifiant] ?? null)?->nom() ?? $identifiant,
                $definition['facultative'],
                null === $adzuna ? $definition['description'] : sprintf($definition['description'], $adzuna->quotaMensuel()),
                $definition['lien'],
                $definition['libelleLien'],
                $definition['champs'],
                $this->etat($identifiant, $erreurs),
                $erreurs[$identifiant] ?? null,
                $adzuna?->libelleQuota(),
                $definition['demarche'] ?? [],
            );
        }

        return ['cartes' => $cartes];
    }

    /** La source Adzuna (à quota mensuel) quand l'identifiant est le sien. */
    private function adzuna(string $identifiant): ?Adzuna
    {
        $source = Adzuna::IDENTIFIANT === $identifiant ? ($this->sources->toutes()[$identifiant] ?? null) : null;

        return $source instanceof Adzuna ? $source : null;
    }

    /**
     * Garde les clés saisies puis teste la source. Les champs vides ne remplacent rien.
     *
     * @param array<string, string> $saisies valeur saisie par nom de secret
     *
     * @throws ErreurAssistant source inconnue ou clés incomplètes
     */
    public function enregistrerEtTester(string $identifiant, array $saisies): ResultatTest
    {
        $definition = self::SOURCES[$identifiant] ?? throw new ErreurAssistant('Source d\'offres inconnue.');
        $source = $this->sources->toutes()[$identifiant] ?? throw new ErreurAssistant('Source d\'offres indisponible.');
        foreach (array_keys($definition['champs']) as $nom) {
            if ('' !== trim($saisies[$nom] ?? '')) {
                $this->coffre->enregistrer($nom, $saisies[$nom]);
            }
        }
        if (!$source->estConfiguree()) {
            throw new ErreurAssistant(sprintf('Renseignez les deux champs de %s.', $source->nom()));
        }

        $resultat = FranceTravailOffres::IDENTIFIANT === $identifiant ? $this->testFranceTravail->tester() : $this->tester($source);
        $this->memoriser($identifiant, $resultat);

        return $resultat;
    }

    private function tester(SourceOffres $source): ResultatTest
    {
        try {
            // Adzuna : appel réel qui compte dans le quota mensuel (rechercher() pourrait répondre depuis son cache).
            if ($source instanceof Adzuna) {
                $source->verifier();
            } else {
                $source->rechercher(new CritereRecherche(self::TEST_INTITULE, true));
            }

            return new ResultatTest(true, sprintf('%s répond correctement.', $source->nom()));
        } catch (ErreurSource $e) {
            return new ResultatTest(false, $this->coffre->masquer($e->getMessage()));
        }
    }

    /** @param array<string, string> $erreurs */
    private function etat(string $identifiant, array $erreurs): EtatSecret
    {
        if (isset($erreurs[$identifiant])) {
            return EtatSecret::EnErreur;
        }

        return ($this->sources->toutes()[$identifiant] ?? null)?->estConfiguree() ? EtatSecret::Configuree : EtatSecret::Absente;
    }

    /** L'étape est faite si au moins une source configurée n'est pas en erreur ; sinon elle est en erreur. */
    private function memoriser(string $identifiant, ResultatTest $resultat): void
    {
        $erreurs = $this->suivi->erreurs($this->etape());
        unset($erreurs[$identifiant]);
        if (!$resultat->reussi) {
            $erreurs[$identifiant] = $resultat->message;
        }
        $fonctionne = false;
        foreach (array_keys(self::SOURCES) as $id) {
            $fonctionne = $fonctionne || (!isset($erreurs[$id]) && ($this->sources->toutes()[$id] ?? null)?->estConfiguree());
        }
        $this->suivi->marquer(
            $this->etape(),
            $fonctionne ? StatutEtape::Faite : StatutEtape::Erreur,
            $fonctionne ? null : $resultat->message,
            $erreurs,
        );
    }
}
