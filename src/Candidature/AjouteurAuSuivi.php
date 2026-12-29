<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Bibliotheque\VarianteCv;
use App\Offre\Offre;
use App\Offre\RegistreSources;

/**
 * Ajout au suivi depuis une offre (cœur des favoris, ou Postuler) : une candidature « À envoyer » par offre, jamais deux.
 * Le cœur la crée sans CV ; Postuler y joint ensuite le CV et la lettre, tant qu'elle n'est pas envoyée.
 */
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
    public function ajouter(Offre $offre, ?VarianteCv $variante = null): array
    {
        $existante = $this->candidatures->trouverPourOffre($offre);
        if (null !== $existante) {
            if (null !== $variante && null === $existante->getVariante() && StatutCandidature::AEnvoyer === $existante->getStatut()) {
                $this->miseAJour->joindreVariante($existante, $variante);
            }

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
            // « ajout » n'est pas une provenance à afficher : l'utilisateur a collé l'annonce.
            $donnees->source = Offre::SOURCE_AJOUT === $lien->getSource() ? null : $this->sources->noms()[$lien->getSource()] ?? $lien->getSource();
        }

        return [$this->miseAJour->creer($donnees, $offre, $variante), true];
    }

    /** Ce que l'ajout a réellement fait du CV et de la lettre, à lire après ajouter(). */
    public function message(Candidature $candidature, VarianteCv $variante, bool $creee): string
    {
        return match (true) {
            $creee => 'Candidature ajoutée au suivi (À envoyer).',
            $variante === $candidature->getVariante() => 'Cette offre est déjà dans votre suivi, avec ce CV et cette lettre.',
            $candidature->getStatut()->estEnvoyee() => 'Cette candidature est déjà envoyée : ce CV et cette lettre n\'y ont pas été joints.',
            default => 'Cette offre est déjà dans votre suivi avec un autre CV et une autre lettre : ils ont été gardés.',
        };
    }

    private static function lienWeb(?string $url): ?string
    {
        return null !== $url && 1 === preg_match('~^https?://~i', $url) ? mb_substr($url, 0, 500) : null;
    }
}
