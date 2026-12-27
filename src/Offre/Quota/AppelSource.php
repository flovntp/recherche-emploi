<?php

declare(strict_types=1);

namespace App\Offre\Quota;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne du journal des appels à une source à quota : soit le compteur d'un mois calendaire (clé « mois:2026-12 »),
 * soit la date du dernier appel pour un critère (clé « critere:<empreinte> »). En base, car le cache est vidé à chaque déploiement.
 */
#[ORM\Entity]
#[ORM\Table(name: 'appel_source')]
class AppelSource
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 50)]
        private readonly string $source,
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 80)]
        private readonly string $cle,
        #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
        private int $appels = 0,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?\DateTimeImmutable $dernierLe = null,
    ) {
    }

    public function getAppels(): int
    {
        return $this->appels;
    }

    public function setAppels(int $appels): void
    {
        $this->appels = $appels;
    }

    public function getDernierLe(): ?\DateTimeImmutable
    {
        return $this->dernierLe;
    }

    public function setDernierLe(\DateTimeImmutable $le): void
    {
        $this->dernierLe = $le;
    }
}
