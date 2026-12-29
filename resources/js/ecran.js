/**
 * Clavier du téléphone : signale son ouverture à la feuille de style.
 *
 * - classe « clavier-ouvert » sur <html> : la barre d'onglets s'efface ;
 * - variable --clavier : hauteur cachée par le clavier quand le navigateur ne
 *   réduit pas la page lui-même (iPhone). Elle vaut 0 quand la page est déjà
 *   réduite (Chrome Android, application Android).
 */

/** En dessous, c'est la barre d'adresse qui se replie, pas un clavier (px). */
const HAUTEUR_CLAVIER_MIN = 120;

const CHAMPS_TEXTE = 'textarea, select, [contenteditable="true"], input:not([type="checkbox"], [type="radio"], [type="button"], [type="submit"], [type="file"], [type="range"])';

/** Plus grande hauteur visible connue, par largeur (la rotation change les deux). */
const hauteursPleines = new Map();

function mesurer() {
    const racine = document.documentElement;
    const vue = window.visualViewport;
    if (vue && vue.scale > 1.01) return; // Page agrandie au doigt : rien à déduire.

    const page = window.innerHeight;
    const visible = vue ? Math.min(vue.height, page) : page;
    const pleine = Math.max(hauteursPleines.get(window.innerWidth) ?? 0, visible);
    hauteursPleines.set(window.innerWidth, pleine);

    // Une fois ouvert, seul le retour de la hauteur le referme : toucher « Envoyer » retire le focus du champ,
    // et l'écran ne doit pas bouger sous le doigt.
    const ouvert = pleine - visible > HAUTEUR_CLAVIER_MIN
        && (racine.classList.contains('clavier-ouvert') || Boolean(document.activeElement?.matches(CHAMPS_TEXTE)));
    const cachee = ouvert && vue ? Math.max(0, Math.round(page - vue.height - vue.offsetTop)) : 0;

    racine.classList.toggle('clavier-ouvert', ouvert);
    racine.style.setProperty('--clavier', `${cachee}px`);
}

export function suivreClavier() {
    mesurer();
    window.addEventListener('resize', mesurer);
    window.visualViewport?.addEventListener('resize', mesurer);
    window.visualViewport?.addEventListener('scroll', mesurer);
}
