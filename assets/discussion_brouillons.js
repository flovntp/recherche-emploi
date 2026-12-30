// Brouillons de la discussion : un par conversation. Le panneau est remplacé après chaque action ; le message en cours de frappe
// n'est rendu qu'à la conversation où il a été écrit, sauf après un envoi refusé, où il suit la réponse du serveur.
export default class Brouillons {
    parConversation = new Map();

    // Vrai après un envoi refusé ; « refuse » garde alors le brouillon à rendre quelle que soit la conversation qui répond.
    refus = false;

    refuse = null;

    garder(saisie, conversation) {
        if (!saisie) return;
        const { value, selectionStart, selectionEnd } = saisie;
        if ('' === value) {
            this.parConversation.delete(conversation);
            return;
        }
        const brouillon = { value, selectionStart, selectionEnd, actif: document.activeElement === saisie };
        if (this.refus) this.refuse = brouillon;
        else this.parConversation.set(conversation, brouillon);
    }

    // Le brouillon à remettre dans cette conversation, retiré de la mémoire ; undefined s'il n'y en a pas.
    reprendre(conversation) {
        const brouillon = this.refuse ?? this.parConversation.get(conversation);
        this.parConversation.delete(conversation);
        this.oublierRefus();
        return brouillon;
    }

    oublierRefus() {
        this.refus = false;
        this.refuse = null;
    }
}
