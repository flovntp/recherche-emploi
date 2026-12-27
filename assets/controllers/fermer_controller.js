import { Controller } from '@hotwired/stimulus';

// Masque l'élément (bandeau, message) côté client ; le serveur n'est pas concerné.
export default class extends Controller {
    fermer() {
        this.element.hidden = true;
    }
}
