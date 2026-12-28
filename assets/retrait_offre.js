// Offre écartée (ou rétablie) : le serveur répond « retirer cette carte » (Turbo Stream). La carte se réduit, la suivante
// remonte à sa place, et les compteurs de la page suivent. Avec « réduire les animations », elle disparaît aussitôt.
const DUREE = 220; // ms
const MARGE = 12; // px laissés entre la barre du haut et l'offre qui prend la place

const accorder = (nombre, mot) => `${nombre} ${mot}${nombre > 1 ? 's' : ''}`;

// Une longue offre dont le début est sorti de l'écran : on la réduit d'abord à sa partie visible, sans que rien ne bouge
// à l'œil. Sinon l'offre suivante remonterait plus haut que l'écran.
function garderLaPartieVisible(carte) {
    const { top, height } = carte.getBoundingClientRect();
    const haut = (document.querySelector('.barre')?.getBoundingClientRect().bottom ?? 0) + MARGE;
    const cache = Math.min(height, Math.max(0, haut - top));
    carte.style.overflow = 'hidden';
    if (cache === 0) return;
    carte.style.boxSizing = 'border-box';
    carte.style.height = `${height - cache}px`;
    carte.scrollTop = carte.scrollHeight;
    window.scrollBy({ top: -cache, behavior: 'instant' });
}

async function reduire(carte) {
    const racine = document.documentElement;
    racine.style.overflowAnchor = 'none'; // Chrome ne doit pas compenser lui-même le défilement
    garderLaPartieVisible(carte);
    const ecart = parseFloat(getComputedStyle(carte.parentElement).rowGap) || 0;
    const depart = { boxSizing: 'border-box', height: `${carte.getBoundingClientRect().height}px`, marginBottom: '0px', opacity: 1, transform: 'none' };
    const fin = { boxSizing: 'border-box', height: '0px', minHeight: '0px', paddingBlock: '0px', borderBlockWidth: '0px', marginBottom: `-${ecart}px`, opacity: 0, transform: 'scale(.94)' };
    try {
        await carte.animate([depart, fin], { duration: DUREE, easing: 'ease-out', fill: 'forwards' }).finished;
    } catch {
        // Animation interrompue (page quittée) : la carte est retirée quand même.
    }
    carte.remove();
    racine.style.overflowAnchor = '';
}

function compter(liste) {
    const offres = liste.querySelectorAll('.offre').length;
    const nouvelles = liste.querySelectorAll('.offre[data-nouvelle]').length;
    const total = document.querySelector('[data-compte="offres"]');
    const pastille = document.querySelector('[data-compte="nouvelles"]');
    if (total) total.textContent = accorder(offres, 'offre');
    if (!pastille) return;
    if (nouvelles === 0) pastille.remove();
    else pastille.querySelector('.badge').textContent = accorder(nouvelles, 'nouvelle');
}

async function retirer(carte) {
    const liste = carte.parentElement;
    const voisine = carte.nextElementSibling ?? carte.previousElementSibling;
    const reprendreLeFocus = document.activeElement === document.body || carte.contains(document.activeElement);
    carte.inert = true; // pas de second envoi pendant l'animation
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) carte.remove();
    else await reduire(carte);
    if (!liste.isConnected) return;
    if (!voisine) {
        window.Turbo.visit(window.location.href, { action: 'replace' }); // liste vide : le serveur sait quoi proposer
        return;
    }
    compter(liste);
    if (reprendreLeFocus) {
        voisine.tabIndex = -1;
        voisine.focus({ preventScroll: true });
    }
}

export function brancherRetraitOffre() {
    document.addEventListener('turbo:before-stream-render', (event) => {
        const flux = event.target;
        const carte = flux.action === 'remove' ? document.getElementById(flux.target) : null;
        if (carte?.matches('#liste-offres > .offre')) event.detail.render = () => retirer(carte);
    });
}
