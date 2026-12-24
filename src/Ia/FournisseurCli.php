<?php

declare(strict_types=1);

namespace App\Ia;

/**
 * Base d'un fournisseur qui pilote une CLI officielle : programme lancé par Process (tableau
 * d'arguments, jamais de shell), délai maximal, JSON extrait puis validé.
 * Un adaptateur ne décrit que sa commande et la forme de sa sortie.
 */
abstract class FournisseurCli implements FournisseurIa
{
    private const SCHEMA_TEST = ['type' => 'object', 'required' => ['ok'], 'properties' => ['ok' => ['type' => 'boolean']]];

    public function __construct(
        protected readonly LanceurProcessus $lanceur,
        protected readonly ReglagesIa $reglages,
        protected readonly ExtracteurJson $extracteur,
        protected readonly ValidateurSchema $validateur,
        protected readonly string $binaireParDefaut,
    ) {
    }

    /** Arguments qui suivent le programme. @return list<string> */
    abstract protected function arguments(string $prompt): array;

    /** Entrée standard envoyée à la CLI (le prompt par défaut). */
    protected function entree(string $prompt): string
    {
        return $prompt;
    }

    /** Variables d'environnement à ajouter (secrets lus par %env()%, jamais journalisés). @return array<string, string> */
    protected function environnement(): array
    {
        return [];
    }

    /** Extrait le texte de la réponse de l'enveloppe propre à la CLI. */
    protected function extraireTexte(string $sortie): string
    {
        return $sortie;
    }

    public function disponible(): bool
    {
        return null !== $this->lanceur->resoudre($this->parametres()->binaire);
    }

    public function testerConnexion(): ResultatTest
    {
        try {
            $this->demander('Réponds simplement que tout fonctionne.', self::SCHEMA_TEST);
        } catch (ErreurFournisseur $e) {
            return new ResultatTest(false, $e->getMessage());
        }

        return new ResultatTest(true, sprintf('%s répond correctement.', $this->nom()));
    }

    public function demander(string $prompt, array $schema): array
    {
        $texte = $this->obtenirTexte($this->composerPrompt($prompt, $schema));
        $donnees = $this->extracteur->extraire($texte);
        $this->validateur->valider($donnees, $schema);

        return $donnees;
    }

    /** Lance la CLI et renvoie le texte brut de la réponse. */
    protected function obtenirTexte(string $prompt): string
    {
        $parametres = $this->parametres();
        $sortie = $this->lanceur->lancer(
            $this->nom(),
            [$parametres->binaire, ...$this->arguments($prompt)],
            $this->entree($prompt),
            $parametres->delai,
            $this->environnement(),
        );
        $this->verifierSortie($sortie);

        return $this->extraireTexte($sortie->sortie);
    }

    protected function verifierSortie(SortieCommande $sortie): void
    {
        if (!$sortie->reussie()) {
            $detail = '' !== trim($sortie->erreurs) ? $sortie->erreurs : $sortie->sortie;
            throw ErreurFournisseur::nonConnecte($this->nom(), $detail);
        }
    }

    protected function parametres(): ParametresFournisseur
    {
        return $this->reglages->pour($this->identifiant(), $this->binaireParDefaut);
    }

    /** @param array<string, mixed> $schema */
    private function composerPrompt(string $prompt, array $schema): string
    {
        return $prompt."\n\nRéponds uniquement par un objet JSON valide, sans texte autour ni bloc de code, conforme à ce schéma JSON :\n"
            .json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Décode l'enveloppe JSON d'une CLI ; null si la sortie n'en est pas une. @return array<mixed>|null */
    protected function decoderEnveloppe(string $sortie): ?array
    {
        $decode = json_decode(trim($sortie), true);

        return is_array($decode) ? $decode : null;
    }
}
