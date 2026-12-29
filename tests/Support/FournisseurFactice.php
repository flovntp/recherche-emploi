<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurIa;
use App\Ia\ResultatTest;
use App\Ia\ValidateurSchema;

/** Faux fournisseur d'IA : renvoie des réponses préparées, dans l'ordre, et garde les prompts reçus. */
class FournisseurFactice implements FournisseurIa
{
    /** @var list<string> */
    public array $prompts = [];

    /** @param list<array<mixed>|ErreurFournisseur> $reponses */
    public function __construct(private array $reponses = [], private readonly string $identifiant = 'factice')
    {
    }

    /** Ajoute des réponses à servir, après celles qui restent. @param list<array<mixed>|ErreurFournisseur> $reponses */
    public function preparer(array $reponses): void
    {
        $this->reponses = [...$this->reponses, ...$reponses];
    }

    public function identifiant(): string
    {
        return $this->identifiant;
    }

    public function nom(): string
    {
        return 'Fournisseur factice';
    }

    public function disponible(): bool
    {
        return true;
    }

    public function testerConnexion(): ResultatTest
    {
        return new ResultatTest(true, 'ok');
    }

    public function demander(string $prompt, array $schema): array
    {
        $this->prompts[] = $prompt;
        $reponse = array_shift($this->reponses) ?? throw new \LogicException('Aucune réponse préparée.');
        if ($reponse instanceof ErreurFournisseur) {
            throw $reponse;
        }
        (new ValidateurSchema())->valider($reponse, $schema);

        return $reponse;
    }
}
