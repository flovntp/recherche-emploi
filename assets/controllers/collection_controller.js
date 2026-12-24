import { Controller } from '@hotwired/stimulus';

// Ajout et retrait d'éléments d'une collection de formulaire Symfony (data-prototype).
export default class extends Controller {
    static targets = ['liste'];
    static values = { prototype: String, index: Number };

    ajouter() {
        const html = this.prototypeValue.replace(/__name__/g, this.indexValue);
        this.indexValue += 1;
        this.listeTarget.insertAdjacentHTML('beforeend', `<div class="experience">${html}<button type="button" class="bouton secondaire" data-action="collection#retirer">Retirer</button></div>`);
    }

    retirer(event) {
        event.currentTarget.closest('.experience').remove();
    }
}
