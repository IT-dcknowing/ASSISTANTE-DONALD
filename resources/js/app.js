import { demarrerAlertes } from './alertes';
import Alpine from 'alpinejs';
import { EcouteContinue, ecouteEnCours, reconnaissanceDisponible, messageErreurMicro } from './voix';
import donaldeDiscussion from './discussion';
import listeDiscussions from './groupes';
import voletTaches from './volet';
import { lecteurDocuments, ouvrirLesFichiersADroite } from './lecteur';
import rangementDocuments from './documents';
import { memoireEntree, rechercheVive } from './memoire';
import { enregistreurReunion, reunionDirecte, reunionAttente } from './reunion';
import { travailSuivi } from './travail';
import { demarrerNavigation, fermetureAutomatique } from './navigation';
import { demanderConfirmation } from './confirmation';
import { suivreClavier } from './ecran';
import { preparerRetour } from './application';

window.Alpine = Alpine;
Alpine.store('reunion', enregistreurReunion());
Alpine.data('donaldeDiscussion', donaldeDiscussion);
Alpine.data('listeDiscussions', listeDiscussions);
Alpine.data('voletTaches', voletTaches);
Alpine.data('lecteurDocuments', lecteurDocuments);
Alpine.data('memoireEntree', memoireEntree);
Alpine.data('rangementDocuments', rangementDocuments);
Alpine.data('reunionDirecte', reunionDirecte);
Alpine.data('reunionAttente', reunionAttente);
Alpine.data('travailSuivi', travailSuivi);
Alpine.start();
suivreClavier();
preparerRetour();

// Confirmation intégrée avant suppression et envoi automatique des filtres (sans gestionnaire en ligne : compatible CSP).
// Enregistrée avant la navigation sans rechargement : un « Annuler » bloque aussi l'envoi en arrière-plan.
document.addEventListener('submit', async (evenement) => {
    const formulaire = evenement.target;
    const message = formulaire.dataset?.confirmer;
    if (!message || formulaire.dataset.confirme === 'oui') {
        if (formulaire.dataset?.confirme === 'oui') delete formulaire.dataset.confirme;
        return;
    }
    evenement.preventDefault();
    evenement.stopImmediatePropagation();
    if (await demanderConfirmation(message)) {
        formulaire.dataset.confirme = 'oui';
        formulaire.requestSubmit();
    }
});
document.addEventListener('change', (evenement) => {
    if (evenement.target.matches('[data-soumission-auto]')) {
        evenement.target.form?.requestSubmit();
    }
});

// Empêche le remplissage automatique du navigateur sur les écrans de clés/connexions.
document.addEventListener('focusin', (evenement) => {
    if (evenement.target.matches?.('[data-sans-autofill][readonly]')) {
        evenement.target.removeAttribute('readonly');
    }
});

// Fermeture automatique des messages flash.
fermetureAutomatique();

// Bouton « Dicter » des champs de saisie libre : le texte s'écrit en direct dans
// le champ, le bouton devient « Arrêter » jusqu'au second clic, et rien n'est
// envoyé sans que l'utilisateur valide le formulaire lui-même.
// Délégation : fonctionne aussi sur les pages chargées sans rechargement.
const dictees = new WeakMap();
const masquerDictees = () => {
    if (!reconnaissanceDisponible()) document.querySelectorAll('[data-dictee]').forEach((bouton) => (bouton.hidden = true));
};
masquerDictees();
document.addEventListener('donald:navigation', () => {
    masquerDictees();
    // Une dictée écrit dans un champ de la page quittée : elle s'arrête. L'écoute d'une réunion continue.
    const ecoute = ecouteEnCours();
    if (ecoute && !ecoute.prioritaire) ecoute.arreter();
});
document.addEventListener('click', (evenement) => {
    const bouton = evenement.target.closest?.('[data-dictee]');
    if (!bouton) return;
    evenement.preventDefault();
    const enCours = dictees.get(bouton);
    if (enCours) {
        enCours.arreter();
        return;
    }
    const champ = bouton.closest('form')?.querySelector('input[name="message"], textarea[name="message"], textarea[name="consigne"]');
    if (!champ) return;
    let avant = null;
    const joindre = (debut, suite) => [debut, suite].filter((t) => t && t.trim()).join(' ');
    const libelle = bouton.getAttribute('aria-label');
    const ecoute = new EcouteContinue({
        surFinal: (texte) => {
            champ.value = joindre(avant ?? champ.value, texte);
            avant = null;
        },
        surProvisoire: (provisoire) => {
            if (avant === null) avant = champ.value;
            champ.value = provisoire ? joindre(avant, provisoire) : avant;
            if (!provisoire) avant = null;
        },
        surEtat: (etat, code) => {
            if (etat === 'arret' || etat === 'erreur') {
                bouton.classList.remove('btn-or', 'micro-actif');
                bouton.setAttribute('aria-label', libelle);
                bouton.setAttribute('aria-pressed', 'false');
                dictees.delete(bouton);
                if (etat === 'erreur') {
                    champ.setCustomValidity(messageErreurMicro(code));
                    champ.reportValidity();
                    setTimeout(() => champ.setCustomValidity(''), 4000);
                }
                champ.focus();
            }
        },
    });
    dictees.set(bouton, ecoute);
    bouton.classList.add('btn-or', 'micro-actif');
    bouton.setAttribute('aria-label', 'Arrêter la dictée');
    bouton.setAttribute('aria-pressed', 'true');
    ecoute.demarrer();
});

// Un lien vers un fichier l'ouvre à droite, sur toutes les pages.
ouvrirLesFichiersADroite();
rechercheVive();

// Navigation sans rechargement (après les écouteurs ci-dessus).
demarrerNavigation();
demarrerAlertes();

// Application installable (PWA).
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}
