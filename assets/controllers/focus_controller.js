import { Controller } from '@hotwired/stimulus';

// À chaque changement d'étape, le focus va au titre de l'étape (R28) : le lecteur d'écran l'annonce.
// Un lien vers une partie précise de l'étape (#source-france_travail) y mène directement.
export default class extends Controller {
    connect() {
        const ancre = document.getElementById(window.location.hash.slice(1));
        ancre?.scrollIntoView();
        (ancre ?? this.element).focus({ preventScroll: ancre !== null });
    }
}
