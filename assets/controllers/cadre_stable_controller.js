import { Controller } from '@hotwired/stimulus';

// Cadre Turbo dont le contenu survit à une réponse inattendue (erreur 500…) : sans cela, Turbo le remplace par « Content missing ».
export default class extends Controller {
    static targets = ['message'];

    garder(event) {
        event.preventDefault();
        const bandeau = document.createElement('p');
        bandeau.className = 'bandeau alerte';
        bandeau.setAttribute('role', 'alert');
        bandeau.textContent = 'L’opération n’a pas abouti, réessayez.';
        this.messageTarget.replaceChildren(bandeau);
    }

    // Un cadre intérieur (détail à la demande) a fini par se charger : l'échec affiché n'a plus lieu d'être.
    oublier(event) {
        if (event.target !== this.element) this.messageTarget.replaceChildren();
    }
}
