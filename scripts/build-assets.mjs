import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import postcss from 'postcss';
import tailwindcss from 'tailwindcss';
import autoprefixer from 'autoprefixer';

const root = process.cwd();
const buildDir = path.join(root, 'public', 'build');
const assetsDir = path.join(buildDir, 'assets');
fs.mkdirSync(assetsDir, { recursive: true });

const cssInput = fs.readFileSync(path.join(root, 'resources/css/app.css'), 'utf8');
const cssResult = await postcss([
    tailwindcss(path.join(root, 'tailwind.config.js')),
    autoprefixer(),
]).process(cssInput, {
    from: path.join(root, 'resources/css/app.css'),
    to: path.join(assetsDir, 'app.css'),
});

const cssHash = crypto.createHash('sha256').update(cssResult.css).digest('hex').slice(0, 8);
const cssFile = `app-${cssHash}.css`;
fs.writeFileSync(path.join(assetsDir, cssFile), cssResult.css, 'utf8');

const jsInput = fs.readFileSync(path.join(root, 'resources/js/app.js'), 'utf8');
const jsHash = crypto.createHash('sha256').update(jsInput).digest('hex').slice(0, 8);
const jsFile = `app-${jsHash}.js`;
fs.writeFileSync(path.join(assetsDir, jsFile), jsInput, 'utf8');

const manifest = {
    'resources/css/app.css': {
        file: `assets/${cssFile}`,
        src: 'resources/css/app.css',
        isEntry: true,
    },
    'resources/js/app.js': {
        file: `assets/${jsFile}`,
        src: 'resources/js/app.js',
        isEntry: true,
    },
};

fs.writeFileSync(path.join(buildDir, 'manifest.json'), JSON.stringify(manifest, null, 2));
console.log(`Built ${cssFile} (${cssResult.css.length} bytes) and ${jsFile} cleanly.`);

