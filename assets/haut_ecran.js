// Appli installée sur iPhone : la page peut occuper tout l'écran (ouverte depuis une notification), et le bandeau du haut
// passe alors sous l'heure. Elle peut aussi être déjà décalée sous la barre d'état alors que env(safe-area-inset-top)
// reste non nul (WebKit 313800) : la marge ne vaut donc que si la hauteur de la page égale celle de l'écran.
const TOLERANCE_ARRONDI = 1;

export function couvreToutLEcran({ standalone, hauteurPage, hauteurEcran }) {
    return standalone === true && hauteurPage >= hauteurEcran - TOLERANCE_ARRONDI;
}

export function brancherHautEcran() {
    // navigator.standalone n'existe que sur iOS : aucun effet sur ordinateur et Android.
    if (navigator.standalone !== true) return;
    const mesurer = () => {
        const plein = couvreToutLEcran({ standalone: true, hauteurPage: window.innerHeight, hauteurEcran: window.screen.height });
        document.documentElement.toggleAttribute('data-plein-ecran', plein);
    };
    mesurer();
    window.addEventListener('resize', mesurer);
    window.addEventListener('pageshow', mesurer);
    // Appli déjà ouverte, ramenée au premier plan par une notification.
    document.addEventListener('visibilitychange', mesurer);
}
