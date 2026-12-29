<?php

declare(strict_types=1);

namespace App\Candidature;

use App\Offre\Offre;
use Symfony\Component\Validator\Constraints as Assert;

/** Champs saisis d'une candidature (formulaire, mise à jour par l'IA) : seuls entreprise et intitulé sont obligatoires. */
final class DonneesCandidature
{
    /** Contraintes des seuls champs saisissables quand une offre est liée ; le groupe par défaut les garde toutes. */
    public const GROUPE_OFFRE_LIEE = 'offre_liee';
    public const ANNONCE_MAX = Offre::TEXTE_AJOUT_MAX;
    public const CONTRAT_MAX = 100;
    public const SALAIRE_MAX = 100;
    private const GROUPES_SAISIS = ['Default', self::GROUPE_OFFRE_LIEE];

    #[Assert\NotBlank(message: 'Indiquez l\'entreprise.')]
    #[Assert\Length(max: 200)]
    public ?string $entreprise = null;

    #[Assert\NotBlank(message: 'Indiquez l\'intitulé du poste.')]
    #[Assert\Length(max: 300)]
    public ?string $intitule = null;

    #[Assert\Url(protocols: ['http', 'https'], requireTld: true, message: 'Saisissez une adresse http(s) complète.')]
    #[Assert\Length(max: 500)]
    public ?string $lien = null;

    #[Assert\Length(max: 100)]
    public ?string $source = null;

    public ?\DateTimeImmutable $dateEnvoi = null;

    public StatutCandidature $statut = StatutCandidature::AEnvoyer;

    public ?\DateTimeImmutable $relancePrevue = null;

    public ?\DateTimeImmutable $dateEntretien = null;

    #[Assert\Length(max: 200, groups: self::GROUPES_SAISIS)]
    public ?string $contact = null;

    #[Assert\Length(max: 200)]
    public ?string $localisation = null;

    #[Assert\PositiveOrZero(groups: self::GROUPES_SAISIS)]
    public ?int $remunerationMensuelle = null;

    #[Assert\Length(max: 300, groups: self::GROUPES_SAISIS)]
    public ?string $cvFichier = null;

    public ?string $notes = null;

    /** Texte d'une annonce collée : une donnée externe, gardée sur l'offre liée et non sur la candidature. */
    #[Assert\Length(max: self::ANNONCE_MAX, groups: self::GROUPES_SAISIS)]
    public ?string $annonce = null;

    /** Type de contrat lu dans l'annonce collée ; sert seulement avec elle. */
    #[Assert\Length(max: self::CONTRAT_MAX, groups: self::GROUPES_SAISIS)]
    public ?string $contrat = null;

    /** Salaire tel qu'écrit dans l'annonce collée ; sert seulement avec elle. */
    #[Assert\Length(max: self::SALAIRE_MAX, groups: self::GROUPES_SAISIS)]
    public ?string $salaire = null;

    public static function depuis(Candidature $c): self
    {
        $d = new self();
        $d->entreprise = $c->getEntreprise();
        $d->intitule = $c->getIntitule();
        $d->lien = $c->getLien();
        $d->source = $c->getSource();
        $d->dateEnvoi = $c->getDateEnvoi();
        $d->statut = $c->getStatut();
        $d->relancePrevue = $c->getRelancePrevue();
        $d->dateEntretien = $c->getDateEntretien();
        $d->contact = $c->getContact();
        $d->localisation = $c->getLocalisation();
        $d->remunerationMensuelle = $c->getRemunerationMensuelle();
        $d->cvFichier = $c->getCvFichier();
        $d->notes = $c->getNotes();
        $offre = $c->getOffre();
        if ($offre?->estAjouteeALaMain()) {
            $d->annonce = $offre->getTexteComplet();
            $d->contrat = $offre->getContrat();
            $d->salaire = $offre->getSalaireTexte();
        }

        return $d;
    }
}
