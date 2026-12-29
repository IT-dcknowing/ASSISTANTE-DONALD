/**
 * Fichiers de la discussion : description affichée (icône, nom, taille), contrôle
 * avant l'envoi et envoi avec progression.
 */
const FAMILLES = {
    pdf: ['pdf'],
    image: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'svg'],
    tableur: ['xlsx', 'xls', 'xlsm', 'xlsb', 'ods', 'csv', 'tsv'],
    document: ['docx', 'doc', 'odt', 'rtf'],
    presentation: ['pptx', 'ppt', 'odp'],
    texte: ['txt', 'md', 'log', 'json', 'xml', 'html', 'htm'],
    audio: ['mp3', 'm4a', 'wav', 'ogg', 'oga', 'opus', 'aac', 'flac', 'amr', 'weba'],
    video: ['mp4', 'mov', 'webm', 'mkv', 'avi', '3gp', 'm4v'],
    archive: ['zip', 'rar', '7z', 'tar', 'gz'],
    courriel: ['eml', 'msg'],
};

/** Images que le navigateur sait montrer en miniature. */
const MINIATURES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

export function tailleAffichee(octets) {
    if (octets >= 1048576) return `${(octets / 1048576).toFixed(1).replace('.', ',')} Mo`;
    if (octets >= 1024) return `${Math.round(octets / 1024)} Ko`;
    return `${octets} o`;
}

/** Ce que la carte du fichier affiche ; « fichier » garde le fichier lui-même jusqu'à l'envoi. */
export function decrire(fichier) {
    const extension = fichier.name.includes('.') ? fichier.name.split('.').pop().toLowerCase() : '';
    const famille = Object.keys(FAMILLES).find((nom) => FAMILLES[nom].includes(extension))
        ?? (/^(image|audio|video)\//.exec(fichier.type)?.[1] || 'autre');
    return {
        nom: fichier.name,
        famille,
        extension: extension.toUpperCase() || 'FICHIER',
        taille: tailleAffichee(fichier.size),
        probleme: null,
        url: null,
        apercu: MINIATURES.includes(fichier.type) ? URL.createObjectURL(fichier) : null,
        vue: null, // S'ouvre à droite une fois envoyé.
        fichier,
    };
}

export function oublier(description) {
    if (description.fichier && description.apercu) URL.revokeObjectURL(description.apercu);
}

/** Range les fichiers choisis selon les limites du serveur ; renvoie aussi le message à afficher. */
export function trier(actuels, ajouts, limites) {
    const gardes = [...actuels];
    let erreur = '';
    let total = actuels.reduce((somme, f) => somme + f.fichier.size, 0);
    for (const fichier of ajouts) {
        if (gardes.length >= limites.nombre) {
            erreur = `${limites.nombre} fichiers au plus par message.`;
        } else if (fichier.size > limites.fichier_ko * 1024) {
            erreur = `« ${fichier.name} » est trop lourd : ${tailleAffichee(limites.fichier_ko * 1024)} au plus par fichier.`;
        } else if (total + fichier.size > limites.total_ko * 1024) {
            erreur = `Ces fichiers sont trop lourds ensemble : ${tailleAffichee(limites.total_ko * 1024)} au plus par message.`;
        } else if (fichier.size === 0) {
            erreur = `« ${fichier.name} » est vide.`;
        } else {
            total += fichier.size;
            gardes.push(decrire(fichier));
        }
    }
    return { fichiers: gardes, erreur };
}

/** Envoi d'un formulaire avec progression (fetch ne la donne pas). */
export function envoyerFormulaire(url, corps, surProgression = () => {}) {
    return new Promise((resoudre, rejeter) => {
        const requete = new XMLHttpRequest();
        requete.open('POST', url);
        requete.responseType = 'json';
        requete.setRequestHeader('Accept', 'application/json');
        requete.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]').content);
        requete.upload.addEventListener('progress', (e) => e.lengthComputable && surProgression(Math.round((e.loaded / e.total) * 100)));
        requete.addEventListener('load', () => {
            if (requete.status >= 200 && requete.status < 300 && requete.response) {
                resoudre(requete.response);
                return;
            }
            const parCode = {
                413: 'Ces fichiers sont trop lourds pour le serveur.',
                419: 'Votre session a expiré : rechargez la page puis renvoyez.',
                401: 'Votre session a expiré : reconnectez-vous.',
                429: 'Trop de messages en peu de temps : attendez une minute.',
            };
            const premiere = Object.values(requete.response?.errors ?? {})[0]?.[0];
            rejeter(new Error(parCode[requete.status] ?? premiere ?? (requete.status === 409 ? requete.response?.message : null) ?? 'Le serveur n’a pas accepté l’envoi.'));
        });
        requete.addEventListener('error', () => rejeter(new Error('Connexion perdue pendant l’envoi.')));
        requete.send(corps);
    });
}
