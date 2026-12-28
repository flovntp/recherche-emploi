<?php

declare(strict_types=1);

namespace App\Offre\Concordance;

use App\Profil\Normalisation;
use App\Profil\StockProfil;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ajoute au profil une compétence demandée par une offre, puis la passe à « ajoutée » dans toutes les analyses déjà
 * calculées (comparaison du libellé sans casse), sans nouvel appel à l'IA : le score ne change qu'au recalcul.
 */
class AjouteurCompetence
{
    public function __construct(
        private readonly StockProfil $profil,
        private readonly AnalyseConcordanceRepository $analyses,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @return ?string le libellé ajouté (nettoyé et coupé), ou null si le libellé était vide */
    public function ajouter(string $competence): ?string
    {
        $libelle = Normalisation::chaine($competence);
        if (null === $libelle) {
            return null;
        }
        $libelle = mb_substr($libelle, 0, LecteurAnalyses::LIBELLE_MAX);
        $profil = $this->profil->charger();
        $profil->setCompetences(Normalisation::fusionner($profil->getCompetences(), [$libelle]));
        $cle = AnalyseConcordance::normaliser($libelle);
        foreach ($this->analyses->toutes() as $analyse) {
            $analyse->marquerAjoutee($cle);
        }
        $this->profil->enregistrer();
        $this->em->flush();

        return $libelle;
    }
}
