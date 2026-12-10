import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const worker = await readFile(new URL('../../resources/pwa/sw.js', import.meta.url), 'utf8');
const offline = await readFile(new URL('../../public/pwa/offline.html', import.meta.url), 'utf8');

function installation(body) {
    const handlers = new Map();
    const stored = [];
    vm.runInNewContext(worker, {
        VERSION: 'recette',
        self: { addEventListener: (name, handler) => handlers.set(name, handler) },
        caches: {
            open: async () => ({
                put: async (path, response) => stored.push({ path, body: await response.text() }),
            }),
        },
        fetch: async () => new Response(body, { headers: { 'Content-Type': 'text/html; charset=UTF-8' } }),
    });
    let installed;
    handlers.get('install')({ waitUntil: (result) => { installed = result; } });
    return { installed, stored };
}

test('Le Service Worker met en cache le document de secours', async () => {
    const { installed, stored } = installation(offline);
    await installed;
    assert.deepEqual(stored, [{ path: '/pwa/offline.html', body: offline }]);
});

test('Le Service Worker refuse une autre page HTML même si elle répond 200', async () => {
    const { installed, stored } = installation('<html><body>Accueil</body></html>');
    await assert.rejects(installed, /Offline page unavailable/);
    assert.deepEqual(stored, []);
});

const head = await readFile(new URL('../../resources/views/pwa-head.blade.php', import.meta.url), 'utf8');
// La balise porte un nonce CSP (`<script nonce="…">`) : on extrait le contenu après la fin de la balise ouvrante.
const scriptStart = head.indexOf('>', head.indexOf('<script')) + 1;
const launchScript = head.slice(scriptStart, head.indexOf('</script>', scriptStart));

function launchShell({ online }) {
    const listeners = new Map();
    const on = (name, handler) => listeners.set(name, [...(listeners.get(name) ?? []), handler]);
    const status = { textContent: 'Ouverture de votre espace…', after: (node) => (launch.button = node) };
    const launch = { dataset: {}, button: null, querySelector: () => launch.button && { remove: () => (launch.button = null) } };
    const elements = { 'usk-launch': launch, 'usk-launch-status': status };
    let reloaded = 0;
    const timers = [];
    vm.runInNewContext(launchScript, {
        localStorage: { getItem: () => null },
        matchMedia: () => ({ matches: false }),
        navigator: { onLine: online },
        location: { reload: () => reloaded++ },
        setTimeout: (handler) => timers.push(handler),
        window: { addEventListener: on },
        document: {
            documentElement: { setAttribute: () => {} },
            getElementById: (id) => elements[id] ?? null,
            addEventListener: on,
            createElement: () => ({ addEventListener(name, handler) { this.click = handler; } }),
        },
    });
    const fire = (name, event = {}) => (listeners.get(name) ?? []).forEach((handler) => handler(event));
    return { launch, status, fire, timers, reloads: () => reloaded, started: () => delete elements['usk-launch'] };
}

test('Hors connexion, l’écran de lancement explique la situation et propose de réessayer', () => {
    const shell = launchShell({ online: false });
    shell.fire('DOMContentLoaded');
    assert.equal(shell.launch.dataset.state, 'offline');
    assert.match(shell.status.textContent, /Pas de connexion/);
    assert.match(shell.status.textContent, /rechargera dès le retour de la connexion/);
    assert.equal(shell.launch.button.textContent, 'Réessayer');
    shell.launch.button.click();
    assert.equal(shell.reloads(), 1);
    shell.fire('online');
    assert.equal(shell.reloads(), 2, 'le retour de la connexion recharge l’espace');
});

test('Un chargement bloqué ne reste pas indéfiniment, et une application démarrée n’est pas rechargée', () => {
    const shell = launchShell({ online: true });
    shell.timers.forEach((handler) => handler());
    assert.equal(shell.launch.dataset.state, 'slow');
    assert.match(shell.status.textContent, /plus de temps que prévu/);

    const started = launchShell({ online: true });
    started.started();
    started.fire('online');
    started.timers.forEach((handler) => handler());
    assert.equal(started.reloads(), 0);
});
