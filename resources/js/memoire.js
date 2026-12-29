import { envoyerFormulaire } from './fichiers';

/** Une ligne de la mémoire : son texte se charge à la première ouverture, et se modifie sur place. */
export function memoireEntree(url) {
    let chargee = false;

    return {
        ouverte: false,

        async basculer() {
            this.ouverte = !this.ouverte;
            if (!this.ouverte || chargee) return;
            try {
                const reponse = await fetch(url, { headers: { Accept: 'text/html' } });
                if (!reponse.ok) throw new Error();
                this.$refs.corps.innerHTML = await reponse.text();
                chargee = true;
            } catch {
                this.$refs.corps.innerHTML = '<p class="aide">Le texte n’a pas pu être chargé. Refermez la ligne et réessayez.</p>';
            }
        },

        async enregistrer(evenement) {
            const formulaire = evenement.target;
            if (!formulaire.matches('[data-sur-place]')) return;
            evenement.preventDefault();
            evenement.stopPropagation();
            const bouton = evenement.submitter;
            if (bouton) bouton.disabled = true;
            formulaire.querySelector('[role=alert]')?.remove();
            try {
                const reponse = await envoyerFormulaire(formulaire.getAttribute('action'), new FormData(formulaire));
                this.$refs.titre.textContent = reponse.titre;
                this.$refs.extrait.textContent = reponse.extrait;
                this.$refs.pause.hidden = reponse.actif;
                this.$refs.corps.innerHTML = reponse.html;
            } catch (erreur) {
                const message = document.createElement('p');
                message.className = 'text-sm text-alerte';
                message.setAttribute('role', 'alert');
                message.textContent = erreur.message;
                formulaire.append(message);
                if (bouton) bouton.disabled = false;
            }
        },
    };
}

/**
 * Recherche pendant la frappe : la page est demandée en arrière-plan et seule la
 * liste (sélecteur dans « data-recherche-vive ») est remplacée ; le champ garde la main.
 */
export function rechercheVive() {
    let minuteur = null;
    let demande = null;

    document.addEventListener('input', (evenement) => {
        const formulaire = evenement.target.closest?.('form[data-recherche-vive]');
        if (!formulaire || evenement.target.type !== 'search') return;
        clearTimeout(minuteur);
        minuteur = setTimeout(async () => {
            const parametres = new URLSearchParams([...new FormData(formulaire)].filter(([, valeur]) => typeof valeur === 'string' && valeur !== ''));
            const url = new URL(formulaire.action);
            url.search = parametres.toString();
            demande?.abort();
            demande = new AbortController();
            try {
                const reponse = await fetch(url, { headers: { Accept: 'text/html' }, signal: demande.signal });
                if (!reponse.ok) return;
                const page = new DOMParser().parseFromString(await reponse.text(), 'text/html');
                const nouvelle = page.querySelector(formulaire.dataset.rechercheVive);
                const liste = document.querySelector(formulaire.dataset.rechercheVive);
                if (!nouvelle || !liste) return;
                liste.replaceWith(document.importNode(nouvelle, true));
                window.history.replaceState(window.history.state, '', url);
            } catch {
                // Frappe suivante ou réseau coupé : la touche Entrée fait la même recherche.
            }
        }, 250);
    });
}
