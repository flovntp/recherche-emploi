import { Controller } from '@hotwired/stimulus';

// Texte coupé par la feuille de style à « lignes » lignes (3 par défaut). S'il n'en fait qu'une de plus au maximum, il est
// montré en entier : le couper ne gagnerait rien. Au-delà, « … voir plus » le déplie sur place. Le compte est refait quand
// la largeur change (rotation, panneau).
export default class extends Controller {
    static targets = ['bouton'];
    static values = { lignes: { type: Number, default: 3 } };

    connect() {
        this.element.style.setProperty('--lignes-repli', this.lignesValue);
        this.observateur = new ResizeObserver(() => this.mesurer());
        this.observateur.observe(this.element);
    }

    disconnect() {
        this.observateur.disconnect();
    }

    mesurer() {
        if (this.deplie || 0 === this.element.clientWidth) {
            return;
        }
        this.boutonTarget.hidden = true; // hors du compte
        const lignes = Math.round(this.element.scrollHeight / parseFloat(getComputedStyle(this.element).lineHeight));
        const court = lignes <= this.lignesValue + 1;
        this.element.classList.toggle('entier', court);
        this.boutonTarget.hidden = court;
    }

    // Un clic sur le texte coupé le déplie. Déplié, il ne réagit plus : on peut y sélectionner du texte, et seul
    // « voir moins » le replie. Une sélection faite dans le texte coupé n'est pas un clic.
    deplier() {
        if (this.deplie || this.boutonTarget.hidden || !window.getSelection().isCollapsed) {
            return;
        }
        this.basculer();
    }

    basculer() {
        const deplie = !this.deplie;
        this.element.classList.toggle('entier', deplie);
        this.boutonTarget.setAttribute('aria-expanded', String(deplie));
        this.boutonTarget.textContent = deplie ? 'voir moins' : '… voir plus';
        if (!deplie) {
            this.mesurer(); // la largeur a pu changer pendant que le texte était déplié
        }
    }

    get deplie() {
        return 'true' === this.boutonTarget.getAttribute('aria-expanded');
    }
}
