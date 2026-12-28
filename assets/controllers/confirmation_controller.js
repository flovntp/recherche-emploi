import { Controller } from '@hotwired/stimulus';

// Confirmation dans la page (R51, R55), jamais confirm() : le bouton déclencheur fait place à une boîte
// « Confirmer / Garder ». Le focus va sur « Garder » à l'ouverture et revient au déclencheur ; Échap annule.
export default class extends Controller {
    static targets = ['action', 'boite', 'premier'];

    ouvrir() {
        this.actionTarget.hidden = true;
        this.boiteTarget.hidden = false;
        this.premierTarget.focus();
    }

    annuler() {
        this.boiteTarget.hidden = true;
        this.actionTarget.hidden = false;
        this.actionTarget.querySelector('button')?.focus();
    }

    echap(event) {
        if (!this.boiteTarget.hidden) {
            event.stopPropagation();
            this.annuler();
        }
    }
}
