import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';

const source = readFileSync(new URL('../../resources/js/lib/assessmentParticipation.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } });
const { participantCaption } = await import(`data:text/javascript,${encodeURIComponent(outputText)}`);

test('Une évaluation ouverte annonce des copies remises, pas « 0 participant »', () => {
    const caption = participantCaption(0, { concerned: 24, frozen: false }, false);
    assert.equal(caption, '0 copie remise sur 24 étudiants concernés. Les étudiants sans copie apparaîtront à la clôture.');
    assert.doesNotMatch(caption, /participant/);
    assert.match(participantCaption(3, { concerned: 1, frozen: false }, false), /^3 copies remises sur 1 étudiant concerné\./);
});

test('Une épreuve en présentiel renvoie aux présences, et une liste close compte les participants', () => {
    assert.match(participantCaption(0, { concerned: 12, frozen: false }, false, 'in_person'), /12 étudiants concernés\. La liste est établie à la clôture/);
    assert.equal(participantCaption(24, { concerned: 24, frozen: true }, false), '24 participants dans la liste');
    assert.equal(participantCaption(1, null, false), '1 participant dans la liste');
    assert.equal(participantCaption(4, { concerned: 8, frozen: false }, true), '4 participants dans la liste');
});
