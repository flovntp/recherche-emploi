import { Controller } from '@hotwired/stimulus';

// Copie le texte d'un champ dans le presse-papiers et l'annonce dans une zone role="status" (R24).
export default class extends Controller {
    static targets = ['texte', 'retour'];

    async copier() {
        try {
            await navigator.clipboard.writeText(this.texteTarget.value);
            this.retourTarget.textContent = 'Texte copié.';
        } catch (e) {
            this.texteTarget.select();
            this.retourTarget.textContent = 'Copie impossible ici : le texte est sélectionné, copiez-le avec Ctrl+C.';
        }
    }
}
