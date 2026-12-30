/**
 * Compiles the editor for Joomla into dist/media, from where build.php takes it.
 *
 * Usage: npm run build
 */
import { readFileSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { build } from 'esbuild';

const root = fileURLToPath(new URL('../', import.meta.url));
const target = `${root}dist/media`;

rmSync(target, { recursive: true, force: true });
mkdirSync(target, { recursive: true });

await build({
    absWorkingDir: root,
    entryPoints: {
        'js/editor.min': 'joomla/editor/main.ts',
        'js/element-preview.min': 'joomla/editor/element-preview.ts',
        'css/editor.min': 'packages/editor/src/editor.css',
    },
    outdir: 'dist/media',
    bundle: true,
    minify: true,
    target: ['es2022'],
    format: 'iife',
    loader: { '.woff': 'dataurl', '.woff2': 'dataurl', '.ttf': 'dataurl', '.eot': 'dataurl', '.svg': 'dataurl' },
    // Their licences are in licenses.txt.
    legalComments: 'none',
    logLevel: 'warning',
});

// Everything that is compiled into the editor. GrapesJS brings copies of the others.
const packages = ['grapesjs', 'backbone', 'underscore', 'codemirror'];
const licences = packages.map((name) => {
    const folder = `${root}node_modules/${name}`;
    const { version } = JSON.parse(readFileSync(`${folder}/package.json`, 'utf8'));

    return `${name} ${version}\n\n${readFileSync(`${folder}/LICENSE`, 'utf8').trim()}`;
});
const others = readFileSync(`${root}build/licenses-other.txt`, 'utf8').trim();
writeFileSync(`${target}/licenses.txt`, `${[...licences, others].join(`\n\n${'-'.repeat(80)}\n\n`)}\n`);

console.log('Built the editor in dist/media');
