// Menyalin pustaka frontend dari node_modules ke public/vendor. Hasilnya ikut di repository,
// jadi `npm install && npm run build` hanya diperlukan saat memperbarui versi pustaka.
import { cpSync, mkdirSync, rmSync } from 'node:fs';

const out = 'public/vendor';
rmSync(out, { recursive: true, force: true });
const files = {
    'bootstrap/dist/css/bootstrap.min.css': 'bootstrap/bootstrap.min.css',
    'bootstrap/dist/js/bootstrap.bundle.min.js': 'bootstrap/bootstrap.bundle.min.js',
    'bootstrap/LICENSE': 'bootstrap/LICENSE',
    'bootstrap-icons/font/bootstrap-icons.min.css': 'icons/bootstrap-icons.min.css',
    'bootstrap-icons/font/fonts/bootstrap-icons.woff2': 'icons/fonts/bootstrap-icons.woff2',
    'bootstrap-icons/font/fonts/bootstrap-icons.woff': 'icons/fonts/bootstrap-icons.woff',
    'bootstrap-icons/LICENSE': 'icons/LICENSE',
    'chart.js/dist/chart.umd.min.js': 'chart/chart.umd.min.js',
    'chart.js/LICENSE.md': 'chart/LICENSE.md',
    'leaflet/dist/leaflet.js': 'leaflet/leaflet.js',
    'leaflet/dist/leaflet.css': 'leaflet/leaflet.css',
    'leaflet/dist/images': 'leaflet/images',
    'leaflet/LICENSE': 'leaflet/LICENSE',
    '@geoman-io/leaflet-geoman-free/dist/leaflet-geoman.js': 'geoman/leaflet-geoman.js',
    '@geoman-io/leaflet-geoman-free/dist/leaflet-geoman.css': 'geoman/leaflet-geoman.css',
    '@geoman-io/leaflet-geoman-free/LICENSE': 'geoman/LICENSE',
    '@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2': 'fonts/plus-jakarta-sans.woff2',
    '@fontsource-variable/plus-jakarta-sans/LICENSE': 'fonts/LICENSE',
};
for (const [from, to] of Object.entries(files)) {
    mkdirSync(`${out}/${to}`.replace(/\/[^/]+$/, ''), { recursive: true });
    cpSync(`node_modules/${from}`, `${out}/${to}`, { recursive: true });
}
console.log(`${Object.keys(files).length} aset disalin ke ${out}`);
