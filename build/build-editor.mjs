/**
 * Compiles the editor for Joomla, and the files that visitors get with some elements, into dist/media, from where
 * build.php takes them.
 *
 * Usage: npm run build
 */
import { readdirSync, readFileSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { build } from 'esbuild';

const root = fileURLToPath(new URL('../', import.meta.url));
const target = `${root}dist/media`;

rmSync(target, { recursive: true, force: true });
mkdirSync(target, { recursive: true });

const common = {
    absWorkingDir: root,
    outdir: 'dist/media',
    bundle: true,
    minify: true,
    format: 'iife',
    // The licences are in licenses.txt.
    legalComments: 'none',
    logLevel: 'warning',
};

// Their names in dist/media are those that the element definitions ask for: gallery.ts becomes js/gallery.js.
await build({
    ...common,
    entryPoints: Object.fromEntries(
        readdirSync(`${root}packages/elements/assets`).map((file) => {
            const [name, extension] = file.split('.');

            return [`${extension === 'ts' ? 'js' : 'css'}/${name}`, `packages/elements/assets/${file}`];
        }),
    ),
    // Visitors may have older browsers than people who edit pages.
    target: ['es2020', 'chrome111', 'firefox113', 'safari16.4'],
});

await build({
    ...common,
    entryPoints: {
        'js/editor.min': 'joomla/editor/main.ts',
        'js/element-preview.min': 'joomla/editor/element-preview.ts',
        'js/article.min': 'joomla/editor/article.ts',
        'css/editor.min': 'packages/editor/src/editor.css',
    },
    target: ['es2022'],
    loader: { '.woff': 'dataurl', '.woff2': 'dataurl', '.ttf': 'dataurl', '.eot': 'dataurl', '.svg': 'dataurl' },
});

// Everything that is compiled into the editor, and the icons. GrapesJS brings copies of the others.
const packages = ['grapesjs', 'backbone', 'underscore', 'codemirror', 'bootstrap-icons'];
const licences = packages.map((name) => {
    const folder = `${root}node_modules/${name}`;
    const { version } = JSON.parse(readFileSync(`${folder}/package.json`, 'utf8'));

    return `${name} ${version}\n\n${readFileSync(`${folder}/LICENSE`, 'utf8').trim()}`;
});
const others = readFileSync(`${root}build/licenses-other.txt`, 'utf8').trim();
writeFileSync(`${target}/licenses.txt`, `${[...licences, others].join(`\n\n${'-'.repeat(80)}\n\n`)}\n`);

console.log('Built the editor in dist/media');
