<?php

declare(strict_types=1);

namespace App\Discussion;

use App\Profil\ErreurProfil;
use App\Profil\LecteurPdf;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Les actions de l'utilisateur dans le panneau : envoyer un message, réessayer, déposer un CV, repartir de zéro.
 * Rien n'est écrit dans l'appli ici : les écritures passent par les propositions, confirmées dans DecisionProposition.
 */
class Discussion
{
    public const CV_TAILLE_MAX = 5 * 1024 * 1024;
    public const MESSAGE_MASQUE = 'Message masqué : il ressemblait à une clé ou à un jeton. Il n\'est pas conservé.';
    public const REFUS_SECRET = 'Je ne traite jamais de clé ni de jeton ici. Les clés se saisissent dans Réglages, qui les garde chiffrées.';
    public const VARIANTE_INCONNUE = 'Ce CV adapté n\'existe plus : générez-le de nouveau avec « Postuler », puis revenez en discuter.';
    public const CONVERSATION_INCONNUE = 'Cette conversation n\'existe plus.';
    public const SUJET_INCONNU = 'Cette offre ou cette page n\'est plus disponible : la discussion continue sans elle.';
    private const NOM_FICHIER_MAX = 80;

    public function __construct(
        private readonly HistoriqueDiscussion $historique,
        private readonly TourIa $tour,
        private readonly DetecteurSecret $detecteur,
        private readonly LecteurPdf $lecteur,
        private readonly Conversations $conversations,
    ) {
    }

    public function envoyer(string $texte): void
    {
        $texte = trim($texte);
        if ('' === $texte) {
            return;
        }
        if ($this->detecteur->contient($texte)) {
            $this->historique->ajouter(RoleMessage::Secret, self::MESSAGE_MASQUE);
            $this->historique->ajouter(RoleMessage::Assistant, self::REFUS_SECRET);

            return;
        }
        $this->historique->retirerErreursFinales();
        $this->historique->ajouter(RoleMessage::Utilisateur, $texte);
        $this->tour->jouer($texte);
    }

    /** Rejoue le dernier message de l'utilisateur sans le retaper (un CV déposé n'est pas conservé : il se redépose). */
    public function reessayer(): void
    {
        $dernier = $this->historique->dernierMessageUtilisateur();
        if (null === $dernier || RoleMessage::Utilisateur !== $dernier->getRole()) {
            return;
        }
        $this->historique->retirerErreursFinales();
        $this->tour->jouer($dernier->getTexte());
    }

    /** Lit le texte du PDF puis demande à l'IA de proposer le profil. Le texte du CV n'est pas gardé dans le fil. */
    public function deposerCv(?UploadedFile $fichier): void
    {
        $this->historique->retirerErreursFinales();
        try {
            $texte = $this->texteDuCv($fichier);
        } catch (ErreurProfil $e) {
            $this->historique->ajouter(RoleMessage::Information, $e->getMessage());

            return;
        }
        $this->historique->ajouter(RoleMessage::Cv, 'CV déposé : '.$this->nomAffichable((string) $fichier?->getClientOriginalName()));
        $this->tour->jouer(PromptsDiscussion::analyseCv($texte));
    }

    /** La discussion porte désormais sur l'offre de ce CV adapté. Rien ne part vers l'IA. */
    public function poserContexte(int $varianteId): void
    {
        if (!$this->historique->poserContexte($varianteId)) {
            $this->historique->ajouter(RoleMessage::Information, self::VARIANTE_INCONNUE);
        }
    }

    /** La discussion porte désormais sur une offre, une candidature ou une page. Rien ne part vers l'IA. */
    public function poserSujet(string $sujet): void
    {
        if (!$this->historique->poserSujet($sujet)) {
            $this->historique->ajouter(RoleMessage::Information, self::SUJET_INCONNU);
        }
    }

    public function retirerContexte(): void
    {
        $this->historique->retirerContexte();
    }

    /** « Nouvelle discussion » : rien n'est effacé, le fil en cours est rangé dans l'historique. */
    public function nouvelle(): void
    {
        $this->conversations->nouvelle();
    }

    /** @throws ErreurProfil */
    private function texteDuCv(?UploadedFile $fichier): string
    {
        if (null === $fichier || !$fichier->isValid()) {
            throw new ErreurProfil('Le dépôt du CV a échoué : choisissez un fichier PDF.');
        }
        if ($fichier->getSize() > self::CV_TAILLE_MAX) {
            throw new ErreurProfil('Ce PDF dépasse 5 Mo.');
        }
        $contenu = (string) file_get_contents($fichier->getPathname());
        if (!str_starts_with($contenu, '%PDF-')) {
            throw new ErreurProfil('Ce fichier n\'est pas un PDF.');
        }

        return $this->lecteur->texte($contenu);
    }

    private function nomAffichable(string $nom): string
    {
        $nom = trim((string) preg_replace('/[^\p{L}\p{N} ._()\-]/u', '', basename($nom)));

        return mb_substr('' === $nom ? 'cv.pdf' : $nom, 0, self::NOM_FICHIER_MAX);
    }
}
