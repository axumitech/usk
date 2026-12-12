import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import test from 'node:test';
import vm from 'node:vm';
import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';

const require = createRequire(import.meta.url);
const source = await readFile(new URL('../../resources/js/components/platform/OverviewChart.tsx', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, jsx: ts.JsxEmit.ReactJSX, target: ts.ScriptTarget.ES2022 },
});
const chart = { exports: {} };
vm.runInNewContext(outputText, { module: chart, exports: chart.exports, Intl, Date, Number, Math, require });
const { OverviewChart, bucketLabel } = chart.exports;

const series = [
    { key: 'requests', label: 'Requêtes' },
    { key: 'errors', label: 'Erreurs 5xx' },
];
const render = (data) => renderToStaticMarkup(React.createElement(OverviewChart, { title: 'Requêtes servies', unit: 'day', data, series }));

test('an unreadable source says unavailable and draws nothing', () => {
    const html = render(null);
    assert.match(html, /Indisponible/);
    assert.doesNotMatch(html, /<svg/);
});

test('a period with only zeros says there is no data instead of a flat line', () => {
    const html = render({ buckets: ['2026-12-10', '2026-12-11'], series: { requests: [0, 0], errors: [0, 0] } });
    assert.match(html, /Aucune donnée sur la période/);
    assert.doesNotMatch(html, /<svg/);
});

test('a period never measured is not shown as zero', () => {
    const html = render({ buckets: ['2026-12-10', '2026-12-11'], series: { requests: [null, null], errors: [null, null] } });
    assert.match(html, /Aucune mesure sur la période/);
});

test('gaps break the line, totals feed the legend and the table says not measured', () => {
    const html = render({ buckets: ['2026-12-09', '2026-12-10', '2026-12-11'], series: { requests: [10, null, 30], errors: [1, null, 0] } });
    const paths = [...html.matchAll(/<path d="([^"]*)"/g)].map((match) => match[1]);
    assert.equal(paths.length, 2);
    assert.equal((paths[0].match(/M/g) ?? []).length, 2, 'la case non mesurée ouvre un nouveau segment');
    assert.match(html, /Requêtes <strong>40<\/strong>/);
    assert.match(html, /Erreurs 5xx <strong>1<\/strong>/);
    assert.match(html, /non mesuré/);
    assert.match(html, /Voir les données/);
    assert.equal((html.match(/pf-chart__dot--0/g) ?? []).length, 2, 'chaque mesure isolée reçoit un point');
});

test('bucket labels are readable in French', () => {
    assert.equal(bucketLabel('2026-12-11', 'day'), '11 déc.');
    assert.match(bucketLabel('2026-12-11 14:00', 'hour'), /^\d{2}:00$/);
    assert.equal(bucketLabel('n/a', 'day'), 'n/a');
});
