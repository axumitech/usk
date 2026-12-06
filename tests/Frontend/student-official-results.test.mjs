import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import test from 'node:test';
import vm from 'node:vm';
import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';
import uploadLimits from './support/upload-limits.mjs';

const require = createRequire(import.meta.url);
const source = await readFile(new URL('../../resources/js/components/student/OfficialResults.tsx', import.meta.url), 'utf8');
const module = { exports: {} };
let flash = {};
vm.runInNewContext(ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, jsx: ts.JsxEmit.ReactJSX, target: ts.ScriptTarget.ES2022 },
}).outputText, {
    module, exports: module.exports,
    route: (name, params) => `${name}?${new URLSearchParams(params)}`,
    require(name) {
        if (name === '@/lib/uploadLimits') return uploadLimits;
        if (name === '@/components/admin/toast') return { FlashToast: ({ when }) => (flash.success && (!when || when(flash.success)) ? React.createElement('output', { role: 'status' }, flash.success) : null), showToast: () => {} };
        if (name === '@inertiajs/react') return {
            Link: ({ children, ...props }) => React.createElement('a', props, children),
            usePage: () => ({ props: { flash } }),
            useForm: (data) => ({ data, errors: {}, processing: false, setData() {}, post() {}, reset() {}, clearErrors() {}, setError() {} }),
        };
        if (name === 'lucide-react') return new Proxy({}, { get: () => () => null });
        if (name === '@/lib/studentEnrollment') return { formatDate: (date) => date };
        if (name === '@/components/admin/Pagination') return { default: () => null };
        if (name === './StudentResultCelebration') return { default: (props) => React.createElement('div', { 'data-scene': 'celebration' }, props.achievementLabel) };
        if (name === './StudentResultEncouragement') return { default: (props) => React.createElement('div', { 'data-scene': 'encouragement', 'data-appeal': String(props.canAppeal) }) };
        if (name.endsWith('.css')) return {};
        return require(name);
    },
});

const renderResult = (unit, override = {}) => renderToStaticMarkup(React.createElement(module.exports.default, {
    academic: { id: 7, name: 'Étudiant', faculty: 'Sciences', level: 'L1', year: '2026-2027' },
    data: {
        items: { data: [] },
        selected: {
            reference: 'REF', context: { level: 'L1', year: '2026-2027', scale: 2000 },
            periods: { s1: { name: 'Premier semestre', grade: '12', units: [unit.id] } },
            units: [unit], appeals: [],
        },
        semesters: [{ number: 1, status: 'published', period_key: 's1', reference: 'REF', passed: false }],
        selected_semester: 1,
        ...override,
    },
}));
const unit = {
    id: 3, code: 'INF3', name: 'Informatique', grade: '12', credits: 600, earned_credits: 0, status: 'failed',
    items: [
        { id: 7, name: 'Algorithmique', grade: '16', credits: 300, coefficient: 1000, status: 'passed' },
        { id: 8, name: 'Bases de données', grade: '8', credits: 300, coefficient: 1000, status: 'failed' },
    ],
};

test('La grille explique pourquoi une UE composée est non validée malgré une moyenne supérieure à 10', () => {
    const html = renderResult({ ...unit, is_composite: true, requires_all_items: true });
    assert.match(html, /tous ses cours requis doivent être validés ou reconnus/);
    assert.match(html, /<tbody>.*UE composée.*1 \/ 2 cours requis validés ou reconnus.*>6<.*>12<.*Non validé.*Algorithmique.*Bases de données.*<\/tbody>/);
    assert.match(html, /Bilan du semestre.*Crédits à obtenir<\/dt><dd>6<\/dd>.*Crédits acquis<\/dt><dd>0<\/dd>.*UE à reprendre<\/dt><dd>1<\/dd>/);
});

test('La grille conserve une ancienne compensation sans présenter la nouvelle règle comme sa condition', () => {
    const html = renderResult({ ...unit, earned_credits: 600, status: 'compensated' });
    assert.match(html, /UE composée.*>6<.*Compensé/);
    assert.match(html, /Bilan du semestre.*Crédits acquis<\/dt><dd>6<\/dd>.*UE à reprendre<\/dt><dd>0<\/dd>.*UE compensées.*INF3 · Informatique/);
    assert.doesNotMatch(html, /cours requis/);
    const carried = renderResult({ ...unit, is_composite: true, earned_credits: 600, status: 'compensated', ordinary_acquisition_preserved: true });
    assert.match(carried, /Validation acquise lors d’une session précédente/);
});

test('Le recours reçu est annoncé avec sa référence, indépendamment du formulaire', () => {
    flash = { success: 'Recours enregistré · Référence 42' };
    try {
        assert.match(renderResult(unit), /role="status">Recours enregistré · Référence 42<\/output>/);
    } finally {
        flash = {};
    }
});

const firstSemester = { number: 1, status: 'published', period_key: 's1', reference: 'S1', passed: true };
const secondSemester = { number: 2, status: 'published', period_key: 's2', reference: 'S2', passed: true };
const firstResult = {
    reference: 'S1', context: { level: 'L1', year: '2026-2027', scale: 2000 },
    periods: { s1: { name: 'S1 publié', grade: '12,50', units: [unit.id] } },
    units: [unit], appeals: [], period_scope: 's1', can_download_documents: true,
};
const secondResult = {
    ...firstResult, reference: 'S2', period_scope: 's2', context: { ...firstResult.context, scale: 10000 },
    periods: { s2: { name: 'S2 publié', grade: '78', units: [unit.id] } },
    units: [{ ...unit, name: 'Réseaux', grade: '78', items: [] }],
};

