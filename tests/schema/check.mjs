/**
 * Checks the exported JSON Schema with a real validator: it must be valid itself, accept every sample page and
 * refuse the invalid ones.
 *
 * Usage: composer schema && npm run test:schema
 */
import { readFileSync, readdirSync } from 'node:fs';
import Ajv2020 from 'ajv/dist/2020.js';

const root = new URL('../../', import.meta.url);
const read = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'));
const list = (path) => readdirSync(new URL(path, root)).filter((name) => name.endsWith('.json'));

// Strict mode also reports keywords that do not exist or have no effect.
const ajv = new Ajv2020({ strict: true, allErrors: true });
const validate = ajv.compile(read('dist/page.schema.json'));
const failures = [];
let checked = 0;

for (const name of list('tests/fixtures/pages/')) {
    checked++;
    if (!validate(read(`tests/fixtures/pages/${name}`))) {
        failures.push(`${name} should be accepted: ${ajv.errorsText(validate.errors)}`);
    }
}

for (const name of list('tests/fixtures/invalid-pages/')) {
    const { page, schemaRejects } = read(`tests/fixtures/invalid-pages/${name}`);
    checked++;
    if (validate(page) === schemaRejects) {
        failures.push(`${name} should be ${schemaRejects ? 'refused' : 'accepted, because only PHP can check it'}`);
    }
}

if (failures.length > 0 || checked === 0) {
    console.error(failures.join('\n') || 'No pages found');
    process.exit(1);
}

console.log(`The schema is correct for ${checked} pages`);
