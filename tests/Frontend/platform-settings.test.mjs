import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

const source = await readFile(new URL('../../resources/js/pages/dashboard/platform/Settings.tsx', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX },
});
const module = { exports: {} };
const stub = (name) => (name === 'react/jsx-runtime' ? { jsx: () => null, jsxs: () => null, Fragment: 'fragment' } : {});
vm.runInNewContext(outputText, { module, exports: module.exports, require: stub, JSON, Number, Boolean, String, Set });
// Objets créés dans un autre contexte : comparés après sérialisation.
const plain = (value) => JSON.parse(JSON.stringify(value));
const parseField = (...args) => plain(module.exports.parseField(...args));
const { toField } = module.exports;

const setting = (type, min = null, max = null, unit = '') => ({ id: 'x', type, min, max, unit });

test('les nombres respectent les bornes du registre serveur', () => {
    const disk = setting('int', 50, 99, '%');
    assert.deepEqual(parseField(disk, '60'), { value: 60 });
    assert.deepEqual(parseField(disk, ' 85 '), { value: 85 });
    assert.equal(parseField(disk, '7.5').error, 'Nombre entier attendu.');
    assert.equal(parseField(disk, '120').error, 'Entre 50 et 99 %.');
    assert.equal(parseField(disk, '').error, 'Nombre attendu.');
    assert.deepEqual(parseField(setting('float', 0.5, 50, '%'), '2,5'), { value: 2.5 });
});

test('les listes d’adresses sont nettoyées et bornées', () => {
    const recipients = setting('emails', 0, 2);
    assert.deepEqual(parseField(recipients, 'A@usk.test\na@usk.test, b@usk.test'), { value: ['a@usk.test', 'b@usk.test'] });
    assert.deepEqual(parseField(recipients, ''), { value: [] });
    assert.match(parseField(recipients, 'pas-une-adresse').error, /Adresse invalide/);
    assert.equal(parseField(recipients, 'a@x.io b@x.io c@x.io').error, '2 adresses au plus.');
});

test('les valeurs serveur s’affichent dans les champs', () => {
    assert.equal(toField(setting('emails'), ['a@usk.test', 'b@usk.test']), 'a@usk.test\nb@usk.test');
    assert.equal(toField(setting('bool'), true), true);
    assert.equal(toField(setting('float'), 2.5), '2.5');
    assert.deepEqual(parseField(setting('bool'), false), { value: false });
});
