import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

const source = await readFile(new URL('../../resources/js/lib/realtime.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } });
const realtime = { exports: {} };
vm.runInNewContext(outputText, { module: realtime, exports: realtime.exports });
const { createRealtimeSync, realtimeConfig, RELOAD_DELAY_MS } = realtime.exports;

function harness() {
    const state = { hidden: false, busy: false, reloads: 0, subscribed: [], stopped: [], timers: new Map(), next: 1 };
    const listeners = new Map();
    const sync = createRealtimeSync({
        subscribe(userId, onChange) {
            state.subscribed.push(userId);
            listeners.set(userId, onChange);
            return { stop: () => state.stopped.push(userId) };
        },
        reload: () => state.reloads++,
        isHidden: () => state.hidden,
        isBusy: () => state.busy,
        schedule(callback, delay) {
            const id = state.next++;
            state.timers.set(id, { callback, delay });
            return id;
        },
        cancel: (id) => state.timers.delete(id),
    });
    const signal = (userId) => listeners.get(userId)();
    const runTimers = () => {
        const due = [...state.timers.entries()];
        state.timers.clear();
        for (const [, { callback }] of due) callback();
    };
    return { sync, state, signal, runTimers };
}

test('several close signals give a single reload', () => {
    const { sync, state, signal, runTimers } = harness();
    sync.setUser(7);
    signal(7);
    signal(7);
    signal(7);
    assert.equal(state.timers.size, 1);
    assert.equal([...state.timers.values()][0].delay, RELOAD_DELAY_MS);
    runTimers();
    assert.equal(state.reloads, 1);
});

test('a hidden page reloads when it becomes visible again, not before', () => {
    const { sync, state, signal, runTimers } = harness();
    sync.setUser(7);
    state.hidden = true;
    signal(7);
    runTimers();
    assert.equal(state.reloads, 0);
    state.hidden = false;
    sync.resume();
    assert.equal(state.reloads, 1);
    sync.resume();
    assert.equal(state.reloads, 1);
});

test('an ongoing visit or form submission postpones the reload', () => {
    const { sync, state, signal, runTimers } = harness();
    sync.setUser(7);
    state.busy = true;
    signal(7);
    runTimers();
    assert.equal(state.reloads, 0);
    assert.equal(state.timers.size, 1);
    state.busy = false;
    runTimers();
    assert.equal(state.reloads, 1);
});

test('the channel follows the signed-in user and stops at logout', () => {
    const { sync, state, signal, runTimers } = harness();
    sync.setUser(7);
    sync.setUser(7);
    assert.deepEqual(state.subscribed, [7]);
    signal(7);
    sync.setUser(9);
    assert.deepEqual(state.stopped, [7]);
    assert.equal(state.timers.size, 0, 'a signal for the previous user is dropped');
    runTimers();
    assert.equal(state.reloads, 0);
    sync.setUser(null);
    assert.deepEqual(state.stopped, [7, 9]);
    assert.deepEqual(state.subscribed, [7, 9]);
});

test('configuration comes from the build, with the page address as fallback', () => {
    const page = { hostname: 'usk.example', protocol: 'https:' };
    assert.equal(realtimeConfig({}, page), null);
    assert.equal(realtimeConfig({ VITE_REVERB_APP_KEY: '  ' }, page), null);
    assert.deepEqual({ ...realtimeConfig({ VITE_REVERB_APP_KEY: 'k' }, page) }, { key: 'k', host: 'usk.example', port: 443, scheme: 'https' });
    assert.deepEqual(
        { ...realtimeConfig({ VITE_REVERB_APP_KEY: 'k', VITE_REVERB_HOST: 'ws.local', VITE_REVERB_PORT: '8080', VITE_REVERB_SCHEME: 'http' }, page) },
        { key: 'k', host: 'ws.local', port: 8080, scheme: 'http' },
    );
});
