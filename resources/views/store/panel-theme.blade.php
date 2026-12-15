{{--
    Apariencia del panel de la tienda (Lunar/Filament) alineada con Arevantes:
    misma tipografía, paleta, barra lateral verde y modo claro u oscuro elegido
    en Arevantes (cookie `appearance`), para que no parezca otra aplicación.
--}}
@fonts
<script>
    (function () {
        // Filament guarda el tema en localStorage; se toma el que el usuario eligió en Arevantes.
        const appearance = @json(request()->cookie('appearance') ?? 'system');
        localStorage.setItem('theme', ['light', 'dark', 'system'].includes(appearance) ? appearance : 'system');
    })();
</script>
<style>
    /* Valores de la escala de Arevantes (resources/css/app.css: tema claro y escala --dk-*). */
    :root {
        --av-canvas: #fafaf7;
        --av-surface: #ffffff;
        --av-ink: #092d30;
        --av-border: #e6ebe8;
        --av-sidebar: #003c32;
        --av-sidebar-text: #e4f0eb;
        --av-sidebar-accent: #2d5c50;
        --av-sidebar-border: #326257;
        --av-radius: 0.625rem;
    }
    html.dark {
        --av-canvas: oklch(0.18 0.012 165);
        --av-surface: oklch(0.22 0.014 165);
        --av-ink: oklch(0.97 0.006 165);
        --av-border: oklch(0.35 0.012 165);
        --av-sidebar: oklch(0.23 0.04 165);
        --av-sidebar-text: oklch(0.93 0.02 165);
        --av-sidebar-accent: oklch(0.33 0.05 165);
        --av-sidebar-border: oklch(0.36 0.04 165);
    }
    .fi-body { font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif; background: var(--av-canvas) !important; color: var(--av-ink); }

    /* Barra lateral de Arevantes. */
    .fi-sidebar, .fi-sidebar-header { background: var(--av-sidebar) !important; border-color: var(--av-sidebar-border) !important; box-shadow: none !important; }
    .fi-sidebar :is(.fi-sidebar-item-btn, .fi-sidebar-item-label, .fi-sidebar-group-label, .fi-sidebar-group-btn, .fi-icon) { color: var(--av-sidebar-text) !important; }
    .fi-sidebar .fi-sidebar-item-label { font-size: 14px; font-weight: 400; }
    .fi-sidebar .fi-sidebar-group-label { opacity: .7; text-transform: uppercase; letter-spacing: .04em; font-size: .7rem; }
    .fi-sidebar .fi-sidebar-item-btn { border-radius: 8px; }
    .fi-sidebar .fi-sidebar-item-btn:hover, .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--av-sidebar-accent) !important; }
    .fi-sidebar .fi-sidebar-item.fi-active :is(.fi-sidebar-item-label, .fi-icon) { color: #ffffff !important; }
    html:not(.dark) .fi-sidebar-header img { filter: brightness(0) invert(1); }

    /* Barra superior, tarjetas, bordes y radios como en Arevantes. */
    .fi-topbar, .fi-topbar > nav { background: var(--av-canvas) !important; border-color: var(--av-border) !important; box-shadow: none !important; }
    :is(.fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-wi-chart .fi-section) { background: var(--av-surface) !important; border: 1px solid var(--av-border) !important; box-shadow: none !important; --tw-ring-color: transparent !important; }
    :is(.fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-btn, .fi-input-wrp, .fi-dropdown-panel) { border-radius: var(--av-radius) !important; }
    .fi-header-heading { color: var(--av-ink); font-weight: 600; letter-spacing: -0.04em; }
</style>
