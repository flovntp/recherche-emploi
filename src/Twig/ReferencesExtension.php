<?php

declare(strict_types=1);

namespace App\Twig;

use App\Candidature\Candidature;
use App\Offre\Offre;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * texte|references : découpe un texte en morceaux, pour faire un lien de « offre n°12 », « candidature n°12 » et « suivi n°12 ».
 * Le texte reste brut : c'est le gabarit qui l'échappe. Un numéro qui n'existe pas (ou plus) reste du texte.
 */
final class ReferencesExtension extends AbstractExtension
{
    /** Neuf chiffres au plus : le numéro tient dans un entier de la base. */
    private const FORME = '/\b((offre|candidature|suivi)s?[\s\x{00A0}\x{202F}]+n[°º][\s\x{00A0}\x{202F}]*([1-9][0-9]{0,8}))(?![0-9])/iu';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('references', $this->morceaux(...))];
    }

    /** @return list<array{texte: string, route: ?string, id: ?int}> */
    public function morceaux(string $texte): array
    {
        $morceaux = [];
        $position = 0;
        preg_match_all(self::FORME, $texte, $trouvees, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
        foreach ($trouvees as [, [$reference, $debut], [$type], [$numero]]) {
            [$classe, $route] = 'offre' === strtolower($type) ? [Offre::class, 'offre'] : [Candidature::class, 'suivi_detail'];
            if (null === $this->em->find($classe, (int) $numero)) {
                continue;
            }
            $morceaux[] = self::texte(substr($texte, $position, $debut - $position));
            $morceaux[] = ['texte' => $reference, 'route' => $route, 'id' => (int) $numero];
            $position = $debut + strlen($reference);
        }

        return [...$morceaux, self::texte(substr($texte, $position))];
    }

    /** @return array{texte: string, route: null, id: null} */
    private static function texte(string $texte): array
    {
        return ['texte' => $texte, 'route' => null, 'id' => null];
    }
}
