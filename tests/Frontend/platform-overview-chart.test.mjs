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
vm.runInNewContext(outputText, { module: chart, exports: chart.exports, Intl, Date, Number, Math, Object, require });
const { OverviewChart, bucketLabel, chartState, isolated } = chart.exports;

const series = [
    { key: 'requests', label: 'Requêtes' },
    { key: 'errors', label: 'Erreurs 5xx' },
];
const keys = series.map((s) => s.key);
const render = (data) => renderToStaticMarkup(React.createElement(OverviewChart, { title: 'Requêtes servies', unit: 'day', data, series }));

test('an unreadable source says unavailable and draws nothing', () => {
    assert.equal(chartState(null, keys), 'unavailable');
    const html = render(null);
    assert.match(html, /Indisponible/);
    assert.doesNotMatch(html, /recharts/);
});

test('a period with only zeros says there is no data instead of a flat line', () => {
    const data = { buckets: ['2026-12-10', '2026-12-11'], series: { requests: [0, 0], errors: [0, 0] } };
    assert.equal(chartState(data, keys), 'empty');
    assert.match(render(data), /Aucune donnée sur la période/);
});

test('a period never measured is not shown as zero', () => {
    const data = { buckets: ['2026-12-10', '2026-12-11'], series: { requests: [null, null], errors: [null, null] } };
    assert.equal(chartState(data, keys), 'unmeasured');
    assert.match(render(data), /Aucune mesure sur la période/);
});

test('measured data draws the chart with totals in the legend and a data table', () => {
    const data = { buckets: ['2026-12-09', '2026-12-10', '2026-12-11'], series: { requests: [10, null, 30], errors: [1, null, 0] } };
    assert.equal(chartState(data, keys), 'chart');
    const html = render(data);
    assert.match(html, /recharts-responsive-container/);
    assert.match(html, /Requêtes <strong>40<\/strong>/);
    assert.match(html, /Erreurs 5xx <strong>1<\/strong>/);
    assert.match(html, /non mesuré/, 'la case non mesurée n’est pas un zéro');
    assert.match(html, /Voir les données/);
});

test('isolated measurements are detected so they get a visible point', () => {
    assert.equal(isolated([10, null, 30], 0), true);
    assert.equal(isolated([10, null, 30], 2), true);
    assert.equal(isolated([10, 20, null], 0), false);
    assert.equal(isolated([10, null, 30], 1), false);
});

test('bucket labels are readable in French', () => {
    assert.equal(bucketLabel('2026-12-11', 'day'), '11 déc.');
    assert.match(bucketLabel('2026-12-11 14:00', 'hour'), /^\d{2}:00$/);
    assert.equal(bucketLabel('n/a', 'day'), 'n/a');
});
