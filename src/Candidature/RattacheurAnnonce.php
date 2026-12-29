<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Offre\Empreinte;
use App\Offre\EnregistreurOffres;
use App\Offre\Offre;
use App\Offre\OffreBrute;
use App\Offre\OffreRepository;
use App\Offre\TarifJournalier;
use Symfony\Component\Clock\ClockInterface;

/**
 * Fait d'une annonce collée une offre liée à la candidature, pour que Postuler, la concordance et la discussion
 * marchent comme avec une offre de la veille. Le texte collé est une donnée externe.
 */
class RattacheurAnnonce
{
    public function __construct(
        private readonly EnregistreurOffres $enregistreur,
        private readonly OffreRepository $offres,
        private readonly CandidatureRepository $candidatures,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * À appeler avant toute modification d'une entité et tout persist : l'appelant peut faire un flush() même après un échec.
     *
     * @throws OffreDejaSuivie l'offre de cette annonce est liée à une autre candidature
     */
    public function verifier(DonneesCandidature $donnees, ?Candidature $candidature): void
    {
        if (null !== $candidature?->getOffre() || null === self::texte($donnees->annonce)) {
            return;
        }
        $brute = self::brute($donnees);
        // Même recherche qu'EnregistreurOffres : par le lien d'un ajout précédent, puis par l'empreinte.
        $offre = $this->offres->trouverParLien($brute->source, $brute->idExterne) ?? $this->offres->trouverParEmpreinte($brute->idExterne);
        $autre = null === $offre ? null : $this->candidatures->trouverPourOffre($offre);
        if (null !== $autre && $autre !== $candidature) {
            throw OffreDejaSuivie::par($autre);
        }
    }

    /**
     * Sans offre liée et avec une annonce : crée ou retrouve l'offre et la lie. Une offre ajoutée à la main reprend
     * les valeurs saisies ; une offre de la veille garde les siennes, l'annonce n'en remplit que les champs vides.
     */
    public function rattacher(Candidature $candidature, DonneesCandidature $donnees): void
    {
        $offre = $candidature->getOffre();
        if (null === $offre) {
            if (null === self::texte($donnees->annonce)) {
                return;
            }
            $offre = $this->enregistreur->enregistrerLot([self::brute($donnees)], $this->horloge->now())->offres[0];
            $candidature->lierOffre($offre, $candidature->getVariante());
        }
        if ($offre->estAjouteeALaMain()) {
            $offre->corrigerAjout(self::brute($donnees));
        }
    }

    private static function texte(?string $valeur): ?string
    {
        $texte = trim((string) $valeur);

        return '' === $texte ? null : $texte;
    }

    private static function brute(DonneesCandidature $donnees): OffreBrute
    {
        $remote = Offre::REMOTE === $donnees->localisation;
        $lieu = $remote ? null : $donnees->localisation;
        $entreprise = (string) $donnees->entreprise;
        $intitule = (string) $donnees->intitule;
        $annonce = self::texte($donnees->annonce);

        return new OffreBrute(
            source: Offre::SOURCE_AJOUT,
            idExterne: Empreinte::calculer($entreprise, $intitule, $lieu, $remote),
            intitule: $intitule,
            entreprise: $entreprise,
            lieu: $lieu,
            remote: $remote,
            contrat: self::texte($donnees->contrat),
            salaireTexte: self::texte($donnees->salaire) ?? TarifJournalier::lire((string) $annonce),
            url: $donnees->lien,
            description: $annonce,
            texteComplet: $annonce,
        );
    }
}
