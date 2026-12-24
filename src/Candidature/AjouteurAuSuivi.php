<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Bibliotheque\VarianteCv;
use App\Offre\Offre;
use App\Offre\RegistreSources;

/** « Ajouter au suivi » depuis Postuler : une candidature « À envoyer » par offre, jamais deux. */
class AjouteurAuSuivi
{
    public const ENTREPRISE_INCONNUE = 'Entreprise non indiquée';

    public function __construct(
        private readonly CandidatureRepository $candidatures,
        private readonly MiseAJourCandidature $miseAJour,
        private readonly RegistreSources $sources,
    ) {
    }

    /** @return array{0: Candidature, 1: bool} la candidature et « créée à l'instant » (faux : elle existait déjà) */
    public function ajouter(Offre $offre, VarianteCv $variante): array
    {
        $existante = $this->candidatures->trouverPourOffre($offre);
        if (null !== $existante) {
            return [$existante, false];
        }
        $donnees = new DonneesCandidature();
        $donnees->entreprise = $offre->getEntreprise() ?? self::ENTREPRISE_INCONNUE;
        $donnees->intitule = $offre->getIntitule();
        $donnees->localisation = $offre->getLieuAffiche();
        $donnees->statut = StatutCandidature::AEnvoyer;
        $lien = $offre->getLiens()->first() ?: null;
        if (null !== $lien) {
            $donnees->lien = self::lienWeb($lien->getUrl());
            $donnees->source = $this->sources->noms()[$lien->getSource()] ?? $lien->getSource();
        }

        return [$this->miseAJour->creer($donnees, $offre, $variante), true];
    }

    private static function lienWeb(?string $url): ?string
    {
        return null !== $url && 1 === preg_match('~^https?://~i', $url) ? mb_substr($url, 0, 500) : null;
    }
}
