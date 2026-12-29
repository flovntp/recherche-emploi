<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Candidature\Candidature;
use App\Candidature\CandidatureRepository;
use App\Candidature\DonneesCandidature;
use App\Candidature\OffreDejaSuivie;
use App\Candidature\RattacheurAnnonce;
use App\Candidature\StatutCandidature;
use App\Mcp\ErreurMcp;
use App\Mcp\Proposition\Action;
use App\Mcp\Proposition\ElementProposition;
use App\Offre\Offre;
use App\Offre\OffreRepository;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Vérifie une demande d'écriture sur le suivi et la transforme en élément de proposition ; ne modifie rien. */
class PreparateurCandidature
{
    public const ECHANGE_MAX = 5000;

    public function __construct(
        private readonly CandidatureRepository $candidatures,
        private readonly OffreRepository $offres,
        private readonly ValidatorInterface $validateur,
        private readonly RattacheurAnnonce $annonces,
    ) {
    }

    /**
     * @param array<string, mixed> $bruts champs de l'outil (null : non fourni)
     *
     * @throws ErreurMcp
     */
    public function creation(array $bruts, ?int $offreId): ElementProposition
    {
        $champs = ChampsCandidature::normaliser($bruts) + ['statut' => StatutCandidature::AEnvoyer->value];
        $donnees = new DonneesCandidature();
        ChampsCandidature::appliquer($donnees, $champs);
        $this->verifier($donnees);
        if (null !== $offreId && [] !== array_intersect(ChampsCandidature::DE_L_ANNONCE, array_keys($champs))) {
            throw new ErreurMcp('« offre_id » désigne une offre déjà connue : ne fournissez pas en plus « annonce », « contrat » ni « salaire ».');
        }
        $this->verifierAnnonce($champs, $donnees, null);
        $offre = null === $offreId ? null : $this->offreLibre($offreId);

        return new ElementProposition(
            Action::CANDIDATURE_CREER,
            sprintf('Ajouter au suivi : %s — %s', $donnees->entreprise, $donnees->intitule),
            ['champs' => $champs, 'offre_id' => $offre?->getId()],
            ChampsCandidature::changements($champs, []),
        );
    }

    /**
     * @param array<string, mixed> $bruts
     *
     * @throws ErreurMcp
     */
    public function modification(int $id, array $bruts): ElementProposition
    {
        $candidature = $this->candidature($id);
        $actuelles = DonneesCandidature::depuis($candidature);
        $champs = ChampsCandidature::normaliser($bruts);
        ChampsValides::aucunChamp($champs, 'Indiquez au moins un champ à modifier (statut, date_envoi, notes…).');
        ChampsCandidature::refuserVerrouilles($candidature, $champs);
        $champs = ChampsCandidature::differences($actuelles, $champs);
        ChampsValides::aucunChamp($champs, sprintf('Aucun changement : ces valeurs sont déjà celles de la candidature n°%d.', $id));
        $futures = DonneesCandidature::depuis($candidature);
        ChampsCandidature::appliquer($futures, $champs);
        $this->verifier($futures, $candidature->champsVerrouilles() ? [DonneesCandidature::GROUPE_OFFRE_LIEE] : null);
        $this->verifierAnnonce($champs, $futures, $candidature);

        return new ElementProposition(
            Action::CANDIDATURE_MODIFIER,
            sprintf('Mettre à jour la candidature n°%d : %s — %s', $id, $candidature->getEntreprise(), $candidature->getIntitule()),
            ['id' => $id, 'champs' => $champs],
            ChampsCandidature::changements($champs, ChampsCandidature::valeurs($actuelles)),
        );
    }

    /** @throws ErreurMcp */
    public function echange(int $id, string $texte): ElementProposition
    {
        $candidature = $this->candidature($id);
        $texte = ChampsValides::texte($texte, 'texte', self::ECHANGE_MAX) ?? '';
        if ('' === $texte) {
            throw new ErreurMcp('Le texte de l\'échange est vide.');
        }

        return new ElementProposition(
            Action::ECHANGE_AJOUTER,
            sprintf('Noter un échange sur la candidature n°%d : %s — %s', $id, $candidature->getEntreprise(), $candidature->getIntitule()),
            ['id' => $id, 'texte' => $texte],
            [['champ' => 'Échange', 'avant' => null, 'apres' => $texte]],
        );
    }

    /** @throws ErreurMcp */
    public function candidature(int $id): Candidature
    {
        return $this->candidatures->find($id) ?? throw new ErreurMcp(sprintf('Candidature n°%d introuvable. Utilisez lister_candidatures pour retrouver son numéro.', $id));
    }

    /** @throws ErreurMcp */
    private function offreLibre(int $offreId): Offre
    {
        $offre = $this->offres->find($offreId) ?? throw new ErreurMcp(sprintf('Offre n°%d introuvable. Utilisez chercher_offres pour retrouver son numéro.', $offreId));
        $existante = $this->candidatures->trouverPourOffre($offre);
        if (null !== $existante) {
            throw new ErreurMcp(sprintf('Cette offre est déjà suivie : candidature n°%d. Utilisez proposer_mise_a_jour_candidature.', (int) $existante->getId()));
        }

        return $offre;
    }

    /**
     * @param array<string, string|int> $champs
     *
     * @throws ErreurMcp contrat ou salaire sans annonce pour les porter, ou offre déjà suivie
     */
    private function verifierAnnonce(array $champs, DonneesCandidature $donnees, ?Candidature $candidature): void
    {
        if ((isset($champs['contrat']) || isset($champs['salaire'])) && '' === trim((string) $donnees->annonce)) {
            throw new ErreurMcp('« contrat » et « salaire » ne servent qu\'avec le texte de l\'annonce : fournissez « annonce » ou retirez-les.');
        }
        try {
            $this->annonces->verifier($donnees, $candidature);
        } catch (OffreDejaSuivie $e) {
            throw new ErreurMcp($e->getMessage());
        }
    }

    /**
     * @param list<string>|null $groupes groupes de validation ; null : toutes les contraintes
     *
     * @throws ErreurMcp
     */
    private function verifier(DonneesCandidature $donnees, ?array $groupes = null): void
    {
        $messages = [];
        foreach ($this->validateur->validate($donnees, groups: $groupes) as $violation) {
            $messages[] = (string) $violation->getMessage();
        }
        if ([] !== $messages) {
            throw new ErreurMcp('Candidature invalide : '.implode(' ', $messages));
        }
    }
}
