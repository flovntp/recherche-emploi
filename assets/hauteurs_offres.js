// Les offres hors écran ne sont pas mises en page (content-visibility, app.css). En revenant à une liste, la page est
// reconstruite et le navigateur a oublié leurs hauteurs : le défilement ne tomberait plus sur la même offre. On les
// retient en quittant la page, et on les repose sur la nouvelle avant qu'elle s'affiche.
const CARTES = '#liste-offres > .offre';
const hauteurs = new Map();

// contain-intrinsic-size porte sur le contenu : marges intérieures et bordures s'y ajoutent, on les retire de la mesure.
function hauteurDuContenu(carte) {
    const style = getComputedStyle(carte);
    const autour = ['paddingTop', 'paddingBottom', 'borderTopWidth', 'borderBottomWidth']
        .reduce((total, propriete) => total + parseFloat(style[propriete]), 0);

    return carte.getBoundingClientRect().height - autour;
}

export function brancherHauteursOffres() {
    document.addEventListener('turbo:before-cache', () => {
        document.querySelectorAll(CARTES).forEach((carte) => hauteurs.set(carte.id, hauteurDuContenu(carte)));
    });
    document.addEventListener('turbo:before-render', ({ detail }) => {
        detail.newBody.querySelectorAll(CARTES).forEach((carte) => {
            if (hauteurs.has(carte.id)) carte.style.setProperty('--hauteur-offre', `${hauteurs.get(carte.id)}px`);
        });
    });
}
