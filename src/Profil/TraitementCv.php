<?php

declare(strict_types=1);

namespace App\Profil;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Parcours complet d'un CV : dépôt, lecture du texte, extraction du profil, génération des questions. */
class TraitementCv
{
    public function __construct(
        private readonly DepotCv $depot,
        private readonly LecteurPdf $lecteur,
        private readonly ImportCvEnLigne $importEnLigne,
        private readonly ExtractionProfil $extraction,
        private readonly GenerateurQuestions $questions,
        private readonly StockProfil $stock,
    ) {
    }

    /**
     * @return int nombre de questions posées
     *
     * @throws ErreurProfil
     * @throws \App\Ia\ErreurFournisseur
     */
    public function importerPdf(UploadedFile $fichier): int
    {
        $contenu = (string) file_get_contents($fichier->getPathname());
        $chemin = $this->depot->deposer($fichier);
        $profil = $this->stock->charger();
        $profil->setCvFichier($chemin);

        return $this->traiterTexte($profil, $this->lecteur->texte($contenu));
    }

    /**
     * @return int nombre de questions posées
     *
     * @throws ErreurProfil
     * @throws \App\Ia\ErreurFournisseur
     */
    public function importerUrl(string $url): int
    {
        return $this->traiterTexte($this->stock->charger(), $this->importEnLigne->texte(trim($url)));
    }

    private function traiterTexte(Profil $profil, string $texte): int
    {
        $this->extraction->extraire($profil, $texte);
        $this->stock->enregistrer();
        $nombre = $this->questions->generer($profil);
        $this->stock->enregistrer();

        return $nombre;
    }
}
