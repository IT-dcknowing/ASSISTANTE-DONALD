import * as pdfjs from 'pdfjs-dist/legacy/build/pdf.mjs';
import Ouvrier from 'pdfjs-dist/legacy/build/pdf.worker.mjs?worker';

/** Au-delà, une page très agrandie dépasse la mémoire d'image des téléphones (pixels). */
const PIXELS_MAX = 12_000_000;

/**
 * Affiche un PDF page par page dans une zone qui défile. Tout se passe dans le
 * navigateur : le fichier vient de Donalde et ne part nulle part. Seules les
 * pages proches de l'écran sont dessinées.
 */
export async function montrerPdf(zone, defilante, adresse, zoom) {
    const programme = new Ouvrier();
    const ouvrier = new pdfjs.PDFWorker({ port: programme });
    // Programme non chargé (réseau coupé, mise à jour du site) : l'attente s'arrête au lieu de durer sans fin.
    const panne = new Promise((_, refuser) => programme.addEventListener('error', () => refuser(new Error('Lecteur de PDF indisponible')), { once: true }));
    const chargement = pdfjs.getDocument({ url: adresse, worker: ouvrier, enableXfa: false });
    let documentPdf;
    try {
        documentPdf = await Promise.race([chargement.promise, panne]);
    } catch (erreur) {
        chargement.destroy();
        ouvrier.destroy();
        throw erreur;
    }

    const cases = [];
    let detruit = false;

    async function dessiner(entree) {
        if (entree.rendu || detruit) return;
        const page = (entree.page ??= await documentPdf.getPage(entree.numero));
        if (detruit || !entree.visible || entree.rendu) return;
        const largeur = entree.boite.clientWidth;
        const echelle = largeur / page.getViewport({ scale: 1 }).width;
        const vue = page.getViewport({ scale: echelle });
        const densite = Math.min(window.devicePixelRatio || 1, 2, Math.sqrt(PIXELS_MAX / (vue.width * vue.height)));
        const toile = document.createElement('canvas');
        toile.width = Math.floor(vue.width * densite);
        toile.height = Math.floor(vue.height * densite);
        entree.rendu = page.render({ canvas: toile, viewport: vue, transform: densite === 1 ? null : [densite, 0, 0, densite, 0, 0] });
        try {
            await entree.rendu.promise;
            entree.boite.replaceChildren(toile);
        } catch {
            entree.rendu = null; // Dessin interrompu (zoom, page sortie de l'écran).
        }
    }

    function effacer(entree) {
        entree.rendu?.cancel();
        entree.rendu = null;
        entree.boite.replaceChildren();
    }

    const observateur = new IntersectionObserver((vues) => {
        vues.forEach((vue) => {
            const entree = cases[Number(vue.target.dataset.page) - 1];
            entree.visible = vue.isIntersecting;
            if (entree.visible) dessiner(entree);
            else effacer(entree);
        });
    }, { root: defilante, rootMargin: '900px 0px' });

    const premiere = await documentPdf.getPage(1);
    const format = premiere.getViewport({ scale: 1 });
    zone.replaceChildren();
    zone.style.width = `${zoom}%`;
    for (let numero = 1; numero <= documentPdf.numPages; numero++) {
        const boite = document.createElement('div');
        boite.className = 'pdf-page';
        boite.dataset.page = numero;
        boite.setAttribute('role', 'img');
        boite.setAttribute('aria-label', `Page ${numero} sur ${documentPdf.numPages}`);
        // Hauteur connue d'avance : le défilement ne saute pas pendant le dessin.
        boite.style.aspectRatio = `${format.width} / ${format.height}`;
        zone.append(boite);
        cases.push({ numero, boite, page: numero === 1 ? premiere : null, rendu: null, visible: false });
    }
    // Une page d'un autre format (paysage) prend sa vraie forme.
    (async () => {
        for (const entree of cases.slice(1, 300)) {
            if (detruit) return;
            entree.page ??= await documentPdf.getPage(entree.numero).catch(() => null);
            const vue = entree.page?.getViewport({ scale: 1 });
            if (vue && Math.abs(vue.width / vue.height - format.width / format.height) > 0.01) entree.boite.style.aspectRatio = `${vue.width} / ${vue.height}`;
        }
    })();
    cases.forEach((entree) => observateur.observe(entree.boite));

    let minuteur = null;
    let derniereLargeur = zone.clientWidth;
    const redessiner = () => cases.filter((entree) => entree.visible).forEach((entree) => {
        entree.rendu?.cancel();
        entree.rendu = null;
        dessiner(entree);
    });
    // Volet élargi, téléphone tourné ou zoom : même dessin, plus net.
    const largeur = new ResizeObserver(() => {
        if (Math.abs(zone.clientWidth - derniereLargeur) < 2) return;
        derniereLargeur = zone.clientWidth;
        clearTimeout(minuteur);
        minuteur = setTimeout(redessiner, 150);
    });
    largeur.observe(zone);

    return {
        pages: documentPdf.numPages,
        zoomer(valeur) {
            const position = defilante.scrollHeight > 0 ? defilante.scrollTop / defilante.scrollHeight : 0;
            zone.style.width = `${valeur}%`;
            defilante.scrollTop = position * defilante.scrollHeight;
        },
        detruire() {
            detruit = true;
            clearTimeout(minuteur);
            observateur.disconnect();
            largeur.disconnect();
            cases.forEach((entree) => entree.rendu?.cancel());
            zone.replaceChildren();
            chargement.destroy();
            ouvrier.destroy();
        },
    };
}
