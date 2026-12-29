/**
 * Application Android : son bouton Retour referme d'abord ce qui est ouvert
 * par-dessus la page (document, menu, boîte de dialogue), puis revient en
 * arrière. L'application appelle cette fonction et regarde sa réponse.
 */
function visible(element) {
    const cadre = element.getBoundingClientRect();
    return element.checkVisibility?.({ visibilityProperty: true }) !== false && cadre.width > 0 && cadre.right > 0 && cadre.left < window.innerWidth;
}

/** @returns {boolean} vrai si quelque chose a été refermé */
export function refermer() {
    const boite = [...document.querySelectorAll('dialog[open]')].pop();
    if (boite) {
        boite.close();
        return true;
    }
    // Boîte de confirmation : « Annuler » est toujours le premier bouton.
    const annuler = document.querySelector('[role="dialog"][aria-modal="true"] button');
    const bouton = annuler ?? [...document.querySelectorAll('[data-fermer], button[aria-label^="Fermer"]')].filter(visible).pop();
    bouton?.click();
    return Boolean(bouton);
}

export function preparerRetour() {
    window.donaldeRetour = refermer;
}
