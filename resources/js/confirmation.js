/**
 * Boîte de confirmation intégrée à l'application (remplace window.confirm
 * du navigateur). Renvoie une promesse résolue à true ou false.
 */
export function demanderConfirmation(message, { confirmer = 'Confirmer', annuler = 'Annuler' } = {}) {
    return new Promise((resolve) => {
        const boite = document.createElement('div');
        boite.className = 'fixed inset-0 z-[80] bg-black/50 backdrop-blur-[2px] flex items-center justify-center p-4';
        boite.setAttribute('role', 'dialog');
        boite.setAttribute('aria-modal', 'true');

        const carte = document.createElement('div');
        carte.className = 'bg-white border border-trait rounded-2xl shadow-xl max-w-md w-full p-6 flex flex-col gap-5';

        const texte = document.createElement('p');
        texte.className = 'text-base font-medium text-black m-0 leading-relaxed';
        texte.textContent = message;

        const actions = document.createElement('div');
        actions.className = 'flex items-center justify-end gap-2';

        const btnAnnuler = document.createElement('button');
        btnAnnuler.type = 'button';
        btnAnnuler.className = 'btn btn-blanc btn-sm';
        btnAnnuler.textContent = annuler;

        const btnConfirmer = document.createElement('button');
        btnConfirmer.type = 'button';
        btnConfirmer.className = 'btn btn-noir btn-sm';
        btnConfirmer.textContent = confirmer;

        const precedent = document.activeElement;
        const fermer = (resultat) => {
            document.removeEventListener('keydown', surTouche);
            boite.remove();
            if (precedent instanceof HTMLElement) precedent.focus();
            resolve(resultat);
        };

        const surTouche = (evenement) => {
            if (evenement.key === 'Escape') {
                evenement.preventDefault();
                fermer(false);
            }
        };

        btnAnnuler.addEventListener('click', () => fermer(false));
        btnConfirmer.addEventListener('click', () => fermer(true));
        boite.addEventListener('click', (evenement) => {
            if (evenement.target === boite) fermer(false);
        });
        document.addEventListener('keydown', surTouche);

        actions.append(btnAnnuler, btnConfirmer);
        carte.append(texte, actions);
        boite.append(carte);
        document.body.append(boite);
        btnConfirmer.focus();
    });
}
