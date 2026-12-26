<?php

declare(strict_types=1);

namespace App\Mcp\Outil;

use App\Candidature\Candidature;
use App\Candidature\CandidatureRepository;
use App\Candidature\SelectionSuivi;
use App\Candidature\StatistiquesSuivi;
use App\Candidature\StatutCandidature;
use App\Mcp\ErreurMcp;
use App\Mcp\OutilMcp;
use App\Mcp\Preparation\ChampsValides;
use App\Mcp\ReponseOutil;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Symfony\Component\Clock\ClockInterface;

/** Lecture du suivi des candidatures : liste filtrée, détail avec historique, relances dues, chiffres du tableau de bord. */
class OutilsSuiviLecture implements OutilMcp
{
    public const LIMITE_DEFAUT = 30;
    public const LIMITE_MAX = 100;

    public function __construct(
        private readonly ReponseOutil $reponse,
        private readonly CandidatureRepository $candidatures,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * @param StatutCandidature|null $statut un statut exact
     * @param string|null            $filtre « actives », « entretiens » ou « relances » (regroupements du tableau de bord)
     * @param string|null            $texte  mot cherché dans l'entreprise, le poste, le contact, la localisation ou les notes
     * @param int|null               $limite nombre maximal de candidatures rendues, de 1 à 100 (30 par défaut)
     */
    #[McpTool(name: 'lister_candidatures', description: 'Liste les candidatures du suivi (la plus récemment modifiée d\'abord), avec filtre par statut, regroupement ou texte. Résultats bornés à 100. Le numéro « id » sert à lire_candidature et aux propositions de mise à jour.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function listerCandidatures(
        ?StatutCandidature $statut = null,
        #[Schema(enum: SelectionSuivi::FILTRES)]
        ?string $filtre = null,
        ?string $texte = null,
        ?int $limite = null,
    ): string {
        return $this->reponse->executer(function () use ($statut, $filtre, $texte, $limite): array {
            $limite = ChampsValides::entier($limite, 'limite', 1, self::LIMITE_MAX) ?? self::LIMITE_DEFAUT;
            if (null !== $filtre && null === SelectionSuivi::filtreValide($filtre)) {
                throw new ErreurMcp('« filtre » vaut « '.implode(' », « ', SelectionSuivi::FILTRES).' ».');
            }
            $maintenant = $this->horloge->now();
            $choisies = SelectionSuivi::appliquer($this->candidatures->toutes(), $statut, $filtre, $maintenant);
            $choisies = $this->contenant($choisies, ChampsValides::texte($texte, 'texte', 200));

            return [
                'total' => count($choisies),
                'rendues' => min($limite, count($choisies)),
                'candidatures' => array_map(static fn (Candidature $c): array => VuesCandidature::resume($c, $maintenant), array_slice($choisies, 0, $limite)),
            ];
        });
    }

    /** @param int $id numéro de la candidature (voir lister_candidatures) */
    #[McpTool(name: 'lire_candidature', description: 'Lit une candidature en détail : tous ses champs et l\'historique de ses échanges (le plus récent d\'abord).', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function lireCandidature(int $id): string
    {
        return $this->reponse->executer(function () use ($id): array {
            $candidature = $this->candidatures->find($id) ?? throw new ErreurMcp(sprintf('Candidature n°%d introuvable. Utilisez lister_candidatures pour retrouver son numéro.', $id));

            return VuesCandidature::detail($candidature, $this->horloge->now());
        });
    }

    #[McpTool(name: 'relances_dues', description: 'Candidatures à relancer d\'ici dimanche, en retard comprises (les plus en retard d\'abord), avec le nombre de jours de retard.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function relancesDues(): string
    {
        return $this->reponse->executer(function (): array {
            $maintenant = $this->horloge->now();
            $dues = SelectionSuivi::appliquer($this->candidatures->toutes(), null, SelectionSuivi::RELANCES, $maintenant);
            usort($dues, static fn (Candidature $a, Candidature $b): int => $a->getRelancePrevue() <=> $b->getRelancePrevue());
            $aujourdhui = $maintenant->setTime(0, 0);

            return [
                'total' => count($dues),
                'relances' => array_map(static fn (Candidature $c): array => VuesCandidature::resume($c, $maintenant) + [
                    'jours_de_retard' => max(0, (int) $c->getRelancePrevue()?->diff($aujourdhui)->format('%r%a')),
                ], $dues),
            ];
        });
    }

    #[McpTool(name: 'tableau_de_bord', description: 'Les chiffres du suivi : total, actives, entretiens, offres reçues, refus, relances dues, envois par semaine sur 8 semaines, taux de réponse et taux d\'entretien (en % des candidatures envoyées ; null s\'il n\'y en a aucune).', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function tableauDeBord(): string
    {
        return $this->reponse->executer(function (): array {
            $chiffres = StatistiquesSuivi::calculer($this->candidatures->toutes(), $this->horloge->now());

            return [
                'total' => $chiffres->total,
                'actives' => $chiffres->actives,
                'entretiens' => $chiffres->entretiens,
                'offres_recues' => $chiffres->offresRecues,
                'refus' => $chiffres->refus,
                'relances_dues' => $chiffres->relancesDues,
                'envoyees' => $chiffres->envoyees,
                'taux_reponse_pct' => $chiffres->tauxReponse(),
                'taux_entretien_pct' => $chiffres->tauxEntretien(),
                'par_statut' => $chiffres->parStatut,
                'envoyees_par_semaine' => $chiffres->envoyeesParSemaine,
                'resume_semaines' => $chiffres->resumeSemaines(),
            ];
        });
    }

    /**
     * @param list<Candidature> $candidatures
     *
     * @return list<Candidature>
     */
    private function contenant(array $candidatures, ?string $texte): array
    {
        if (null === $texte || '' === $texte) {
            return $candidatures;
        }

        return array_values(array_filter($candidatures, static function (Candidature $c) use ($texte): bool {
            foreach ([$c->getEntreprise(), $c->getIntitule(), $c->getContact(), $c->getLocalisation(), $c->getNotes()] as $champ) {
                if (null !== $champ && false !== mb_stripos($champ, $texte)) {
                    return true;
                }
            }

            return false;
        }));
    }
}
