<?php

declare(strict_types=1);

namespace App\Profil;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Stocke le CV déposé sous DATA_DIR (jamais ailleurs). Un seul CV courant, remplacé à chaque dépôt. */
class DepotCv
{
    public const FICHIER_RELATIF = 'cv/cv.pdf';
    public const TAILLE_MAX = 10 * 1024 * 1024;

    public function __construct(private readonly string $dossierDonnees)
    {
    }

    /** @throws ErreurProfil */
    public function deposer(UploadedFile $fichier): string
    {
        if (!$fichier->isValid()) {
            throw new ErreurProfil('Le dépôt du fichier a échoué : '.$fichier->getErrorMessage());
        }

        return $this->enregistrer((string) file_get_contents($fichier->getPathname()));
    }

    /**
     * @return string chemin relatif à DATA_DIR
     *
     * @throws ErreurProfil
     */
    public function enregistrer(string $contenuPdf): string
    {
        if (!str_starts_with($contenuPdf, '%PDF-')) {
            throw new ErreurProfil('Ce fichier n\'est pas un PDF.');
        }
        if (strlen($contenuPdf) > self::TAILLE_MAX) {
            throw new ErreurProfil('Ce PDF dépasse 10 Mo.');
        }
        (new Filesystem())->dumpFile($this->cheminAbsolu(self::FICHIER_RELATIF), $contenuPdf);

        return self::FICHIER_RELATIF;
    }

    public function cheminAbsolu(string $cheminRelatif): string
    {
        return rtrim($this->dossierDonnees, '/').'/'.$cheminRelatif;
    }
}
