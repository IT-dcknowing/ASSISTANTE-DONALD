/** Rythme d'écriture de la réflexion reçue (ms) et part écrite à chaque pas. */
const PAS = 33;
const PART = 1 / 28;
const MINIMUM = 3;

/**
 * Écrit à l'écran, en continu, une réflexion que la page reçoit par morceaux.
 * N'affiche que du texte déjà reçu et ne retient jamais la réponse. Sans
 * animation si l'appareil la refuse ou si l'onglet est caché.
 *
 * @param {(lignes: {type: string, texte: string}[]) => void} poser
 */
export const ecritureContinue = (poser) => {
    let cible = [];
    let montre = [];
    let minuteur = null;

    const arreter = () => {
        clearInterval(minuteur);
        minuteur = null;
    };
    const copier = () => montre.map((ligne) => ({ ...ligne }));

    const avancer = () => {
        const recu = cible.reduce((total, ligne) => total + ligne.texte.length, 0);
        const ecrit = montre.reduce((total, ligne) => total + ligne.texte.length, 0);
        let credit = Math.max(MINIMUM, Math.ceil((recu - ecrit) * PART));
        while (credit > 0) {
            const rang = Math.max(0, montre.length - 1);
            const ligne = montre[rang];
            const but = cible[rang];
            if (ligne && ligne.texte.length < but.texte.length) {
                const suite = but.texte.slice(ligne.texte.length, ligne.texte.length + credit);
                ligne.texte += suite;
                credit -= suite.length;
            } else if (montre.length < cible.length) {
                // Une action s'affiche d'un coup ; une pensée s'écrit.
                const suivante = cible[montre.length];
                montre.push({ type: suivante.type, texte: suivante.type === 'geste' ? suivante.texte : '' });
            } else {
                arreter();
                break;
            }
        }
        poser(copier());
    };

    return {
        vers(lignes, immediat = false) {
            cible = lignes;
            if (immediat || document.hidden || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                arreter();
                montre = lignes.map((ligne) => ({ ...ligne }));
                poser(copier());
                return;
            }
            // Une demande reprise à zéro raccourcit le fil : ce qui n'est plus vrai disparaît.
            const valables = montre.findIndex((ligne, rang) => !cible[rang] || cible[rang].type !== ligne.type || !cible[rang].texte.startsWith(ligne.texte));
            if (valables !== -1) montre = montre.slice(0, valables);
            if (!minuteur) minuteur = setInterval(avancer, PAS);
        },
        vider() {
            arreter();
            cible = [];
            montre = [];
            poser([]);
        },
    };
};

/** « J’ai réfléchi 12 s » : le bouton qui rouvre la réflexion d'une réponse. */
export const titreReflexion = (secondes) => {
    if (secondes < 3) return 'J’ai réfléchi un instant';
    if (secondes < 60) return `J’ai réfléchi ${secondes} s`;
    const reste = secondes % 60;
    return `J’ai réfléchi ${Math.floor(secondes / 60)} min${reste ? ` ${String(reste).padStart(2, '0')}` : ''}`;
};
