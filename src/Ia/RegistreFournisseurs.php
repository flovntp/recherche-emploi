<?php

declare(strict_types=1);

namespace App\Ia;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Tous les fournisseurs taggés, et le fournisseur actif choisi dans les réglages. */
class RegistreFournisseurs
{
    /** @var array<string, FournisseurIa> */
    private array $parIdentifiant = [];

    /** @param iterable<FournisseurIa> $fournisseurs */
    public function __construct(
        #[AutowireIterator(FournisseurIa::TAG)] iterable $fournisseurs,
        private readonly ReglagesIa $reglages,
    ) {
        foreach ($fournisseurs as $fournisseur) {
            $this->parIdentifiant[$fournisseur->identifiant()] = $fournisseur;
        }
    }

    /** @return array<string, FournisseurIa> */
    public function tous(): array
    {
        return $this->parIdentifiant;
    }

    public function trouver(string $identifiant): ?FournisseurIa
    {
        return $this->parIdentifiant[$identifiant] ?? null;
    }

    /** @throws ErreurFournisseur aucun fournisseur choisi */
    public function actif(): FournisseurIa
    {
        $identifiant = $this->reglages->identifiantActif();
        $fournisseur = null === $identifiant ? null : $this->trouver($identifiant);
        if (null === $fournisseur) {
            throw new ErreurFournisseur('Aucun fournisseur d\'IA n\'est choisi : ouvrez les Réglages pour en sélectionner un.');
        }

        return $fournisseur;
    }
}
