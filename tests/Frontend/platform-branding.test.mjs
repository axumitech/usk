import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

const load = async (path, require = () => ({})) => {
    const source = await readFile(new URL(`../../resources/js/${path}`, import.meta.url), 'utf8');
    const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } });
    const module = { exports: {} };
    vm.runInNewContext(outputText, { module, exports: module.exports, Math, require });
    return module.exports;
};

const { contrastRatio, isHexColor } = await load('lib/contrast.ts');

test('contrast ratios match the server check (WCAG 2)', () => {
    // Valeurs calculées par App\Modules\Platform\Application\Branding\Contrast.
    assert.equal(contrastRatio('#073e32', '#ffffff').toFixed(2), '12.04');
    assert.equal(contrastRatio('#b59444', '#ffffff').toFixed(2), '2.88');
    assert.equal(contrastRatio('#e6c470', '#062c25').toFixed(2), '8.96');
    assert.equal(contrastRatio('#ffffff', '#ffffff'), 1);
    assert.equal(contrastRatio('#000000', '#ffffff').toFixed(0), '21');
});

test('only #rrggbb colors are accepted', () => {
    assert.equal(isHexColor('#1D4E89'), true);
    assert.equal(isHexColor('red'), false);
    assert.equal(isHexColor('#fff'), false);
    assert.equal(isHexColor('#1d4e89;}body{'), false);
});

test('the institution identity comes from the shared branding prop, public settings first', async () => {
    let props = {};
    const { useInstitution } = await load('lib/useInstitution.ts', (name) => (name === '@inertiajs/react' ? { usePage: () => ({ props }) } : {}));
    props = { branding: { name: 'Université Simon Kimbangu', motto: 'Savoir · Servir', logo: '/assets/usk/logo.png', phone: '1', email: 'a@b.c', address: 'Kinshasa' } };
    assert.equal(useInstitution().motto, 'Savoir · Servir');
    props = { ...props, publicSettings: { identity: { phone: '+243 000' } } };
    assert.equal(useInstitution().phone, '+243 000');
    props = {};
    assert.equal(useInstitution().logo, '/assets/usk/logo.png', 'sans prop, le logo reste affiché');
});
