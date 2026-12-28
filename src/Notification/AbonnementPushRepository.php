<?php

declare(strict_types=1);

namespace App\Notification;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AbonnementPush> */
class AbonnementPushRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registre)
    {
        parent::__construct($registre, AbonnementPush::class);
    }

    public function trouverParEndpoint(string $endpoint): ?AbonnementPush
    {
        return $this->findOneBy(['endpoint' => $endpoint]);
    }

    /** @return list<AbonnementPush> */
    public function tous(): array
    {
        return array_values($this->findBy([], ['id' => 'ASC']));
    }
}
