import Alert from '@/utils/sweetAlert';
import { router } from '@inertiajs/react';

/**
 * Lecture seule de l'accès d'assistance, côté interface.
 * Le serveur refuse déjà toute écriture ; ici, les commandes de modification sont masquées
 * et toute tentative restante est arrêtée avant l'envoi, avec un message clair.
 */

/** Premiers mots d'une commande qui modifie, crée, supprime, envoie ou exporte (accents ignorés). */
const WRITE_VERBS = new Set([
    'nouveau',
    'nouvelle',
    'ajouter',
    'creer',
    'modifier',
    'editer',
    'supprimer',
    'retirer',
    'enregistrer',
    'sauvegarder',
    'valider',
    'confirmer',
    'publier',
    'depublier',
    'archiver',
    'desarchiver',
    'restaurer',
    'activer',
    'desactiver',
    'reactiver',
    'suspendre',
    'importer',
    'televerser',
    'deposer',
    'approuver',
    'refuser',
    'rejeter',
    'revoquer',
    'envoyer',
    'renvoyer',
    'relancer',
    'generer',
    'regenerer',
    'cloturer',
    'rouvrir',
    'attribuer',
    'affecter',
    'designer',
    'lier',
    'delier',
    'dupliquer',
    'planifier',
    'programmer',
    'signer',
    'emettre',
    'delivrer',
    'deliberer',
    'inscrire',
    'desinscrire',
    'rembourser',
    'encaisser',
    'marquer',
    'demarrer',
    'lancer',
    'verrouiller',
    'deverrouiller',
    'transferer',
    'fusionner',
    'accepter',
    'corriger',
    'basculer',
    'exporter',
    'telecharger',
    'mettre',
    'configurer',
    'parametrer',
    'definir',
    'saisir',
    'soumettre',
    'ajuster',
    'repartir',
    'changer',
    'facturer',
    'rattacher',
    'detacher',
]);

/** Bascules d'état employées seules (« Ouvrir », « Fermer » une campagne) ; dans une fenêtre, « Fermer » la referme seulement. */
const BARE_TOGGLES = new Set(['ouvrir', 'fermer']);

/** Verbes qui ne modifient que suivis d'un complément : « Réinitialiser » seul vide des filtres, « Réinitialiser le mot de passe » écrit. */
const WITH_OBJECT = new Set(['reinitialiser']);

/** Formules de création qui commencent par un verbe de navigation (« Ouvrir un compte », mais pas « Ouvrir la fiche »). */
const CREATION = /^ouvrir (un|une) /;

const normalize = (text: string) =>
    text
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLowerCase()
        .replace(/^[^a-z]+/, '')
        .trim();

/** Vrai pour une commande de modification : libellé commençant par un verbe d'écriture, ou lien vers une page de création ou d'édition. */
export function isWriteControl(label: string | null | undefined, href?: string | null, inDialog = false): boolean {
    if (href && /\/(create|edit|new)(\/|\?|$)/.test(href)) return true;
    const text = normalize(label ?? '');
    const words = text.split(/[\s'’:,.(]+/).filter(Boolean);
    if (words.length === 0) return false;
    if (CREATION.test(text)) return true;
    if (WITH_OBJECT.has(words[0])) return words.length > 1;
    if (BARE_TOGGLES.has(words[0]) && words.length === 1) return !inDialog;
    return WRITE_VERBS.has(words[0]);
}

/** Écritures encore permises pendant l'accès : y mettre fin et se déconnecter. */
export function allowedDuringReading(url: string): boolean {
    const path = url.replace(/^[a-z]+:\/\/[^/]+/i, '').split('?')[0];
    return /\/app\/dashboard\/platform\/support\/\d+\/end$/.test(path) || path === '/app/logout';
}

const CONTROLS = 'button, a[href], [role="button"], input[type="submit"]';

function label(element: Element): string {
    return element.getAttribute('aria-label') || element.getAttribute('title') || element.textContent || (element as HTMLInputElement).value || '';
}

function mask(root: ParentNode) {
    root.querySelectorAll(CONTROLS).forEach((element) => {
        if (element.closest('[data-support-keep]')) return;
        if (isWriteControl(label(element), element.getAttribute('href'), element.closest('[role="dialog"]') !== null))
            element.setAttribute('data-support-hidden', '');
    });
}

/** Active la lecture seule sur l'écran courant ; renvoie la fonction qui la retire. */
export function startReadOnly(): () => void {
    const scope = () =>
        [document.querySelector('main'), ...document.querySelectorAll('[role="dialog"]')].filter((node): node is Element => node !== null);
    document.documentElement.setAttribute('data-support-reading', '');
    scope().forEach(mask);
    // Les écrans ajoutent des boutons au fil de la navigation (onglets, listes, fenêtres) : ils sont masqués dès leur apparition.
    const observer = new MutationObserver(() => scope().forEach(mask));
    observer.observe(document.body, { childList: true, subtree: true });
    const stop = router.on('before', (event) => {
        const visit = event.detail.visit;
        if (visit.method === 'get' || allowedDuringReading(visit.url.toString())) return;
        event.preventDefault();
        Alert.warning('Accès d’assistance en lecture seule : aucune modification n’est possible.', 'Lecture seule');
    });

    return () => {
        stop();
        observer.disconnect();
        document.documentElement.removeAttribute('data-support-reading');
        document.querySelectorAll('[data-support-hidden]').forEach((element) => element.removeAttribute('data-support-hidden'));
    };
}
