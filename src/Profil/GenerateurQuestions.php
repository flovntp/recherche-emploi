<?php

declare(strict_types=1);

namespace App\Profil;

use App\Ia\RegistreFournisseurs;

/** Demande à l'IA les questions ciblées sur ce qui est ambigu ou manquant dans le profil. */
class GenerateurQuestions
{
    public const MAXIMUM = 8;

    /** Champs qui n'ont de sens que pour une expérience précise. */
    private const CHAMPS_EXPERIENCE = ['dates', 'perimetre', 'resultats', 'technologies'];

    public function __construct(
        private readonly RegistreFournisseurs $fournisseurs,
        private readonly ProfilExporteur $exporteur,
    ) {
    }

    /**
     * Remplace les questions du profil par de nouvelles questions en attente.
     *
     * @return int nombre de questions posées
     *
     * @throws \App\Ia\ErreurFournisseur
     */
    public function generer(Profil $profil): int
    {
        $prompt = PromptsProfil::questions($this->exporteur->exporter($profil), self::MAXIMUM);
        $donnees = $this->fournisseurs->actif()->demander($prompt, SchemasProfil::questions());
        $experiences = array_values($profil->getExperiences()->toArray());

        $profil->viderQuestions();
        $position = 0;
        foreach (array_slice($donnees['questions'], 0, self::MAXIMUM) as $question) {
            $experience = $this->experienceVisee($experiences, $question['experience'] ?? null);
            if (null === $experience && in_array($question['champ'], self::CHAMPS_EXPERIENCE, true)) {
                continue;
            }
            $profil->addQuestion(new QuestionProfil(trim($question['texte']), $question['champ'], $experience, $position++));
        }

        return $position;
    }

    /** @param list<Experience> $experiences */
    private function experienceVisee(array $experiences, mixed $numero): ?Experience
    {
        return is_int($numero) ? ($experiences[$numero] ?? null) : null;
    }
}
