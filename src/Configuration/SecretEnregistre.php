<?php

declare(strict_types=1);

namespace App\Configuration;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Un secret saisi dans l'interface (clé d'API, jeton). Lu et écrit uniquement par TableSecrets, via CoffreSecrets. */
#[ORM\Entity]
#[ORM\Table(name: 'secret_enregistre')]
class SecretEnregistre
{
    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 60)]
    private string $nom;

    #[ORM\Column(type: Types::TEXT)]
    private string $valeur;

    #[ORM\Column(name: 'mis_a_jour_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $misAJourLe;

    public function __construct(string $nom, string $valeur, \DateTimeImmutable $le)
    {
        $this->nom = $nom;
        $this->valeur = $valeur;
        $this->misAJourLe = $le;
    }

    public function getValeur(): string
    {
        return $this->valeur;
    }

    public function remplacer(string $valeur, \DateTimeImmutable $le): void
    {
        $this->valeur = $valeur;
        $this->misAJourLe = $le;
    }
}
