import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import test from 'node:test';
import vm from 'node:vm';
import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const compile = async (path) =>
    ts.transpileModule(await readFile(new URL(path, import.meta.url), 'utf8'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS, jsx: ts.JsxEmit.ReactJSX, target: ts.ScriptTarget.ES2022 },
    }).outputText;
const load = (code, resolve = {}) => {
    const module = { exports: {} };
    vm.runInNewContext(code, { module, exports: module.exports, require: (name) => resolve[name] ?? require(name) });
    return module.exports;
};

const filter = load(await compile('../../resources/js/components/design/comboboxFilter.ts'));
const icons = new Proxy({}, { get: () => () => null });
const Combobox = load(await compile('../../resources/js/components/design/Combobox.tsx'), {
    './comboboxFilter': filter,
    'lucide-react': icons,
}).default;

const people = [
    { value: 1, label: 'Élodie Mbuyi', hint: 'Matricule 2026-001' },
    { value: 2, label: 'Jean Kabasele', hint: 'Matricule 2026-002' },
    { value: 3, label: 'Simon Kimbangu Diangienda', hint: 'Théologie' },
];

test('La recherche ignore la casse et les accents', () => {
    assert.deepEqual(filter.filterComboboxItems(people, 'ELODIE').visible.map((item) => item.value), [1]);
    assert.deepEqual(filter.filterComboboxItems(people, 'theologie').visible.map((item) => item.value), [3]);
    assert.deepEqual(filter.filterComboboxItems(people, 'élo').visible.map((item) => item.value), [1]);
});

test('Chaque mot saisi est cherché, dans n’importe quel ordre, y compris dans l’indication', () => {
    assert.deepEqual(filter.filterComboboxItems(people, 'kimbangu simon').visible.map((item) => item.value), [3]);
    assert.deepEqual(filter.filterComboboxItems(people, '2026-002').visible.map((item) => item.value), [2]);
    assert.equal(filter.filterComboboxItems(people, 'inconnu').visible.length, 0);
    assert.equal(filter.filterComboboxItems(people, '   ').visible.length, 3);
});

test('Une très longue liste n’affiche que 200 options et compte les autres', () => {
    const many = Array.from({ length: 1250 }, (_, index) => ({ value: index, label: `Étudiant ${index}` }));
    const all = filter.filterComboboxItems(many, '');
    assert.equal(all.visible.length, filter.MAX_VISIBLE_OPTIONS);
    assert.equal(all.hidden, 1050);
    const narrowed = filter.filterComboboxItems(many, 'etudiant 12');
    assert.ok(narrowed.visible.every((item) => item.label.includes('12')));
    assert.equal(narrowed.hidden, 0);
});

test('Le champ garde la valeur choisie, le nom de soumission et les attributs d’accessibilité', () => {
    const html = renderToStaticMarkup(
        React.createElement(Combobox, {
            items: people,
            value: 2,
            onChange: () => {},
            name: 'student_id',
            id: 'student',
            required: true,
            'aria-invalid': true,
            'aria-describedby': 'student-error',
        }),
    );
    assert.match(html, /role="combobox"/);
    assert.match(html, /<input type="hidden" name="student_id" value="2"\/>/);
    assert.doesNotMatch(html, /student_id\[/, 'la valeur est soumise telle quelle, pas comme un objet');
    assert.match(html, /aria-required="true"/);
    assert.match(html, /aria-invalid="true"/);
    assert.doesNotMatch(html, /Vider la sélection/, 'un champ obligatoire ne propose pas de vider la sélection');
});

test('Un champ facultatif peut être vidé ; une liste vide et un champ désactivé sont signalés', () => {
    const optional = renderToStaticMarkup(React.createElement(Combobox, { items: people, value: 1, onChange: () => {} }));
    assert.match(optional, /aria-label="Vider la sélection"/);

    const empty = renderToStaticMarkup(
        React.createElement(Combobox, { items: [], value: '', onChange: () => {}, emptyLabel: 'Aucun enseignant dans cette faculté.' }),
    );
    assert.match(empty, /placeholder="Aucun enseignant dans cette faculté\."/);

    const disabled = renderToStaticMarkup(React.createElement(Combobox, { items: people, value: 1, onChange: () => {}, disabled: true }));
    assert.match(disabled, /data-disabled="true"/);
    assert.match(disabled, /disabled=""/);
    assert.doesNotMatch(disabled, /Vider la sélection/);
});

test('Une modale reconnaît une liste ouverte pour qu’Échap ne ferme pas tout le formulaire', () => {
    const container = (selector) => ({ querySelector: (query) => (query === selector ? {} : null) });
    assert.equal(filter.hasOpenCombobox(container('[role="combobox"][aria-expanded="true"]')), true);
    assert.equal(filter.hasOpenCombobox(container('nothing')), false);
    assert.equal(filter.hasOpenCombobox(null), false);
});
