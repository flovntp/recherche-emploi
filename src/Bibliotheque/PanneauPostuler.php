<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Candidature\Candidature;
use App\Candidature\CandidatureRepository;
use App\Ia\ErreurFournisseur;
use App\Ia\RegistreFournisseurs;
use App\Offre\Offre;
use App\Profil\StockProfil;
use Symfony\Component\HttpFoundation\Request;

/** Les variables du gabarit postuler/index.html.twig. */
final class PanneauPostuler
{
    public function __construct(
        private readonly BibliothequeCv $bibliotheque,
        private readonly MetierRepository $metiers,
        private readonly VarianteRepository $variantes,
        private readonly CandidatureRepository $candidatures,
        private readonly RegistreFournisseurs $ia,
        private readonly StockProfil $stockProfil,
    ) {
    }

    /**
     * La saisie est relue dans le corps de la demande (vide en GET) : un envoi refusé ne la perd pas.
     *
     * @param list<MessagePostuler> $messages
     *
     * @return array<string, mixed>
     */
    public function variables(Request $request, Offre $offre, array $messages): array
    {
        $metiers = $this->metiers->tous();
        $candidature = $this->candidatures->trouverPourOffre($offre);
        $metier = $this->metierChoisi($request, $offre, $metiers, $candidature);
        $variante = null === $metier ? null : $this->variantes->trouver($metier, $offre);
        $saisie = $request->request;

        return [
            'offre' => $offre,
            'metiers' => $metiers,
            'metier' => $metier,
            'variante' => $variante,
            'instructions' => (string) ($saisie->get('instructions') ?? $variante?->getInstructions()),
            'instructionsMax' => BibliothequeCv::INSTRUCTIONS_MAX,
            'libelleMetier' => (string) ($saisie->get('libelle') ?? NomMetier::depuisIntitule($offre->getIntitule())),
            'lettre' => $saisie->has('lettre') ? (string) $saisie->get('lettre') : null,
            'consignes' => ConsignesRedaction::liste(),
            'messages' => $messages,
            'candidature' => $candidature,
            'figee' => null !== $variante && $this->variantes->estFigee($variante),
            'manque' => $this->manque(),
        ];
    }

    /**
     * Le métier demandé, sinon celui de la variante jointe à la candidature, de la dernière variante de l'offre, ou de l'intitulé.
     *
     * @param list<Metier> $metiers
     */
    private function metierChoisi(Request $request, Offre $offre, array $metiers, ?Candidature $candidature): ?Metier
    {
        $demande = $request->request->getInt('metier') ?: $request->query->getInt('metier');
        foreach ($metiers as $metier) {
            if ($metier->getId() === $demande) {
                return $metier;
            }
        }

        return $candidature?->getVariante()?->getMetier()
            ?? $this->variantes->derniere($offre)?->getMetier()
            ?? $this->bibliotheque->metierCorrespondant($offre, $metiers);
    }

    /** Ce qui empêche de générer : « ia » (aucune choisie), « profil » (vide) ou null. */
    private function manque(): ?string
    {
        try {
            $this->ia->actif();
        } catch (ErreurFournisseur) {
            return 'ia';
        }

        return $this->stockProfil->lire()->sansMatierePourUnCv() ? 'profil' : null;
    }
}
