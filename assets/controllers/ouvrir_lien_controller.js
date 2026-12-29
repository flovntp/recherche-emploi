import { Controller } from '@hotwired/stimulus';

// Bouton à côté d'un champ d'adresse : il ouvre ce qui est écrit, même pas encore enregistré, et ne s'affiche que
// pour une adresse http(s).
export default class extends Controller {
    static targets = ['champ', 'lien'];

    connect() {
        this.actualiser();
    }

    actualiser() {
        const adresse = this.champTarget.value.trim();
        const ouvrable = /^https?:\/\/\S+$/i.test(adresse);
        this.lienTarget.hidden = !ouvrable;
        if (ouvrable) this.lienTarget.href = adresse;
        else this.lienTarget.removeAttribute('href');
    }
}
