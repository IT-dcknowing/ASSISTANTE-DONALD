import { envoyerFormulaire } from './fichiers';
import { naviguer } from './navigation';

/** Gestion des documents : déplacer d'un glisser-déposer, ou par la fenêtre « Déplacer » (téléphone, clavier). */
export default function rangementDocuments(url) {
    let pris = null;

    return {
        choisi: null,

        choisir(id, nom) {
            this.choisi = { id, nom };
            this.$refs.deplacement.showModal();
        },

        prendre(evenement) {
            const ligne = evenement.target.closest?.('[data-document]');
            if (!ligne) return;
            pris = ligne.dataset.document;
            evenement.dataTransfer.effectAllowed = 'move';
            evenement.dataTransfer.setData('text/plain', ligne.querySelector('.document-nom')?.textContent ?? '');
            this.$root.classList.add('rangement-en-cours');
        },

        survoler(evenement) {
            const cible = pris && evenement.target.closest?.('[data-cible]');
            if (!cible) return;
            evenement.preventDefault();
            evenement.dataTransfer.dropEffect = 'move';
            cible.classList.add('cible');
        },

        quitter(evenement) {
            const cible = evenement.target.closest?.('[data-cible]');
            if (cible && !cible.contains(evenement.relatedTarget)) cible.classList.remove('cible');
        },

        async lacher(evenement) {
            const cible = pris && evenement.target.closest?.('[data-cible]');
            if (!cible) return;
            evenement.preventDefault();
            const corps = new FormData();
            corps.append('documents[]', pris);
            corps.append('cible', cible.dataset.cible);
            this.terminer();
            try {
                annoncer((await envoyerFormulaire(url, corps)).message);
                naviguer(window.location.href, { historique: 'remplacer', defilement: window.scrollY });
            } catch (erreur) {
                annoncer(erreur.message, false);
            }
        },

        terminer() {
            pris = null;
            this.$root.classList.remove('rangement-en-cours');
            this.$root.querySelectorAll('.cible').forEach((cible) => cible.classList.remove('cible'));
        },
    };
}

function annoncer(texte, ok = true) {
    const message = document.createElement('div');
    message.className = `toast ${ok ? 't-ok' : 't-alerte'}`;
    message.textContent = texte;
    // Hors de la zone que la navigation remplace, pour rester lisible pendant que la liste se met à jour.
    const boite = document.createElement('div');
    boite.className = 'fixed right-4 bottom-24 md:bottom-4 z-[70] w-[min(380px,calc(100%-32px))]';
    boite.setAttribute('role', 'status');
    boite.append(message);
    document.body.append(boite);
    setTimeout(() => boite.remove(), 5000);
}
