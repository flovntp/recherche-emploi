import { Controller } from '@hotwired/stimulus';

// Curseur de seuil (R52) : affiche sa valeur à côté et une phrase d'aide qui suit la case « Masquer… ».
export default class extends Controller {
    static targets = ['entree', 'valeur', 'aide', 'masquer'];

    connect() {
        this.maj();
    }

    maj() {
        const seuil = this.entreeTarget.value === '' ? 0 : Number(this.entreeTarget.value);
        this.valeurTarget.textContent = `${seuil} %`;
        this.aideTarget.textContent = this.phrase(seuil);
    }

    phrase(seuil) {
        if (seuil === 0) return 'Aucun seuil : toutes les offres sont affichées.';
        return this.masquerTarget.checked
            ? `Les offres sous ${seuil} % seront masquées.`
            : `Les offres sous ${seuil} % seront affichées, avec la mention « Sous votre seuil ».`;
    }
}
