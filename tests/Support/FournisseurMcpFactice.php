<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Ia\ErreurFournisseur;
use App\Ia\FournisseurAvecMcp;
use App\Ia\ReponseConversation;

/** Faux « Claude » : garde chaque message reçu, la session reprise et les consignes, et sert les réponses préparées (texte, ou erreur à lever). */
final class FournisseurMcpFactice extends FournisseurFactice implements FournisseurAvecMcp
{
    public const SESSION = 'session-fictive-42';

    /** @var list<string> les messages reçus, dans l'ordre (le bloc de contexte compris) */
    public array $messages = [];

    /** @var list<?string> la session reprise à chaque tour */
    public array $sessions = [];

    /** @var list<string> les consignes reçues à chaque tour */
    public array $consignes = [];

    /** Vrai : chaque tour rend une session différente (SESSION-1, SESSION-2…), pour savoir laquelle est reprise. */
    public bool $sessionsDistinctes = false;

    /** @var list<string|ErreurFournisseur> */
    private array $textes = [];

    public function __construct()
    {
        parent::__construct([], 'claude-factice');
    }

    /** @param list<string|ErreurFournisseur> $textes */
    public function repondre(array $textes): void
    {
        $this->textes = [...$this->textes, ...$textes];
    }

    public function discuter(string $message, ?string $session, string $fichierMcp, string $consignes): ReponseConversation
    {
        $this->messages[] = $message;
        $this->sessions[] = $session;
        $this->consignes[] = $consignes;
        $texte = array_shift($this->textes) ?? 'Bien reçu.';
        if ($texte instanceof ErreurFournisseur) {
            throw $texte;
        }

        return new ReponseConversation($texte, $this->sessionsDistinctes ? self::SESSION.'-'.count($this->messages) : self::SESSION);
    }
}
