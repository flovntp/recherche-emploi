import { Controller } from '@hotwired/stimulus';

// Secret masqué : « Afficher » révèle la valeur, « Masquer » la cache de nouveau (R22).
export default class extends Controller {
    static targets = ['texte', 'bouton'];
    static values = { valeur: String };

    static MASQUE = '••••••••••••••••••••••••';

    connect() {
        this.visible = false;
    }

    basculer() {
        this.visible = !this.visible;
        this.texteTarget.textContent = this.visible ? this.valeurValue : this.constructor.MASQUE;
        this.boutonTarget.textContent = this.visible ? 'Masquer' : 'Afficher';
        this.boutonTarget.setAttribute('aria-pressed', String(this.visible));
    }
}
