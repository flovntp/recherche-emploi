<?php

declare(strict_types=1);

namespace App\Configuration;

use Doctrine\ORM\EntityManagerInterface;

/** Accès brut à la table des secrets. Seul CoffreSecrets l'appelle : jamais directement par le reste de l'application. */
class TableSecrets
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function lire(string $nom): ?string
    {
        return $this->em->find(SecretEnregistre::class, $nom)?->getValeur();
    }

    public function ecrire(string $nom, string $valeur, \DateTimeImmutable $le): void
    {
        $existant = $this->em->find(SecretEnregistre::class, $nom);
        if (null === $existant) {
            $this->em->persist(new SecretEnregistre($nom, $valeur, $le));
        } else {
            $existant->remplacer($valeur, $le);
        }
        $this->em->flush();
    }

    public function supprimer(string $nom): void
    {
        $existant = $this->em->find(SecretEnregistre::class, $nom);
        if (null !== $existant) {
            $this->em->remove($existant);
            $this->em->flush();
        }
    }
}
