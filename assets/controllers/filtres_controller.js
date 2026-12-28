import { Controller } from '@hotwired/stimulus';

// Icône filtre de la liste des offres : ouvre et ferme le formulaire. À l'ouverture le focus va au premier champ ;
// Échap ferme et rend le focus à l'icône.
export default class extends Controller {
    static targets = ['bouton', 'panneau'];

    basculer() {
        this.afficher(this.panneauTarget.hidden);
    }

    fermer() {
        if (!this.panneauTarget.hidden) {
            this.afficher(false);
            this.boutonTarget.focus();
        }
    }

    afficher(ouvert) {
        this.panneauTarget.hidden = !ouvert;
        this.boutonTarget.setAttribute('aria-expanded', String(ouvert));
        if (ouvert) {
            this.panneauTarget.querySelector('input:not([type="hidden"]), select')?.focus();
        }
    }
}
