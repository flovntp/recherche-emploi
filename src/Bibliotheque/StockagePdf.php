<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Profil\DepotCv;
use App\Offre\Offre;
use Symfony\Component\Filesystem\Filesystem;

/** Écrit et relit les PDF des CV sous DATA_DIR/cv/<métier>/… ; les chemins viennent toujours de la base, jamais de la requête. */
class StockagePdf
{
    public function __construct(private readonly DepotCv $depot)
    {
    }

    public function cheminBase(Metier $metier, string $nomFichier): string
    {
        return sprintf('cv/%s/base/%s', $metier->getSlug(), $nomFichier);
    }

    public function cheminVariante(Metier $metier, Offre $offre, string $nomFichier): string
    {
        return sprintf('cv/%s/offres/%d/%s', $metier->getSlug(), (int) $offre->getId(), $nomFichier);
    }

    public function ecrire(string $cheminRelatif, string $contenuPdf): void
    {
        (new Filesystem())->dumpFile($this->depot->cheminAbsolu($cheminRelatif), $contenuPdf);
    }

    /** Supprime l'ancien fichier quand le nom a changé (profil renommé). */
    public function supprimerSiDifferent(?string $ancien, string $nouveau): void
    {
        if (null !== $ancien && '' !== $ancien && $ancien !== $nouveau) {
            (new Filesystem())->remove($this->depot->cheminAbsolu($ancien));
        }
    }

    public function lire(string $cheminRelatif): ?string
    {
        $chemin = $this->fichierExistant($cheminRelatif);

        return null === $chemin ? null : (string) file_get_contents($chemin);
    }

    /** Date de dernière écriture du fichier, dans le fuseau de l'appli ; null s'il manque. */
    public function dateEcriture(string $cheminRelatif): ?\DateTimeImmutable
    {
        $chemin = $this->fichierExistant($cheminRelatif);

        return null === $chemin ? null : (new \DateTimeImmutable('@'.filemtime($chemin)))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    private function fichierExistant(string $cheminRelatif): ?string
    {
        $chemin = $this->depot->cheminAbsolu($cheminRelatif);

        return is_file($chemin) ? $chemin : null;
    }
}
