<?php

declare(strict_types=1);

namespace App\Mcp\Outil;

use App\Mcp\OutilMcp;
use App\Mcp\Preparation\PreparateurProfil;
use App\Mcp\Proposition\DeposeurProposition;
use App\Mcp\Proposition\TypeProposition;
use App\Mcp\ReponseOutil;
use App\Profil\ProfilExporteur;
use App\Profil\StockProfil;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;

/** Outils du profil : lecture, et proposition de modification (jamais d'écriture directe). */
class OutilsProfil implements OutilMcp
{
    private const OBJET_LIGNES = ['type' => 'object', 'additionalProperties' => ['type' => 'string']];

    public function __construct(
        private readonly ReponseOutil $reponse,
        private readonly StockProfil $stock,
        private readonly ProfilExporteur $exporteur,
        private readonly PreparateurProfil $preparateur,
        private readonly DeposeurProposition $depot,
    ) {
    }

    #[McpTool(name: 'lire_profil', description: 'Lit le profil de l\'utilisateur : identité, accroche, expériences (avec leur numéro « id »), compétences, formations, langues et liens. À lire avant de proposer une modification.', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function lireProfil(): string
    {
        return $this->reponse->executer(function (): array {
            $profil = $this->stock->lire();
            $donnees = $this->exporteur->exporter($profil);
            $donnees['identite'] += ['email' => $profil->getEmail(), 'telephone' => $profil->getTelephone()];
            $donnees['experiences'] = array_map(
                fn ($e): array => ['id' => $e->getId()] + $this->exporteur->experience($e),
                array_values($profil->getExperiences()->toArray()),
            );
            $donnees['liens'] = $profil->getLiens();
            $donnees['profil_vide'] = $profil->estVide();

            return $donnees;
        });
    }

    /**
     * @param string|null                    $nom_complet          nouveau nom ; texte vide pour l'effacer
     * @param string|null                    $titre                titre professionnel
     * @param string|null                    $ville                ville
     * @param string|null                    $email                adresse e-mail
     * @param string|null                    $telephone            téléphone
     * @param string|null                    $accroche             nouvelle accroche (résumé du profil)
     * @param list<string>|null              $competences_a_ajouter compétences à ajouter à la liste
     * @param list<string>|null              $competences_a_retirer compétences à retirer de la liste
     * @param array<int, array<string>>|null $langues              liste COMPLÈTE des langues, qui remplace l'actuelle : objets {langue, niveau}
     * @param array<int, array<string>>|null $formations           liste COMPLÈTE des formations, qui remplace l'actuelle : objets {intitule, etablissement, annee}
     * @param array<string, mixed>|null      $experience           expérience à ajouter (sans id) ou à modifier (avec « id », voir lire_profil) : poste, entreprise, debut, fin, perimetre, resultats (liste), technologies (liste)
     */
    #[McpTool(name: 'proposer_modification_profil', description: 'Propose de modifier le profil (identité, accroche, compétences, langues, formations, ajout ou modification d\'une expérience). Ne modifie RIEN : dépose une proposition que l\'utilisateur doit confirmer dans l\'appli. Les champs non fournis restent inchangés.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false))]
    public function proposerModificationProfil(
        ?string $nom_complet = null,
        ?string $titre = null,
        ?string $ville = null,
        ?string $email = null,
        ?string $telephone = null,
        ?string $accroche = null,
        #[Schema(items: ['type' => 'string'])]
        ?array $competences_a_ajouter = null,
        #[Schema(items: ['type' => 'string'])]
        ?array $competences_a_retirer = null,
        #[Schema(items: self::OBJET_LIGNES)]
        ?array $langues = null,
        #[Schema(items: self::OBJET_LIGNES)]
        ?array $formations = null,
        #[Schema(type: 'object')]
        ?array $experience = null,
    ): string {
        $demande = get_defined_vars();

        return $this->reponse->executer(fn (): array => $this->depot->proposer(
            TypeProposition::Profil,
            $this->preparateur->elements($demande),
        ));
    }
}
