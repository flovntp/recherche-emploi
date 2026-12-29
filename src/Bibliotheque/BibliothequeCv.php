<?php

declare(strict_types=1);

namespace App\Bibliotheque;

use App\Ia\ErreurFournisseur;
use App\Offre\Empreinte;
use App\Offre\Offre;
use App\Profil\StockProfil;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/** La bibliothèque de CV : métiers, CV de base et variantes par offre, avec leurs PDF. */
class BibliothequeCv
{
    public const LIBELLE_MAX = 200;
    public const INSTRUCTIONS_MAX = 1000;
    private const MESSAGE_FIGEE = 'Cette candidature est déjà envoyée : son CV et sa lettre ne se modifient plus, ils gardent la trace de ce qui a été envoyé.';

    private const MESSAGE_LETTRE_RETOUCHEE = 'Cette lettre a peut-être été retouchée : confirmez pour la remplacer.';

    public function __construct(
        private readonly RedacteurCv $redacteur,
        private readonly GenerateurPdf $pdf,
        private readonly StockagePdf $stockage,
        private readonly MetierRepository $metiers,
        private readonly VarianteRepository $variantes,
        private readonly StockProfil $stockProfil,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * Crée le métier, puis génère son CV de base. Si l'IA échoue, le métier reste créé sans CV : « Réessayer » relance la génération.
     *
     * @throws ErreurBibliotheque libellé vide, trop long ou déjà utilisé
     * @throws ErreurFournisseur
     */
    public function creerMetier(string $libelle): Metier
    {
        $libelle = $this->libelleValide($libelle);
        $slug = $this->slugLibre($libelle);
        $metier = new Metier($libelle, $slug, $this->horloge->now());
        $this->em->persist($metier);
        $this->em->flush();
        $this->genererBase($metier, false);

        return $metier;
    }

    /**
     * Libellé normalisé (espaces réduits) d'un nouveau métier, sans rien créer : sert aussi à vérifier une proposition.
     *
     * @throws ErreurBibliotheque libellé vide, trop long ou déjà utilisé
     */
    public function libelleValide(string $libelle): string
    {
        $libelle = self::reduireEspaces($libelle);
        if ('' === $libelle || mb_strlen($libelle) > self::LIBELLE_MAX) {
            throw new ErreurBibliotheque(sprintf('Saisissez un métier de 1 à %d caractères.', self::LIBELLE_MAX));
        }
        $this->refuserDoublon($libelle);

        return $libelle;
    }

    /**
     * Génère (ou régénère) le CV de base par l'IA. Remplacer un CV existant exige la confirmation (R13).
     *
     * @throws ErreurBibliotheque remplacement non confirmé
     * @throws ErreurFournisseur
     */
    public function genererBase(Metier $metier, bool $confirme): void
    {
        if ($metier->aUnCvDeBase() && !$confirme) {
            throw new ErreurBibliotheque('Régénérer remplace le CV de base actuel : confirmez pour continuer.');
        }
        $this->enregistrerBase($metier, $this->redacteur->base($metier->getLibelle()));
    }

    /** Enregistre le contenu modifié à la main et refait le PDF, sans appeler l'IA. */
    public function modifierBase(Metier $metier, ContenuCv $contenu): void
    {
        $this->enregistrerBase($metier, $contenu);
    }

    /**
     * Adapte le CV de base à l'offre et rédige la lettre. Postuler de nouveau avec le même métier remplace la variante.
     *
     * @throws ErreurBibliotheque instructions trop longues, métier sans CV de base, variante déjà envoyée, lettre retouchée non confirmée, profil vide
     * @throws ErreurFournisseur
     */
    public function postuler(Metier $metier, Offre $offre, string $instructions = '', bool $confirme = false): VarianteCv
    {
        $instructions = self::instructionsValides($instructions);
        $base = self::baseRequise($metier);
        $variante = $this->variantes->trouver($metier, $offre);
        if (null !== $variante) {
            $this->refuserSiFigee($variante);
            self::refuserEcrasement($variante, $confirme);
        }
        $generee = $this->redacteur->variante($metier->getLibelle(), $base, $offre, $instructions);
        $variante ??= new VarianteCv($metier, $offre, $this->horloge->now());
        $variante->remplacer($generee->contenu, self::nettoyerTexte($generee->lettre), $generee->langue, $this->horloge->now());
        $variante->definirInstructions($instructions);
        $this->em->persist($variante);
        $this->ecrireFichiers($variante);

        return $variante;
    }

    /**
     * Refait par l'IA le CV adapté ou la lettre d'une variante existante, sans toucher à l'autre partie.
     *
     * @throws ErreurBibliotheque variante déjà envoyée, instructions trop longues, lettre retouchée non confirmée, métier sans CV de base, profil vide
     * @throws ErreurFournisseur
     */
    public function refaire(VarianteCv $variante, PartieVariante $partie, string $instructions, bool $confirme = false): void
    {
        $this->refuserSiFigee($variante);
        $instructions = self::instructionsValides($instructions);
        match ($partie) {
            PartieVariante::Cv => $this->refaireCv($variante, $instructions),
            PartieVariante::Lettre => $this->refaireLettre($variante, $instructions, $confirme),
        };
        $variante->definirInstructions($instructions);
        $this->ecrireFichiers($variante);
    }

    /**
     * Enregistre la lettre modifiée sur place et refait son PDF.
     *
     * @throws ErreurBibliotheque lettre vide, ou variante déjà envoyée
     */
    public function enregistrerLettre(VarianteCv $variante, string $texte): void
    {
        $this->refuserSiFigee($variante);
        $texte = self::nettoyerTexte($texte);
        if ('' === $texte) {
            throw new ErreurBibliotheque('La lettre ne peut pas être vide.');
        }
        $variante->definirLettre($texte);
        $this->ecrireFichiers($variante);
    }

    /**
     * Le métier dont le libellé figure dans l'intitulé de l'offre (le plus précis d'abord), ou null.
     *
     * @param list<Metier> $metiers
     */
    public function metierCorrespondant(Offre $offre, array $metiers): ?Metier
    {
        $intitule = ' '.Empreinte::normaliser($offre->getIntitule()).' ';
        $trouve = null;
        $longueur = 0;
        foreach ($metiers as $metier) {
            $cle = Empreinte::normaliser($metier->getLibelle());
            if ('' !== $cle && strlen($cle) > $longueur && str_contains($intitule, ' '.$cle.' ')) {
                $trouve = $metier;
                $longueur = strlen($cle);
            }
        }

        return $trouve;
    }

    /** Le métier de même nom, espaces et casse mis à part ; le nom se juge entier, pas sur le dossier tronqué. */
    public function metierDeLibelle(string $libelle): ?Metier
    {
        $cle = NomsFichiers::cle(self::reduireEspaces($libelle));
        foreach ($this->metiers->tous() as $existant) {
            if (NomsFichiers::cle($existant->getLibelle()) === $cle) {
                return $existant;
            }
        }

        return null;
    }

    private function refuserDoublon(string $libelle): void
    {
        if (null !== $this->metierDeLibelle($libelle)) {
            throw new ErreurBibliotheque('Ce métier existe déjà dans la bibliothèque.');
        }
    }

    private function refuserSiFigee(VarianteCv $variante): void
    {
        if ($this->variantes->estFigee($variante)) {
            throw new ErreurBibliotheque(self::MESSAGE_FIGEE);
        }
    }

    private function refaireCv(VarianteCv $variante, string $instructions): void
    {
        $metier = $variante->getMetier();
        [$contenu, $langue] = $this->redacteur->cvAdapte($metier->getLibelle(), self::baseRequise($metier), $variante->getOffre(), $instructions);
        $variante->remplacerContenu($contenu, $langue, $this->horloge->now());
    }

    private function refaireLettre(VarianteCv $variante, string $instructions, bool $confirme): void
    {
        self::refuserEcrasement($variante, $confirme);
        $lettre = $this->redacteur->lettre($variante->getMetier()->getLibelle(), $variante->getContenu(), $variante->getOffre(), $instructions);
        $variante->remplacerLettre(self::nettoyerTexte($lettre), $this->horloge->now());
    }

    private static function refuserEcrasement(VarianteCv $variante, bool $confirme): void
    {
        if ($variante->lettreRetouchee() && !$confirme) {
            throw new ErreurBibliotheque(self::MESSAGE_LETTRE_RETOUCHEE);
        }
    }

    private static function instructionsValides(string $instructions): string
    {
        $instructions = self::nettoyerTexte($instructions);
        if (mb_strlen($instructions) > self::INSTRUCTIONS_MAX) {
            throw new ErreurBibliotheque(sprintf('Les instructions ne doivent pas dépasser %d caractères.', self::INSTRUCTIONS_MAX));
        }

        return $instructions;
    }

    private static function baseRequise(Metier $metier): ContenuCv
    {
        $base = $metier->getContenu();
        if (null === $base || !$metier->aUnCvDeBase()) {
            throw new ErreurBibliotheque('Ce métier n\'a pas encore de CV de base : générez-le d\'abord dans la bibliothèque.');
        }

        return $base;
    }

    /** Dossier du métier ; un suffixe (-2, -3…) départage deux libellés différents au même slug. */
    private function slugLibre(string $libelle): string
    {
        $base = NomsFichiers::slug($libelle);
        $slug = $base;
        for ($n = 2; null !== $this->metiers->trouverParSlug($slug); ++$n) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    private static function reduireEspaces(string $texte): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $texte));
    }

    private static function nettoyerTexte(string $texte): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $texte));
    }

    private function enregistrerBase(Metier $metier, ContenuCv $contenu): void
    {
        $profil = $this->stockProfil->charger();
        $chemin = $this->stockage->cheminBase($metier, NomsFichiers::cv($metier->getLibelle(), $profil->getNomComplet()));
        $this->stockage->ecrire($chemin, $this->pdf->cv($contenu, $profil));
        $this->stockage->supprimerSiDifferent($metier->getCvFichier(), $chemin);
        $metier->definirBase($contenu, $chemin, $this->horloge->now());
        $this->em->flush();
    }

    private function ecrireFichiers(VarianteCv $variante): void
    {
        $profil = $this->stockProfil->charger();
        $metier = $variante->getMetier();
        $offre = $variante->getOffre();
        $cv = $this->stockage->cheminVariante($metier, $offre, NomsFichiers::cv($metier->getLibelle(), $profil->getNomComplet()));
        $lettre = $this->stockage->cheminVariante($metier, $offre, NomsFichiers::lettre($metier->getLibelle(), $profil->getNomComplet()));
        $langue = $variante->getLangue();
        $this->stockage->ecrire($cv, $this->pdf->cv($variante->getContenu(), $profil, $langue));
        $this->stockage->ecrire($lettre, $this->pdf->lettre($variante->getLettre(), $profil, $offre, $this->horloge->now(), $langue));
        $this->stockage->supprimerSiDifferent($variante->getCvFichier(), $cv);
        $this->stockage->supprimerSiDifferent($variante->getLettreFichier(), $lettre);
        $variante->definirFichiers($cv, $lettre);
        $this->em->flush();
    }
}
