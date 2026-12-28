import { Controller } from '@hotwired/stimulus';

// Copie un texte dans le presse-papiers et l'annonce dans une zone role="status" (R24).
export default class extends Controller {
    static targets = ['texte', 'retour'];
    // « contenu » : texte à copier qui n'est pas celui affiché (il contient un secret).
    static values = { contenu: String };

    async copier() {
        const texte = this.hasContenuValue ? this.contenuValue : this.texteTarget.value;
        try {
            await navigator.clipboard.writeText(texte);
            this.retourTarget.textContent = 'Texte copié.';
        } catch (e) {
            this.secours(texte);
        }
    }

    // Sans accès au presse-papiers (adresse en http) : on sélectionne le champ affiché, ou on passe par un champ provisoire.
    secours(texte) {
        if (!this.hasContenuValue) {
            this.texteTarget.select();
            this.retourTarget.textContent = 'Copie impossible ici : le texte est sélectionné, copiez-le avec Ctrl+C.';
            return;
        }
        const champ = document.createElement('textarea');
        champ.value = texte;
        champ.setAttribute('readonly', '');
        this.element.append(champ);
        champ.select();
        const copie = document.execCommand('copy');
        champ.remove();
        this.retourTarget.textContent = copie
            ? 'Texte copié.'
            : 'Copie impossible ici : recopiez le texte affiché, en remplaçant <jeton> par le jeton (bouton « Afficher »).';
    }
}
