import { Controller } from '@hotwired/stimulus';

// Envoie le formulaire dès qu'une de ses cases change (interrupteur). Sans JavaScript, le bouton reste utilisable.
export default class extends Controller {
    soumettre() {
        this.element.requestSubmit();
    }
}
