import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import ts from 'typescript';
const source = await readFile(new URL('../../resources/js/lib/admissions.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ES2022, target: ts.ScriptTarget.ES2022 } });
const { admissionFaculties, formatAmount, publicFaculties, tuitionPlan } = await import(
    `data:text/javascript;base64,${Buffer.from(outputText).toString('base64')}`
);
const level = {
    id: 7,
    title: 'Santé publique 1',
    tuition: { national: { tranches_cents: [27000, 18500], total_cents: 45500, currency: 'USD' }, foreign: null },
    extras: [],
};
const admission = {
    year: '2026-2027',
    faculties: [
        { id: 3, name: 'Santé publique', description: null, levels: [level] },
        { id: 9, name: 'Agronomie', description: 'Terre', levels: [] },
    ],
};

test('Aucun montant n’est figé dans le code public', async () => {
    const page = await readFile(new URL('../../resources/js/pages/Admissionpage.tsx', import.meta.url), 'utf8');
    const simulator = await readFile(new URL('../../resources/js/components/section/admissions/FeeSimulator.tsx', import.meta.url), 'utf8');
    for (const content of [source, page, simulator]) {
        assert.doesNotMatch(content, /\d+\s*\$(?!\{)/);
        assert.doesNotMatch(content, /\b(tuition|extras|amount): *(\{ national: \{ first|\d)/);
    }
});
test('Les facultés et leurs niveaux viennent du serveur, enrichis par le texte éditorial', () => {
    const faculties = publicFaculties(admission);
    assert.deepEqual(
        faculties.map(({ id, name }) => [id, name]),
        [
            ['public-health', 'Santé publique'],
            ['faculty-9', 'Agronomie'],
        ],
    );
    assert.equal(faculties[0].image, admissionFaculties.find(({ id }) => id === 'public-health').image);
    assert.equal(faculties[1].description, 'Terre');
});
test('Une catégorie sans barème ne produit aucune estimation', () => {
    assert.equal(tuitionPlan(level, 'national').total_cents, 45500);
    assert.equal(tuitionPlan(level, 'international'), null);
    assert.equal(tuitionPlan(undefined, 'national'), null);
    assert.deepEqual(publicFaculties(undefined), []);
});
test('Les montants conservent leur devise', () => {
    assert.match(formatAmount(45550, 'USD'), /455,5.*\$/);
    assert.match(formatAmount(600000, 'CDF'), /CDF$/);
});
