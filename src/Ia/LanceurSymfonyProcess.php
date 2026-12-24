<?php

declare(strict_types=1);

namespace App\Ia;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class LanceurSymfonyProcess implements LanceurProcessus
{
    /** Dossiers habituels des CLI, au cas où le PATH du serveur web est réduit. */
    private const DOSSIERS_USUELS = ['/opt/homebrew/bin', '/usr/local/bin', '/usr/bin', '/bin'];

    public function resoudre(string $binaire): ?string
    {
        $binaire = trim($binaire);
        if ('' === $binaire) {
            return null;
        }
        if (str_contains($binaire, '/')) {
            return is_file($binaire) && is_executable($binaire) ? $binaire : null;
        }

        return (new ExecutableFinder())->find($binaire, null, self::DOSSIERS_USUELS);
    }

    public function lancer(string $nom, array $commande, string $entree, int $delai, array $env = []): SortieCommande
    {
        $chemin = $this->resoudre($commande[0] ?? '');
        if (null === $chemin) {
            throw ErreurFournisseur::binaireIntrouvable($commande[0] ?? '');
        }
        $commande[0] = $chemin;

        $process = new Process($commande, null, $env, $entree, $delai);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw ErreurFournisseur::delaiDepasse($nom, $delai);
        } catch (ProcessStartFailedException) {
            throw ErreurFournisseur::binaireIntrouvable($chemin);
        }

        return new SortieCommande((int) $process->getExitCode(), $process->getOutput(), $process->getErrorOutput());
    }
}
