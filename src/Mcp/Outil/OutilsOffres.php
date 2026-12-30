<?php

declare(strict_types=1);

namespace App\Mcp\Outil;

use App\Mcp\ErreurMcp;
use App\Mcp\OutilMcp;
use App\Mcp\Preparation\ChampsValides;
use App\Mcp\ReponseOutil;
use App\Offre\FiltreOffres;
use App\Offre\Offre;
use App\Offre\OffreRepository;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;

/** Lecture des offres trouvées par la veille. */
class OutilsOffres implements OutilMcp
{
    public const LIMITE_DEFAUT = 20;
    public const LIMITE_MAX = 50;
    private const EXTRAIT = 300;

    public function __construct(
        private readonly ReponseOutil $reponse,
        private readonly OffreRepository $offres,
    ) {
    }

    /**
     * @param string|null $texte  mot cherché dans l'intitulé ou l'entreprise
     * @param string|null $contrat type de contrat exact (par exemple CDI)
     * @param string|null $lieu   « remote » (télétravail) ou « zone » (sur place)
     * @param string|null $source nom de la source (par exemple adzuna, remotive)
     * @param int|null    $limite nombre maximal d'offres rendues, de 1 à 50 (20 par défaut)
     */
    #[McpTool(name: 'chercher_offres', description: 'Cherche parmi les offres déjà trouvées par la veille (les dernières ajoutées d\'abord ; offres écartées et expirées exclues). Résultats bornés à 50. Le numéro « id » d\'une offre sert à proposer_candidature.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function chercherOffres(
        ?string $texte = null,
        ?string $contrat = null,
        #[Schema(enum: ['remote', 'zone'])]
        ?string $lieu = null,
        ?string $source = null,
        ?int $limite = null,
    ): string {
        return $this->reponse->executer(function () use ($texte, $contrat, $lieu, $source, $limite): array {
            $limite = ChampsValides::entier($limite, 'limite', 1, self::LIMITE_MAX) ?? self::LIMITE_DEFAUT;
            $trouvees = $this->offres->rechercher($this->filtre($texte, $contrat, $lieu, $source), null);

            return [
                'total_trouve' => count($trouvees),
                'rendues' => min($limite, count($trouvees)),
                'offres' => array_map($this->vue(...), array_slice($trouvees, 0, $limite)),
            ];
        });
    }

    private function filtre(?string $texte, ?string $contrat, ?string $lieu, ?string $source): FiltreOffres
    {
        if (null !== $lieu && !in_array($lieu, [FiltreOffres::LIEU_REMOTE, FiltreOffres::LIEU_ZONE], true)) {
            throw new ErreurMcp('« lieu » vaut « remote » ou « zone ».');
        }
        $filtre = new FiltreOffres();
        $filtre->texte = ChampsValides::texte($texte, 'texte', 200);
        $filtre->contrat = ChampsValides::texte($contrat, 'contrat', 100);
        $filtre->lieu = $lieu;
        $filtre->source = ChampsValides::texte($source, 'source', 50);

        return $filtre;
    }

    /** @return array<string, mixed> */
    private function vue(Offre $o): array
    {
        $liens = array_values($o->getLiens()->toArray());

        return [
            'id' => $o->getId(),
            'intitule' => $o->getIntitule(),
            'entreprise' => $o->getEntreprise(),
            'lieu' => $o->getLieuAffiche(),
            'remote' => $o->isRemote(),
            'contrat' => $o->getContrat(),
            'publiee_le' => $o->getPublieeLe()?->format('Y-m-d'),
            'salaire' => $o->getSalaireTexte(),
            'lien' => [] === $liens ? null : $liens[0]->getUrl(),
            'extrait' => null === $o->getDescription() ? null : mb_substr($o->getDescription(), 0, self::EXTRAIT),
        ];
    }
}
