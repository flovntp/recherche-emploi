import { Controller } from '@hotwired/stimulus';

// Envoie le formulaire dès qu'un de ses champs change (interrupteur, liste). Sans JavaScript, le bouton reste utilisable.
// Le formulaire est celui du champ (rattaché par son attribut form, il peut être placé ailleurs), sinon l'élément.
export default class extends Controller {
    soumettre(event) {
        (event?.target.form ?? this.element).requestSubmit();
    }
}
