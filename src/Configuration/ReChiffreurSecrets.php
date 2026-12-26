<?php

declare(strict_types=1);

namespace App\Configuration;

use Doctrine\DBAL\Connection;

/**
 * Réécrit en bloc les valeurs de la table des secrets : chiffrement des valeurs restées en clair (migration)
 * ou rotation de la clé maîtresse. Tout est calculé avant la première écriture, puis écrit dans une seule
 * transaction : en cas d'échec, rien n'est modifié.
 */
class ReChiffreurSecrets
{
    public function __construct(private readonly Connection $connexion)
    {
    }

    /**
     * Chiffre les valeurs sans préfixe « v1: » ; celles qui le sont déjà ne sont pas touchées.
     *
     * @return int nombre de valeurs chiffrées
     *
     * @throws ErreurSecret valeurs à chiffrer mais clé absente ou invalide
     */
    public function chiffrerLesValeursEnClair(ChiffreurSecrets $chiffreur): int
    {
        return $this->transformer(static fn (string $nom, string $valeur): ?string => ChiffreurSecrets::estChiffree($valeur) ? null : $chiffreur->chiffrer($nom, $valeur));
    }

    /**
     * Déchiffre chaque valeur avec l'ancienne clé et la rechiffre avec la nouvelle.
     *
     * @return int nombre de valeurs rechiffrées
     *
     * @throws ErreurSecret une valeur ne se déchiffre pas avec l'ancienne clé (rien n'est modifié)
     */
    public function rotation(ChiffreurSecrets $ancien, ChiffreurSecrets $nouveau): int
    {
        return $this->transformer(static fn (string $nom, string $valeur): string => $nouveau->chiffrer($nom, $ancien->dechiffrer($nom, $valeur)));
    }

    /** @param callable(string, string): ?string $transformation nouvelle valeur, ou null pour laisser la ligne telle quelle */
    private function transformer(callable $transformation): int
    {
        $nouvelles = [];
        /** @var array<string, string> $lignes */
        $lignes = $this->connexion->fetchAllKeyValue('SELECT nom, valeur FROM secret_enregistre');
        foreach ($lignes as $nom => $valeur) {
            $nouvelle = $transformation((string) $nom, $valeur);
            if (null !== $nouvelle) {
                $nouvelles[(string) $nom] = $nouvelle;
            }
        }
        $this->ecrire($nouvelles);

        return count($nouvelles);
    }

    /** @param array<string, string> $nouvelles */
    private function ecrire(array $nouvelles): void
    {
        if ([] === $nouvelles) {
            return;
        }
        $this->connexion->beginTransaction();
        try {
            foreach ($nouvelles as $nom => $valeur) {
                $this->connexion->executeStatement('UPDATE secret_enregistre SET valeur = :valeur WHERE nom = :nom', ['valeur' => $valeur, 'nom' => $nom]);
            }
            $this->connexion->commit();
        } catch (\Throwable $e) {
            $this->connexion->rollBack();
            throw $e;
        }
    }
}