test('Le deuxième semestre réunit les deux éditions dans l’ordre et propose un PDF unique', () => {
    const html = renderResult(unit, {
        selected: secondResult,
        semesters: [firstSemester, secondSemester],
        selected_semester: 2,
        first_semester_result: firstResult,
        annual_download: { reference: 'S2', kind: 'report', first_reference: 'S1' },
    });
    assert.match(html, /Résultats de l’année/);
    assert.match(html, /Revoir la célébration/);
    assert.match(html, /<h3>Premier semestre<\/h3>.*Algorithmique.*12,50 \/ 20.*<h3>Deuxième semestre<\/h3>.*Réseaux.*78 \/ 100/);
    assert.match(html, /Bilan annuel.*Crédits à obtenir<\/dt><dd>12<\/dd>.*UE à reprendre<\/dt><dd>2<\/dd>.*Moyenne annuelle<\/dt><dd>—<\/dd>/);
    assert.match(html, /href="dashboard\.student\.results\.document\?reference=S2&amp;kind=report&amp;academic=7&amp;semester=2&amp;first_official=S1">.*Télécharger les deux semestres \(PDF\)/);
});

test('Le premier semestre ne révèle pas les notes du deuxième même si l’édition annuelle les contient', () => {
    const selected = {
        ...firstResult, reference: 'ANNUEL', period_scope: null,
        periods: { ...firstResult.periods, s2: { ...secondResult.periods.s2, units: [9] } },
        units: [...firstResult.units, { ...secondResult.units[0], id: 9 }],
    };
    const semesters = [firstSemester, secondSemester].map((semester) => ({ ...semester, reference: selected.reference }));
    const html = renderResult(unit, { selected, semesters });
    assert.match(html, /<h3>Premier semestre<\/h3>.*Algorithmique/);
    assert.doesNotMatch(html, /<h3>Deuxième semestre|Réseaux|Télécharger les deux semestres/);

    const fullYear = renderResult(unit, {
        selected, semesters, selected_semester: 2,
        annual_download: { reference: 'ANNUEL', kind: 'report', first_reference: 'ANNUEL' },
    });
    assert.match(fullYear, /<h3>Premier semestre<\/h3>.*Algorithmique.*<h3>Deuxième semestre<\/h3>.*Réseaux/);
    assert.doesNotMatch(fullYear, /Bulletin PDF/);
});

test('Le deuxième semestre attend la publication du premier avant d’afficher le récapitulatif', () => {
    const html = renderResult(unit, {
        selected: secondResult,
        semesters: [{ ...firstSemester, status: 'awaiting_publication' }, secondSemester],
        selected_semester: 2,
    });
    assert.match(html, /Le premier semestre s’affichera ici dès sa publication/);
    assert.match(html, /<h3>Deuxième semestre<\/h3>.*Réseaux/);
    assert.doesNotMatch(html, /<h3>Premier semestre|Télécharger les deux semestres/);
});

test('Une édition annuelle publiée s’affiche sans annoncer des résultats indisponibles', () => {
    const html = renderResult(unit, {
        selected: {
            ...firstResult, reference: 'ANNUEL', period_scope: null, unmapped_period_keys: ['AN'],
            periods: { AN: { name: 'Année complète', grade: '15', units: [unit.id] } },
        },
        semesters: [
            { number: 1, status: 'in_progress', period_key: null, reference: null, passed: false, courses: [] },
            { number: 2, status: 'awaiting_publication', period_key: null, reference: null, passed: false, courses: [] },
        ],
        selected_semester: null,
    });
    assert.match(html, /Algorithmique/);
    assert.doesNotMatch(html, /Résultats pas encore disponibles|aria-label="Semestres"/);
});

const annualEdition = (outcome, extra = {}) => ({
    selected: {
        ...firstResult, reference: 'ANNUEL', period_scope: null, unmapped_period_keys: ['AN'], outcome, can_appeal: true, deadline: '2026-07-15',
        periods: { AN: { name: 'Année complète', grade: '15', units: [unit.id] } }, ...extra,
    },
    semesters: [
        { number: 1, status: 'in_progress', period_key: null, reference: null, passed: false, outcome: null, courses: [] },
        { number: 2, status: 'in_progress', period_key: null, reference: null, passed: false, outcome: null, courses: [] },
    ],
    selected_semester: null,
});

test('Une année validée par le jury lance la célébration de réussite', () => {
    const html = renderResult(unit, annualEdition('passed'));
    assert.match(html, /data-scene="celebration">Votre année est validée\./);
    assert.doesNotMatch(html, /data-scene="encouragement"/);
    assert.match(html, /Revoir la célébration/);
});

test('Un échec publié affiche l’encouragement et propose le recours', () => {
    const html = renderResult(unit, annualEdition('failed'));
    assert.match(html, /data-scene="encouragement" data-appeal="true"/);
    assert.doesNotMatch(html, /data-scene="celebration"/);
    assert.match(html, /Revoir le message d’encouragement/);
});

test('Un passage conditionnel ne déclenche ni célébration ni encouragement', () => {
    const html = renderResult(unit, annualEdition('conditional'));
    assert.doesNotMatch(html, /data-scene=/);
});

test('Un semestre publié non validé affiche aussi l’encouragement', () => {
    const html = renderResult(unit, { semesters: [{ number: 1, status: 'published', period_key: 's1', reference: 'REF', passed: false, outcome: 'failed' }] });
    assert.match(html, /data-scene="encouragement"/);
});
