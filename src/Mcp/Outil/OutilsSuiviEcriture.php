<?php

declare(strict_types=1);

namespace App\Mcp\Outil;

use App\Candidature\StatutCandidature;
use App\Mcp\OutilMcp;
use App\Mcp\Preparation\PreparateurCandidature;
use App\Mcp\Proposition\DeposeurProposition;
use App\Mcp\Proposition\TypeProposition;
use App\Mcp\ReponseOutil;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Attribute\McpTool;

/** Propositions d'écriture sur le suivi : nouvelle candidature, mise à jour, échange. Aucune ne modifie les données. */
class OutilsSuiviEcriture implements OutilMcp
{
    public function __construct(
        private readonly ReponseOutil $reponse,
        private readonly PreparateurCandidature $preparateur,
        private readonly DeposeurProposition $depot,
    ) {
    }

    /**
     * @param string                 $entreprise             nom de l'entreprise
     * @param string                 $poste                  intitulé du poste
     * @param StatutCandidature|null $statut                 statut (« À envoyer » par défaut)
     * @param string|null            $date_envoi             AAAA-MM-JJ ; la relance est calculée à partir d'elle
     * @param string|null            $lien_offre             adresse http(s) de l'offre
     * @param int|null               $offre_id               numéro d'une offre trouvée par la veille (voir chercher_offres) à lier à la candidature
     * @param string|null            $source                 d'où vient l'offre
     * @param string|null            $contact                personne à contacter
     * @param string|null            $localisation           lieu du poste
     * @param int|null               $remuneration_mensuelle rémunération mensuelle, en euros
     * @param string|null            $notes                  notes libres
     * @param string|null            $date_entretien         AAAA-MM-JJ ou AAAA-MM-JJ HH:MM
     * @param string|null            $relance_prevue         AAAA-MM-JJ ; sinon calculée
     * @param string|null            $annonce                texte entier de l'annonce, recopié tel quel, sans le résumer ; il permet à l'utilisateur de postuler depuis l'appli
     * @param string|null            $contrat                seulement avec annonce : CDI, CDD, Freelance, Intérim, Stage ou Alternance, si l'annonce le dit
     * @param string|null            $salaire                seulement avec annonce : salaire ou tarif tel qu'écrit, avec devise et période (« 510 €/jour », « 45 - 55 k€/an ») ; rien à inventer
     */
    #[McpTool(name: 'proposer_candidature', description: 'Propose d\'ajouter une candidature au suivi. Ne modifie RIEN : dépose une proposition que l\'utilisateur doit confirmer dans l\'appli. Si l\'utilisateur a collé une annonce, donnez son texte entier dans annonce et son adresse dans lien_offre (sans offre_id).', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false))]
    public function proposerCandidature(
        string $entreprise,
        string $poste,
        ?StatutCandidature $statut = null,
        ?string $date_envoi = null,
        ?string $lien_offre = null,
        ?int $offre_id = null,
        ?string $source = null,
        ?string $contact = null,
        ?string $localisation = null,
        ?int $remuneration_mensuelle = null,
        ?string $notes = null,
        ?string $date_entretien = null,
        ?string $relance_prevue = null,
        ?string $annonce = null,
        ?string $contrat = null,
        ?string $salaire = null,
    ): string {
        $demande = compact('entreprise', 'poste', 'date_envoi', 'lien_offre', 'source', 'contact', 'localisation', 'remuneration_mensuelle', 'notes', 'date_entretien', 'relance_prevue', 'annonce', 'contrat', 'salaire')
            + ['statut' => $statut?->value];

        return $this->reponse->executer(fn (): array => $this->depot->proposer(
            TypeProposition::Candidature,
            [$this->preparateur->creation($demande, $offre_id)],
        ));
    }

    /**
     * @param int                    $id                     numéro de la candidature (voir lister_candidatures)
     * @param string|null            $entreprise             nouveau nom d'entreprise
     * @param string|null            $poste                  nouvel intitulé
     * @param StatutCandidature|null $statut                 nouveau statut ; l'historique et la relance suivent
     * @param string|null            $date_envoi             AAAA-MM-JJ ; texte vide pour l'effacer
     * @param string|null            $relance_prevue         AAAA-MM-JJ ; texte vide pour l'effacer
     * @param string|null            $date_entretien         AAAA-MM-JJ ou AAAA-MM-JJ HH:MM ; texte vide pour l'effacer
     * @param string|null            $lien_offre             adresse http(s) de l'offre
     * @param string|null            $source                 origine de l'offre
     * @param string|null            $contact                personne à contacter
     * @param string|null            $localisation           lieu du poste
     * @param int|null               $remuneration_mensuelle rémunération mensuelle, en euros
     * @param string|null            $notes                  nouvelles notes (remplacent les actuelles)
     * @param string|null            $annonce                texte entier de l'annonce, recopié tel quel, sans le résumer ; il permet à l'utilisateur de postuler depuis l'appli
     * @param string|null            $contrat                seulement avec annonce : CDI, CDD, Freelance, Intérim, Stage ou Alternance, si l'annonce le dit
     * @param string|null            $salaire                seulement avec annonce : salaire ou tarif tel qu'écrit, avec devise et période (« 510 €/jour », « 45 - 55 k€/an ») ; rien à inventer
     */
    #[McpTool(name: 'proposer_mise_a_jour_candidature', description: 'Propose de modifier des champs ou le statut d\'une candidature. Ne modifie RIEN : dépose une proposition que l\'utilisateur doit confirmer dans l\'appli. Les champs non fournis restent inchangés. Si la candidature est liée à une offre de la veille, entreprise, poste, lien_offre, source, localisation, annonce, contrat et salaire viennent de l\'offre : ne les fournissez pas, ils sont refusés. Pour une candidature créée sans annonce, fournissez annonce afin que l\'utilisateur puisse postuler.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false))]
    public function proposerMiseAJourCandidature(
        int $id,
        ?string $entreprise = null,
        ?string $poste = null,
        ?StatutCandidature $statut = null,
        ?string $date_envoi = null,
        ?string $relance_prevue = null,
        ?string $date_entretien = null,
        ?string $lien_offre = null,
        ?string $source = null,
        ?string $contact = null,
        ?string $localisation = null,
        ?int $remuneration_mensuelle = null,
        ?string $notes = null,
        ?string $annonce = null,
        ?string $contrat = null,
        ?string $salaire = null,
    ): string {
        $demande = compact('entreprise', 'poste', 'date_envoi', 'relance_prevue', 'date_entretien', 'lien_offre', 'source', 'contact', 'localisation', 'remuneration_mensuelle', 'notes', 'annonce', 'contrat', 'salaire')
            + ['statut' => $statut?->value];

        return $this->reponse->executer(fn (): array => $this->depot->proposer(
            TypeProposition::MiseAJourCandidature,
            [$this->preparateur->modification($id, $demande)],
        ));
    }

    /**
     * @param int    $id    numéro de la candidature (voir lister_candidatures)
     * @param string $texte l'échange à noter : mail reçu, appel, retour d'entretien…
     */
    #[McpTool(name: 'proposer_echange', description: 'Propose de noter un échange (mail, appel, entretien…) dans l\'historique d\'une candidature. Ne modifie RIEN : dépose une proposition que l\'utilisateur doit confirmer dans l\'appli.', annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false))]
    public function proposerEchange(int $id, string $texte): string
    {
        return $this->reponse->executer(fn (): array => $this->depot->proposer(
            TypeProposition::Echange,
            [$this->preparateur->echange($id, $texte)],
        ));
    }
}
