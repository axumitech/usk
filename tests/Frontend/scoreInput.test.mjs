import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';

const source = readFileSync(new URL('../../resources/js/lib/scoreInput.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } });
const { scoreError } = await import(`data:text/javascript,${encodeURIComponent(outputText)}`);

test('Une note vide, entière ou décimale dans le barème est acceptée', () => {
    assert.equal(scoreError('', 2000), null);
    assert.equal(scoreError('15', 2000), null);
    assert.equal(scoreError('12,5', 2000), null);
    assert.equal(scoreError('20.00', 2000), null);
});

test('Une note hors barème ou mal formée est signalée avant l’envoi', () => {
    assert.match(scoreError('20,5', 2000), /dépasser 20/);
    assert.match(scoreError('-1', 2000), /nombre/);
    assert.match(scoreError('12,345', 2000), /deux décimales/);
    assert.match(scoreError('abc', 2000), /nombre/);
});
