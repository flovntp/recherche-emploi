<?php

declare(strict_types=1);

namespace App\Assistant\Etape;

use App\Assistant\ApercuProfil;
use App\Assistant\ErreurAssistant;
use App\Assistant\EtapeAssistant;
use App\Assistant\StatutEtape;
use App\Assistant\SuiviAssistant;
use App\Configuration\CoffreSecrets;
use App\Ia\ErreurFournisseur;
use App\Profil\AssistantQuestions;
use App\Profil\ErreurProfil;
use App\Profil\Profil;
use App\Profil\QuestionProfil;
use App\Profil\StockProfil;
use App\Profil\TraitementCv;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Étape 2 : le profil, par un CV PDF, l'export PDF du profil LinkedIn (même chaîne qu'un CV) ou un CV en ligne public,
 * puis les questions de l'IA une à une et la relecture. Tout le traitement est celui de la fiche Profil (TraitementCv).
 */
class EtapeProfil implements EtapeConfiguration
{
    public const SOUS_ETAPE_CHOIX = 'choix';
    public const SOUS_ETAPE_QUESTIONS = 'questions';
    public const SOUS_ETAPE_RELECTURE = 'relecture';

    private const COMPETENCES_APERCU = 8;

    public function __construct(
        private readonly TraitementCv $traitement,
        private readonly AssistantQuestions $questions,
        private readonly StockProfil $stock,
        private readonly SuiviAssistant $suivi,
        private readonly CoffreSecrets $coffre,
    ) {
    }

    public function etape(): EtapeAssistant
    {
        return EtapeAssistant::Profil;
    }

    public function donnees(): array
    {
        $profil = $this->stock->charger();
        $question = $profil->questionEnAttente();
        $sousEtape = match (true) {
            $profil->estVide() => self::SOUS_ETAPE_CHOIX,
            null !== $question => self::SOUS_ETAPE_QUESTIONS,
            default => self::SOUS_ETAPE_RELECTURE,
        };

        return [
            'sousEtape' => $sousEtape,
            'question' => $question,
            'numero' => $profil->numeroQuestionEnCours(),
            'total' => $profil->nombreQuestions(),
            'restantes' => $profil->nombreQuestionsEnAttente(),
            'apercu' => $this->apercu($profil),
            'detail' => $this->suivi->detail($this->etape()),
        ];
    }

    /**
     * Un PDF de CV ou l'export PDF du profil LinkedIn : même lecture, même extraction.
     *
     * @return int nombre de questions posées
     *
     * @throws ErreurProfil|ErreurFournisseur
     */
    public function importerPdf(UploadedFile $fichier): int
    {
        return $this->importer(fn (): int => $this->traitement->importerPdf($fichier));
    }

    /**
     * @return int nombre de questions posées
     *
     * @throws ErreurProfil|ErreurFournisseur adresse LinkedIn, réseau local, page illisible ou IA en échec
     */
    public function importerUrl(string $url): int
    {
        return $this->importer(fn (): int => $this->traitement->importerUrl($url));
    }

    /** @throws ErreurProfil|ErreurFournisseur */
    public function repondre(QuestionProfil $question, string $reponse): int
    {
        return $this->signalerEchecIa(fn (): int => $this->questions->repondre($this->stock->charger(), $question, $reponse));
    }

    /** @throws ErreurProfil */
    public function passer(QuestionProfil $question): void
    {
        $this->questions->passer($question);
    }

    /** « Ce profil me convient » : l'étape est faite. @throws ErreurAssistant profil encore vide */
    public function valider(): void
    {
        if ($this->stock->charger()->estVide()) {
            throw new ErreurAssistant('Le profil est vide : déposez d\'abord un CV, un export LinkedIn ou un lien.');
        }
        $this->suivi->marquer($this->etape(), StatutEtape::Faite);
    }

    /** Un import réussi remet l'étape « à faire » jusqu'à la relecture (une erreur précédente est levée). */
    private function importer(callable $action): int
    {
        $questions = $this->signalerEchecIa($action);
        $this->suivi->marquer($this->etape(), StatutEtape::AFaire);

        return $questions;
    }

    /** Une IA en échec met l'étape « en erreur » ; une saisie refusée (adresse, PDF) reste un simple message. */
    private function signalerEchecIa(callable $action): int
    {
        set_time_limit(0); // l'IA peut mettre une à deux minutes : seul son propre délai s'applique
        try {
            return $action();
        } catch (ErreurFournisseur $e) {
            $this->suivi->marquer($this->etape(), StatutEtape::Erreur, $this->coffre->masquer($e->getMessage()));
            throw $e;
        }
    }

    private function apercu(Profil $profil): ApercuProfil
    {
        $entreprises = [];
        foreach ($profil->getExperiences() as $experience) {
            $entreprises[] = (string) $experience->getEntreprise();
        }

        return new ApercuProfil(
            $profil->getNomComplet(),
            $profil->getTitre(),
            $profil->getVille(),
            count($entreprises),
            array_values(array_unique(array_filter($entreprises, static fn (string $e): bool => '' !== $e))),
            array_slice($profil->getCompetences(), 0, self::COMPETENCES_APERCU),
        );
    }
}
