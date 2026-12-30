<?php

declare(strict_types=1);

namespace App\Offre;

use App\Candidature\CandidatureRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Où revenir après une action de la carte d'offre affichée ailleurs que sur /offres. Le champ « depuis » ne désigne
 * qu'un écran : la candidature et l'adresse sont toujours retrouvées ici, jamais reprises du navigateur.
 */
final class RetourCarte
{
    private const SUIVI = 'suivi';
    private const FAVORIS = 'favoris';
    /** La page d'une seule offre, ouverte par une notification. */
    public const OFFRE = 'offre';

    public function __construct(
        private readonly CandidatureRepository $candidatures,
        private readonly OffreRepository $offres,
        private readonly UrlGeneratorInterface $adresses,
    ) {
    }

    /** L'écran d'origine, « suivi », « favoris » ou « offre » ; null pour toute autre valeur. */
    public static function depuis(Request $request): ?string
    {
        return self::ecran($request->request->all()['depuis'] ?? null);
    }

    /** La liste blanche des écrans, pour une valeur venue du formulaire comme de l'adresse. */
    public static function ecran(mixed $valeur): ?string
    {
        return in_array($valeur, [self::SUIVI, self::FAVORIS, self::OFFRE], true) ? $valeur : null;
    }

    /** L'adresse de retour, ou null si la demande vient de /offres : à l'appelant de faire comme d'habitude. */
    public function adresse(Request $request, ?int $offreId): ?string
    {
        return match (self::depuis($request)) {
            self::SUIVI => $this->suivi($offreId),
            self::FAVORIS => $this->adresses->generate('favoris').(null === $offreId ? '' : '#offre-'.$offreId),
            self::OFFRE => $this->pageOffre($request, $offreId),
            default => null,
        };
    }

    private function pageOffre(Request $request, ?int $offreId): string
    {
        $recherche = $request->request->getInt('recherche');
        $parametres = $recherche > 0 ? ['recherche' => $recherche] : [];

        return null === $offreId
            ? $this->adresses->generate('offres', $parametres)
            : $this->adresses->generate('offre', ['id' => $offreId] + $parametres);
    }

    private function suivi(?int $offreId): string
    {
        $offre = null === $offreId ? null : $this->offres->find($offreId);
        $candidature = null === $offre ? null : $this->candidatures->trouverPourOffre($offre);

        return null === $candidature
            ? $this->adresses->generate('offres')
            : $this->adresses->generate('suivi_detail', ['id' => $candidature->getId()]);
    }
}
