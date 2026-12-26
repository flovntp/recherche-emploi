import { Controller } from '@hotwired/stimulus';

// À chaque changement d'étape, le focus va au titre de l'étape (R28) : le lecteur d'écran l'annonce.
export default class extends Controller {
    connect() {
        this.element.focus({ preventScroll: false });
    }
}
