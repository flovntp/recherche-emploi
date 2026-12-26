<?php

declare(strict_types=1);

namespace App\Mcp\Preparation;

use App\Mcp\ErreurMcp;
use App\Mcp\Proposition\Action;
use App\Mcp\Proposition\ElementProposition;
use App\Recherche\Recherche;
use App\Recherche\RechercheRepository;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Vérifie une demande de création ou de modification de recherche et la transforme en élément de proposition ; ne modifie rien. */
class PreparateurRecherche
{
    public function __construct(
        private readonly RechercheRepository $recherches,
        private readonly ValidatorInterface $validateur,
    ) {
    }

    /**
     * @param array<string, mixed> $bruts champs de l'outil (null : non fourni)
     *
     * @throws ErreurMcp
     */
    public function preparer(?int $id, array $bruts): ElementProposition
    {
        $champs = ChampsRecherche::normaliser($bruts);

        return null === $id ? $this->creation($champs) : $this->modification($id, $champs);
    }

    /** @param array<string, string|int|bool|list<string>> $champs */
    private function creation(array $champs): ElementProposition
    {
        $champs += ['remote' => true, 'active' => true];
        $recherche = new Recherche();
        ChampsRecherche::appliquer($recherche, $champs);
        $this->verifier($recherche, $champs);

        return new ElementProposition(
            Action::RECHERCHE_CREER,
            'Créer la recherche : '.$recherche->titre(),
            ['champs' => $champs],
            ChampsRecherche::changements($champs, []),
        );
    }

    /** @param array<string, string|int|bool|list<string>> $champs */
    private function modification(int $id, array $champs): ElementProposition
    {
        $recherche = $this->recherches->find($id) ?? throw new ErreurMcp(sprintf('Recherche n°%d introuvable. Utilisez lister_recherches pour retrouver son numéro.', $id));
        ChampsValides::aucunChamp($champs, 'Indiquez au moins un champ à modifier (intitules, remote, ville, rayon_km, active).');
        $champs = ChampsRecherche::differences($recherche, $champs);
        ChampsValides::aucunChamp($champs, sprintf('Aucun changement : ces valeurs sont déjà celles de la recherche n°%d.', $id));
        $futur = clone $recherche;
        ChampsRecherche::appliquer($futur, $champs);
        $this->verifier($futur, $champs);

        return new ElementProposition(
            Action::RECHERCHE_MODIFIER,
            sprintf('Modifier la recherche n°%d : %s', $id, $recherche->titre()),
            ['id' => $id, 'champs' => $champs],
            ChampsRecherche::changements($champs, ChampsRecherche::valeurs($recherche)),
        );
    }

    /**
     * @param array<string, string|int|bool|list<string>> $champs
     *
     * @throws ErreurMcp
     */
    private function verifier(Recherche $recherche, array $champs): void
    {
        $messages = [];
        foreach ($this->validateur->validate($recherche) as $violation) {
            $messages[] = (string) $violation->getMessage();
        }
        if (!$recherche->isRemote() && null === $recherche->getVille()) {
            $messages[] = 'Indiquez une ville (« ville »), ou choisissez le full remote (« remote »: true).';
        }
        if ($recherche->isRemote() && ('' !== (string) ($champs['ville'] ?? '') || isset($champs['rayon_km']))) {
            $messages[] = 'Une recherche en full remote n\'a ni ville ni rayon : passez « remote » à false pour en utiliser.';
        }
        if ([] !== $messages) {
            throw new ErreurMcp('Recherche invalide : '.implode(' ', $messages));
        }
    }
}
