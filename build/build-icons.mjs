/**
 * Makes the file with the icons that pages can use, from the list in build/icons.txt and the package bootstrap-icons.
 * The result is part of the repository, so this is only needed after a change of the list or an update of the package.
 *
 * Usage: npm run icons
 */
import { readFileSync, writeFileSync } from 'node:fs';

const root = new URL('../', import.meta.url);
const target = new URL('packages/elements/resources/icons.json', root);
const icons = {};

/** A circle or an ellipse as a path, so that there is only one kind of shape. */
function round(cx, cy, rx, ry) {
    return `M${cx - rx} ${cy}a${rx} ${ry} 0 1 0 ${2 * rx} 0a${rx} ${ry} 0 1 0 ${-2 * rx} 0`;
}

function pathOf(tag, attributes) {
    switch (tag) {
        case 'path':
            return attributes.d;
        case 'circle':
            return round(+attributes.cx, +attributes.cy, +attributes.r, +attributes.r);
        case 'ellipse':
            return round(+attributes.cx, +attributes.cy, +attributes.rx, +attributes.ry);
        default:
            throw new Error(`There is no rule for the tag ${tag}`);
    }
}

for (const line of readFileSync(new URL('build/icons.txt', root), 'utf8').split('\n')) {
    if (line === '' || line.startsWith('#')) {
        continue;
    }

    const [name, title, words] = line.split('|').map((part) => part.trim());
    const svg = readFileSync(new URL(`node_modules/bootstrap-icons/icons/${name}.svg`, root), 'utf8');

    if (!svg.includes('viewBox="0 0 16 16"') || name in icons || !title || words === undefined) {
        throw new Error(`${name} cannot be used`);
    }

    const shapes = [...svg.replace(/^<svg[^>]*>|<\/svg>\s*$/g, '').matchAll(/<(\w+)\s([^>]*?)\/?>/g)];

    icons[name] = {
        title,
        words,
        paths: shapes.map(([, tag, text]) => {
            const attributes = Object.fromEntries(
                [...text.matchAll(/([\w-]+)="([^"]*)"/g)].map(([, key, value]) => [key, value]),
            );
            const others = Object.keys(attributes).filter(
                (key) => !['d', 'cx', 'cy', 'r', 'rx', 'ry', 'fill-rule'].includes(key),
            );
            const d = pathOf(tag, attributes);

            if (others.length > 0 || !/^[MmLlHhVvCcSsQqTtAaZz0-9 .,-]+$/.test(d)) {
                throw new Error(`${name} has something that there is no rule for: ${others.join(', ')}`);
            }

            return attributes['fill-rule'] === 'evenodd' ? { d, evenodd: true } : { d };
        }),
    };
}

writeFileSync(target, `${JSON.stringify(icons, null, 4)}\n`);
console.log(`Wrote ${Object.keys(icons).length} icons`);
