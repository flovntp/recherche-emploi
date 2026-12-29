<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Une seule génération à la fois par offre : un verrou non bloquant sur un fichier de DATA_DIR. */
final class VerrouGeneration
{
    public function __construct(#[Autowire('%env(resolve:DATA_DIR)%')] private readonly string $dossierDonnees)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $action
     *
     * @return T
     *
     * @throws GenerationEnCours
     */
    public function pendant(int $offreId, callable $action): mixed
    {
        $dossier = $this->dossierDonnees.'/verrous';
        if (!is_dir($dossier) && !mkdir($dossier, 0o700, true) && !is_dir($dossier)) {
            throw new \RuntimeException('Impossible de créer le dossier des verrous.');
        }
        // Le fichier n'est jamais supprimé : deux demandes doivent verrouiller le même.
        $fichier = fopen($dossier.'/postuler-'.$offreId.'.lock', 'c') ?: throw new \RuntimeException('Impossible d\'ouvrir le fichier de verrou.');
        try {
            if (!flock($fichier, \LOCK_EX | \LOCK_NB)) {
                throw new GenerationEnCours();
            }

            return $action();
        } finally {
            // Fermer le fichier libère le verrou.
            fclose($fichier);
        }
    }
}
