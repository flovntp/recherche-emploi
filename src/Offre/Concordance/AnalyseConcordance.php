<?php

declare(strict_types=1);

namespace App\Offre\Concordance;

use App\Offre\Offre;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Concordance d'une offre avec le profil : une seule par offre (elle compare l'offre au profil, pas à la recherche).
 * Les trois listes sont gardées en JSON ; l'empreinte du profil dit avec quel profil l'analyse a été faite.
 */
#[ORM\Entity(repositoryClass: AnalyseConcordanceRepository::class)]
#[ORM\Table(name: 'analyse_concordance')]
#[ORM\UniqueConstraint(name: 'uniq_analyse_concordance_offre', columns: ['offre_id'])]
class AnalyseConcordance
{
    public const SEUIL_FORTE = 75;
    public const SEUIL_MOYENNE = 50;

    public const ETAT_COUVERTE = 'couverte';
    public const ETAT_PROCHE = 'proche';
    public const ETAT_ABSENTE = 'absente';
    public const ETAT_AJOUTEE = 'ajoutee';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Offre $offre;

    #[ORM\Column(type: Types::INTEGER)]
    private int $score = 0;

    /** @var list<array{libelle: string, preuve: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $correspondances = [];

    /** @var list<array{libelle: string, raison: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $manques = [];

    /** @var list<array{libelle: string, etat: string, couvertePar: ?string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $competences = [];

    /** Résumé de l'offre pour ce candidat ; null pour les analyses faites avant qu'il existe. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $resume = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $calculeeLe;

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $empreinteProfil = '';

    public function __construct(Offre $offre, \DateTimeImmutable $calculeeLe)
    {
        $this->offre = $offre;
        $this->calculeeLe = $calculeeLe;
    }

    /**
     * Remplace le contenu de l'analyse (premier calcul ou recalcul).
     *
     * @param list<array{libelle: string, preuve: string}>                     $correspondances
     * @param list<array{libelle: string, raison: string}>                     $manques
     * @param list<array{libelle: string, etat: string, couvertePar: ?string}> $competences
     */
    public function remplacer(int $score, array $correspondances, array $manques, array $competences, string $empreinteProfil, \DateTimeImmutable $le, ?string $resume = null): void
    {
        $this->score = max(0, min(100, $score));
        $this->correspondances = $correspondances;
        $this->manques = $manques;
        $this->competences = $competences;
        $this->empreinteProfil = $empreinteProfil;
        $this->calculeeLe = $le;
        $this->resume = $resume;
    }

    public function getOffre(): Offre
    {
        return $this->offre;
    }

    public function getScore(): int
    {
        return $this->score;
    }

    public function getResume(): ?string
    {
        return $this->resume;
    }

    /** « forte » à partir de 75, « moyenne » de 50 à 74, « faible » en dessous. */
    public function getNiveau(): string
    {
        return match (true) {
            $this->score >= self::SEUIL_FORTE => 'forte',
            $this->score >= self::SEUIL_MOYENNE => 'moyenne',
            default => 'faible',
        };
    }

    /** @return list<array{libelle: string, preuve: string}> */
    public function getCorrespondances(): array
    {
        return $this->correspondances;
    }

    /** @return list<array{libelle: string, raison: string}> */
    public function getManques(): array
    {
        return $this->manques;
    }

    /** @return list<array{libelle: string, etat: string, couvertePar: ?string}> */
    public function getCompetences(): array
    {
        return $this->competences;
    }

    public function getCalculeeLe(): \DateTimeImmutable
    {
        return $this->calculeeLe;
    }

    public function getEmpreinteProfil(): string
    {
        return $this->empreinteProfil;
    }

    /** Passe à « ajoutée » la compétence de ce libellé normalisé, si elle est encore proche ou absente. Vrai si l'analyse a changé. */
    public function marquerAjoutee(string $libelleNormalise): bool
    {
        $change = false;
        foreach ($this->competences as $i => $competence) {
            $manquante = in_array($competence['etat'], [self::ETAT_PROCHE, self::ETAT_ABSENTE], true);
            if ($manquante && self::normaliser($competence['libelle']) === $libelleNormalise) {
                $this->competences[$i]['etat'] = self::ETAT_AJOUTEE;
                $change = true;
            }
        }

        return $change;
    }

    /** Le libellé comparé sans casse ni espaces autour. */
    public static function normaliser(string $libelle): string
    {
        return mb_strtolower(trim($libelle));
    }
}
