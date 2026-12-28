import { Controller } from '@hotwired/stimulus';

// Secret masqué : « Afficher » révèle la valeur, « Masquer » la cache de nouveau (R22).
export default class extends Controller {
    static targets = ['texte', 'bouton'];
    static values = { valeur: String };

    static MASQUE = '••••••••••••••••••••••••';
    // « Afficher » est temporaire : le secret se recache seul.
    static DUREE_AFFICHAGE = 30000;

    connect() {
        this.visible = false;
    }

    disconnect() {
        clearTimeout(this.minuteur);
    }

    basculer() {
        this.montrer(!this.visible);
        clearTimeout(this.minuteur);
        if (this.visible) {
            this.minuteur = setTimeout(() => this.montrer(false), this.constructor.DUREE_AFFICHAGE);
        }
    }

    montrer(visible) {
        this.visible = visible;
        this.texteTarget.textContent = visible ? this.valeurValue : this.constructor.MASQUE;
        this.boutonTarget.textContent = visible ? 'Masquer' : 'Afficher';
        this.boutonTarget.setAttribute('aria-pressed', String(visible));
    }
}
