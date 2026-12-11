// Lee los tokens semánticos del tema activo (claro/oscuro) para Chart.js.
// Se llama dentro de computed que dependen de un tick de tema, de modo que
// los gráficos se recalculan al alternar el tema sin recargar la página.
export function leerTokens() {
    const cs = getComputedStyle(document.documentElement);
    const token = (nombre, fallback) => cs.getPropertyValue(nombre).trim() || fallback;
    return {
        brand: token('--brand-text', '#2563eb'),
        success: token('--success-text', '#059669'),
        danger: token('--danger-text', '#dc2626'),
        warning: token('--warning-fg', '#b45309'),
        info: token('--info', '#0284c7'),
        violet: '#8b5cf6',
        muted: token('--muted', '#667085'),
        line: token('--line', '#e4e7ec'),
        text2: token('--fg-2', '#344054'),
        surface: token('--surface', '#ffffff'),
        // Tooltip: fondo oscuro/claro opuesto al texto (contraste AA en ambos temas).
        tooltipBg: token('--fg', '#fafafa'),
        tooltipFg: token('--bg', '#09090b'),
    };
}
