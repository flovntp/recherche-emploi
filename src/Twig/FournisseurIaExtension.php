<?php

declare(strict_types=1);

namespace App\Twig;

use App\Ia\ErreurFournisseur;
use App\Ia\RegistreFournisseurs;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** nom_fournisseur_ia() : le nom du fournisseur actif (« Claude »), ou « L'IA » si aucun n'est choisi. */
final class FournisseurIaExtension extends AbstractExtension
{
    public const NOM_PAR_DEFAUT = 'L’IA';

    private ?string $nom = null;

    public function __construct(private readonly RegistreFournisseurs $registre)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('nom_fournisseur_ia', $this->nomFournisseur(...))];
    }

    public function nomFournisseur(): string
    {
        if (null === $this->nom) {
            try {
                $this->nom = $this->registre->actif()->nom();
            } catch (ErreurFournisseur) {
                $this->nom = self::NOM_PAR_DEFAUT;
            }
        }

        return $this->nom;
    }
}
