<?php

declare(strict_types=1);

namespace App\Profil;

use App\Ia\RegistreFournisseurs;

/** Traite les réponses de l'utilisateur, une question à la fois : l'IA renvoie le correctif appliqué au profil. */
class AssistantQuestions
{
    public function __construct(
        private readonly RegistreFournisseurs $fournisseurs,
        private readonly ProfilExporteur $exporteur,
        private readonly AppliqueurCorrections $appliqueur,
        private readonly StockProfil $stock,
    ) {
    }

    /**
     * @return int nombre de champs du profil modifiés par la réponse
     *
     * @throws ErreurProfil              réponse vide ou question déjà traitée
     * @throws \App\Ia\ErreurFournisseur la question reste alors en attente
     */
    public function repondre(Profil $profil, QuestionProfil $question, string $reponse): int
    {
        $reponse = trim($reponse);
        if ('' === $reponse) {
            throw new ErreurProfil('Écrivez une réponse, ou passez la question.');
        }
        $this->verifierEnAttente($question);

        $experience = $question->getExperience();
        $prompt = PromptsProfil::correctif(
            $question->getTexte(),
            $question->getChamp(),
            $reponse,
            null === $experience ? null : $this->exporteur->experience($experience),
        );
        $donnees = $this->fournisseurs->actif()->demander($prompt, SchemasProfil::corrections());

        $modifies = $this->appliqueur->appliquer($profil, $experience, $donnees['corrections']);
        $question->marquerRepondue($reponse);
        $this->stock->enregistrer();

        return $modifies;
    }

    public function passer(QuestionProfil $question): void
    {
        $this->verifierEnAttente($question);
        $question->marquerPassee();
        $this->stock->enregistrer();
    }

    private function verifierEnAttente(QuestionProfil $question): void
    {
        if (QuestionProfil::EN_ATTENTE !== $question->getStatut()) {
            throw new ErreurProfil('Cette question a déjà été traitée.');
        }
    }
}
