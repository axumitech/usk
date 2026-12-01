import assert from 'node:assert/strict';
import { test } from 'node:test';
import { decisionCode, emptyDecision, emptyDraft, fromConfiguration, hundredths, toConfiguration, weightTotals } from '../../resources/js/lib/resultRule.ts';

const items = [{ id: 7, title: 'Anatomie', level_id: 1 }];
const sources = [
    { id: 1, title: 'Interro A', ec: 7, session: 'ordinaire', audience: 'Groupe A' },
    { id: 2, title: 'Examen A', ec: 7, session: 'ordinaire', audience: 'Groupe A' },
    { id: 3, title: 'Examen B', ec: 7, session: 'ordinaire', audience: 'Groupe B' },
    { id: 4, title: 'TP commun', ec: 7, session: 'ordinaire', audience: null },
];

test('points and percentages are converted without floating error', () => {
    assert.equal(hundredths('10,5'), 1050);
    assert.equal(hundredths('0.29'), 29);
    assert.equal(hundredths('100'), 10000);
    for (const invalid of ['', 'abc', '-1', '1,234']) assert.equal(hundredths(invalid), null);
});

test('each group total adds the common assessments to its own', () => {
    assert.deepEqual(weightTotals(sources, { 1: '30', 2: '50', 3: '70', 4: '20' }), [
        { audience: 'Groupe A', total: 10000 },
        { audience: 'Groupe B', total: 9000 },
    ]);
    assert.deepEqual(weightTotals([sources[3]], { 4: '100' }), [{ audience: null, total: 10000 }]);
});

test('the regulation survives a round trip and hides what does not apply', () => {
    const draft = {
        ...emptyDraft(),
        ec_pass: '10',
        ue_pass: '10',
        quorum: '3',
        appeal_days: '7',
        period_pass: '12',
        weights: { 1: '30', 2: '70', 3: '100' },
        decisions: [
            { ...emptyDecision(), label: 'Admis·e', progression: 'next', minimum_credits: '60', retake: 'whole_year' },
            { ...emptyDecision(), label: 'Redouble', progression: 'same', retake: 'whole_year' },
        ],
    };
    const configuration = toConfiguration(draft, items, sources, null);
    assert.equal(configuration.scale, 2000);
    assert.ok(!('period_pass' in configuration) && !('base_rule_id' in configuration) && !('compensation_floor' in configuration));
    assert.deepEqual(configuration.items, { 7: { 1: 3000, 2: 7000, 3: 10000 } });
    assert.deepEqual(configuration.decisions, {
        'admis-e': { label: 'Admis·e', permits_incomplete: false, permits_eliminatory: false, progression: 'next', minimum_credits: 6000 },
        redouble: { label: 'Redouble', permits_incomplete: false, permits_eliminatory: false, progression: 'same', retake: 'whole_year' },
    });
    assert.deepEqual(toConfiguration(fromConfiguration(configuration), items, sources, null), configuration);
});

test('decision codes are stable, valid and unique', () => {
    assert.equal(decisionCode('Échec — 2ᵉ session', []), 'echec-2-session');
    assert.equal(decisionCode('Admis', ['admis']), 'admis-2');
    assert.match(decisionCode('***', []), /^[a-z][a-z0-9_-]*$/);
});
