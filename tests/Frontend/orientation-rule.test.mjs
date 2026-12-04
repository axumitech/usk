import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ts from 'typescript';

const source = readFileSync(new URL('../../resources/js/lib/orientationRule.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } });
const { programOrientation, levelOrientation, institutionOrientationLabel } = await import(`data:text/javascript,${encodeURIComponent(outputText)}`);

test('Sans règle propre, le programme hérite de l’établissement et l’origine est affichée', () => {
    const rule = programOrientation({ department_choice_year: null }, { department_choice_year: 3 });
    assert.equal(rule.year, 3);
    assert.equal(rule.origin, 'institution');
    assert.match(rule.label, /3ᵉ année/);
    assert.match(rule.originLabel, /Hérité de l’établissement/);
});

test('La règle du programme prévaut, y compris « aucune orientation »', () => {
    assert.equal(programOrientation({ department_choice_year: 2 }, { department_choice_year: 3 }).year, 2);
    const none = programOrientation({ department_choice_year: 0 }, { department_choice_year: 3 });
    assert.equal(none.year, null);
    assert.equal(none.origin, 'program');
});

test('Un programme d’un seul département n’ouvre pas de choix sans décision explicite', () => {
    const rule = programOrientation({ department_choice_year: null, academic_department_id: 4 }, { department_choice_year: 3 });
    assert.equal(rule.year, null);
    assert.equal(rule.origin, 'department');
    assert.equal(programOrientation({ department_choice_year: 3, academic_department_id: 4 }, null).year, 3);
});

test('Sans établissement configuré, la L3 s’applique par défaut', () => {
    const rule = programOrientation({}, null);
    assert.equal(rule.year, 3);
    assert.equal(rule.origin, 'default');
    assert.match(institutionOrientationLabel(null), /3ᵉ année.*défaut/);
    assert.match(institutionOrientationLabel({ department_choice_year: null }), /Aucun choix/);
});

test('La décision d’un niveau prévaut ; sinon la position du niveau est comparée à l’année requise', () => {
    const institution = { department_choice_year: 3 };
    assert.equal(levelOrientation({}, 3, {}, institution).open, true);
    assert.equal(levelOrientation({}, 2, {}, institution).open, false);
    assert.equal(levelOrientation({}, null, {}, institution).open, false);
    const forced = levelOrientation({ student_department_choice_overridden: true, student_department_choice_enabled: true }, 1, {}, institution);
    assert.deepEqual([forced.open, forced.origin], [true, 'level']);
    const closed = levelOrientation({ student_department_choice_overridden: true, student_department_choice_enabled: false }, 4, {}, institution);
    assert.equal(closed.open, false);
});
