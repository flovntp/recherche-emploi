import { Controller } from '@hotwired/stimulus';

// « Postuler » dans une carte d'offre : le premier clic laisse Turbo charger le cadre sous les boutons ; les suivants le
// replient et le rouvrent tel quel, sans rien recharger (saisie et génération en cours gardées).
export default class extends Controller {
    static targets = ['bouton', 'cadre'];

    basculer(event) {
        // Ouvrir dans un nouvel onglet reste un lien ordinaire.
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button > 0) return;
        const ouvrir = this.cadreTarget.hidden;
        this.cadreTarget.hidden = !ouvrir;
        this.boutonTarget.setAttribute('aria-expanded', String(ouvrir));
        if (!ouvrir || this.cadreTarget.hasAttribute('src')) event.preventDefault();
    }
}
