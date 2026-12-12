import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

const source = await readFile(new URL('../../resources/js/components/platform/supportReadOnly.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } });
const module = { exports: {} };
vm.runInNewContext(outputText, { module, exports: module.exports, require: () => ({ default: {}, router: {} }), Set });
const { isWriteControl, allowedDuringReading } = module.exports;

test('les commandes de modification sont reconnues, accents et symboles ignorés', () => {
    for (const label of [
        'Nouveau programme',
        '+ Nouvelle faculté',
        'Modifier',
        'Supprimer le compte',
        'Enregistrer',
        'Créer une campagne',
        'Éditer',
        'Désactiver',
        'Valider l’inscription',
        'Mettre à jour',
        'Exporter (CSV)',
        'Télécharger',
        'Ouvrir un compte',
        'Réinitialiser le mot de passe',
        'Configurer le choix pour L1 Droit',
        'Ouvrir',
        'Fermer',
        'Facturer les inscriptions en attente',
        'Rattacher une offre',
    ]) {
        assert.equal(isWriteControl(label), true, label);
    }
});

test('la navigation et la consultation restent visibles', () => {
    for (const label of [
        'Ouvrir la fiche',
        'Filtrer',
        'Rechercher',
        'Effacer',
        'Établissement',
        'Facultés et départements',
        'Programmes et niveaux',
        'Étudiants',
        'Voir le détail',
        'Annuler',
        'Réinitialiser',
        'Ouvrir la fiche',
        'Afficher les options',
        '',
        null,
    ]) {
        assert.equal(isWriteControl(label), false, String(label));
    }
});

test('dans une fenêtre, « Fermer » seul la referme et reste visible', () => {
    assert.equal(isWriteControl('Fermer', null, true), false);
    assert.equal(isWriteControl('Ouvrir', null, true), false);
    assert.equal(isWriteControl('Supprimer', null, true), true);
});

test('les liens de création ou d’édition sont masqués quel que soit leur libellé', () => {
    assert.equal(isWriteControl('Programme', '/app/dashboard/admin/programs/create'), true);
    assert.equal(isWriteControl('', '/app/dashboard/admin/posts/12/edit?tab=1'), true);
    assert.equal(isWriteControl('Programme', '/app/dashboard/admin/programs/12'), false);
});

test('seules la fin de l’accès et la déconnexion restent permises en écriture', () => {
    assert.equal(allowedDuringReading('/app/dashboard/platform/support/3/end'), true);
    assert.equal(allowedDuringReading('http://127.0.0.1:8766/app/logout'), true);
    assert.equal(allowedDuringReading('/app/dashboard/admin/accounts'), false);
    assert.equal(allowedDuringReading('/app/dashboard/platform/support'), false);
});
