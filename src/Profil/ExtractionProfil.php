<?php

declare(strict_types=1);

namespace App\Profil;

use App\Ia\RegistreFournisseurs;

/** Extraction structurée du profil à partir du texte d'un CV, par le fournisseur d'IA actif. */
class ExtractionProfil
{
    public function __construct(
        private readonly RegistreFournisseurs $fournisseurs,
        private readonly ProfilHydrateur $hydrateur,
    ) {
    }

    /** @throws \App\Ia\ErreurFournisseur */
    public function extraire(Profil $profil, string $texteCv): void
    {
        $donnees = $this->fournisseurs->actif()->demander(PromptsProfil::extraction($texteCv), SchemasProfil::profil());
        $profil->viderQuestions();
        $this->hydrateur->appliquer($profil, $donnees);
        $profil->setCvTexte($texteCv);
    }
}
