import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative, sep } from 'node:path';

// Guardia anti-regresión del rediseño UI (PLAN_MEJORA_UI, sección 3).
// Falla si reaparecen paletas fijas, colores hex, confirm/alert nativos,
// overlays fijos fuera del kit o constantes de clases.
const root = join(process.cwd(), 'resources', 'js');
const scanDirs = ['Pages', 'Components', 'Layouts'];

const excludedPrefixes = ['Components/ui/', 'Pages/Dev/'];
const rules = [
    { name: 'paleta fija', regex: /\b(?:bg|text|border|ring|divide)-(?:slate|gray|zinc|neutral)-\d+\b/g },
    { name: 'paleta fija extendida', regex: /\b(?:bg|text|border|ring|divide|from|via|to|fill|stroke)-(?:red|blue|emerald|amber|orange|green|sky|violet)-\d+\b/g },
    { name: 'color hex', regex: /#[0-9a-fA-F]{3,8}\b/g },
    { name: 'confirm/alert nativo', regex: /\b(?:confirm|alert)\s*\(/g },
    { name: 'prompt nativo', regex: /\bprompt\s*\(/g },
    { name: 'data-confirm', regex: /data-confirm/g },
    { name: 'overlay fijo', regex: /fixed inset-0/g },
    { name: 'constante de clases', regex: /\b(?:inputCls|lblCls|cardCls|tabCls)\b/g },
    {
        name: 'forceFormData con PUT/PATCH',
        regex: /\.(?:put|patch)\s*\(/g,
        forceFormDataContexto: 3,
    },
    {
        name: 'desplegable manual',
        // Una llamada al método del combobox (`ref.value?.mostrarResultados`) es el patrón correcto.
        regex: /(?<![.\w])mostrarResultados\w*\b|(?:\bclass="(?:[^"]*\s)?(?:resultados|search-results|cliente-results)(?=["\s])|\.(?:resultados|search-results|cliente-results)\b)/g,
    },
];

function walk(dir, files = [], extension = '.vue') {
    for (const entry of readdirSync(dir)) {
        const full = join(dir, entry);
        if (statSync(full).isDirectory()) walk(full, files, extension);
        else if (entry.endsWith(extension)) files.push(full);
    }
    return files;
}

function relativePath(file) {
    return relative(root, file).split(sep).join('/');
}

function normalizar(linea) {
    return linea.replace(/\r$/, '');
}

// Líneas permitidas en las zonas de impresión (ticket, etiquetas y .sku-label).
function lineasDeImpresion(lines) {
    const permitidas = new Set();
    let styleDepth = 0;
    let blockTag = null;
    let blockDepth = 0;
    let cssDepth = 0;
    const marcador = /#ticketPrint|#labelSheet|\.sku-label|id="ticketPrint"|id="labelSheet"/;

    lines.forEach((raw, index) => {
        const line = normalizar(raw);
        const n = index + 1;

        if (/<style\b/.test(line)) styleDepth += 1;

        if (blockTag) {
            permitidas.add(n);
            blockDepth += (line.match(new RegExp(`<${blockTag}\\b`, 'g')) ?? []).length;
            blockDepth -= (line.match(new RegExp(`</${blockTag}>`, 'g')) ?? []).length;
            if (blockDepth <= 0) blockTag = null;
        } else if (marcador.test(line)) {
            permitidas.add(n);
            const apertura = line.match(/<([a-zA-Z][\w-]*)\b(?=[^>]*(?:id="ticketPrint"|id="labelSheet"|class="[^"]*\bsku-label\b))/);
            if (apertura && !/\/>\s*$/.test(line)) {
                blockTag = apertura[1];
                blockDepth = 1;
                blockDepth += (line.match(new RegExp(`<${blockTag}\\b`, 'g')) ?? []).length - 1;
                blockDepth -= (line.match(new RegExp(`</${blockTag}>`, 'g')) ?? []).length;
                if (blockDepth <= 0) blockTag = null;
            }
        }

        if (styleDepth > 0) {
            if (cssDepth > 0) {
                permitidas.add(n);
                cssDepth += (line.match(/{/g) ?? []).length;
                cssDepth -= (line.match(/}/g) ?? []).length;
            } else if (marcador.test(line) && line.includes('{')) {
                permitidas.add(n);
                cssDepth = (line.match(/{/g) ?? []).length - (line.match(/}/g) ?? []).length;
            }
        }

        if (/<\/style>/.test(line)) styleDepth -= 1;
    });

    return permitidas;
}

// Líneas dentro del bloque <template> (incluye templates anidados).
function lineasDePlantilla(lines) {
    const dentro = new Set();
    let depth = 0;
    let abierto = false;

    lines.forEach((raw, index) => {
        const line = normalizar(raw);
        const aperturas = (line.match(/<template\b(?![^>]*\/>)/g) ?? []).length;
        const cierres = (line.match(/<\/template>/g) ?? []).length;

        if (!abierto) {
            if (aperturas === 0) return;
            abierto = true;
            depth = aperturas - cierres;
            dentro.add(index + 1);
            if (depth <= 0) abierto = false;
            return;
        }

        dentro.add(index + 1);
        depth += aperturas - cierres;
        if (depth <= 0) abierto = false;
    });

    return dentro;
}

const files = scanDirs.flatMap((dir) => {
    const full = join(root, dir);
    try {
        return walk(full);
    } catch {
        return [];
    }
});

// En stores/lib solo se vigilan los diálogos nativos (confirm/alert/prompt).
for (const dir of ['stores', 'lib']) {
    const full = join(root, dir);
    try {
        files.push(...walk(full, [], '.js'));
    } catch {
        // La carpeta puede no existir en instalaciones parciales.
    }
}

const errores = [];
let revisados = 0;

for (const file of files) {
    const path = relativePath(file);
    if (excludedPrefixes.some((prefix) => path.startsWith(prefix))) continue;

    const esScript = file.endsWith('.js');
    revisados += 1;
    const lines = readFileSync(file, 'utf8').split('\n');
    const permitidas = esScript ? new Set() : lineasDeImpresion(lines);
    const plantilla = esScript ? new Set() : lineasDePlantilla(lines);
    const esAppLayout = path === 'Layouts/AppLayout.vue';

    lines.forEach((raw, index) => {
        const line = normalizar(raw);
        const n = index + 1;
        const allowPrint = permitidas.has(n);
        const allowThemeColor = esAppLayout && line.includes('meta[name="theme-color"]');

        if (!esScript && !allowPrint && plantilla.has(n) && /\bwindow\./.test(line)) {
            errores.push({ path, line: n, rule: 'window en plantilla', detalle: line.trim().slice(0, 120) });
        }

        for (const rule of rules) {
            if (allowPrint) continue;
            if (esScript && !['confirm/alert nativo', 'prompt nativo'].includes(rule.name)) continue;
            if (allowThemeColor && rule.name === 'color hex') continue;
            if (allowThemeColor && rule.name === 'paleta fija') continue;
            if (rule.forceFormDataContexto) {
                const desde = Math.max(0, index - rule.forceFormDataContexto);
                if (!/\bforceFormData\b/.test(lines.slice(desde, index + 1).join('\n'))) continue;
            }

            rule.regex.lastIndex = 0;
            if (rule.regex.test(line)) {
                errores.push({ path, line: n, rule: rule.name, detalle: line.trim().slice(0, 120) });
            }
        }
    });
}

if (errores.length) {
    console.error(`lint:ui encontro ${errores.length} problema(s):\n`);
    for (const e of errores) {
        console.error(`  ${e.path}:${e.line} [${e.rule}] ${e.detalle}`);
    }
    process.exit(1);
}

console.log(`lint:ui OK (${revisados} archivos revisados)`);
