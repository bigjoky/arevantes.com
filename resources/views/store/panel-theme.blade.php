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
    :root {
        --arevantes-canvas: #fafaf7;
        --arevantes-ink: #092d30;
        --arevantes-muted: #62778b;
        --arevantes-border: #e6ebe8;
        --arevantes-sidebar: #003c32;
        --arevantes-sidebar-ink: #e4f0eb;
        --arevantes-sidebar-accent: #2d5c50;
        --arevantes-radius: 0.625rem;
    }
    .fi-body { font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif; }
    html:not(.dark) .fi-body { background: var(--arevantes-canvas); color: var(--arevantes-ink); }
    html.dark .fi-body { background: oklch(0.145 0 0); }

    /* Barra lateral verde de Arevantes, en claro y en oscuro. */
    .fi-sidebar, .fi-sidebar-header { background: var(--arevantes-sidebar) !important; border-color: #326257 !important; }
    .fi-sidebar .fi-sidebar-item-btn, .fi-sidebar .fi-sidebar-item-label, .fi-sidebar .fi-sidebar-group-label,
    .fi-sidebar .fi-sidebar-group-btn, .fi-sidebar .fi-sidebar-item-icon, .fi-sidebar .fi-icon { color: var(--arevantes-sidebar-ink) !important; }
    .fi-sidebar .fi-sidebar-group-label { opacity: .7; text-transform: uppercase; letter-spacing: .04em; font-size: .7rem; }
    .fi-sidebar .fi-sidebar-item-btn:hover { background: var(--arevantes-sidebar-accent) !important; }
    .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: #d6f0e3 !important; }
    .fi-sidebar .fi-sidebar-item.fi-active > .fi-sidebar-item-btn :is(.fi-sidebar-item-label, .fi-sidebar-item-icon, .fi-icon) { color: var(--arevantes-sidebar) !important; }
    .fi-sidebar-header img { filter: brightness(0) invert(1); }

    /* Superficies, bordes y radios como las tarjetas de Arevantes. */
    html:not(.dark) .fi-topbar > nav, html:not(.dark) .fi-topbar { background: #ffffff; border-color: var(--arevantes-border); }
    html:not(.dark) :is(.fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat) { border: 1px solid var(--arevantes-border); box-shadow: none; --tw-ring-color: transparent; }
    :is(.fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-btn, .fi-input-wrp, .fi-dropdown-panel) { border-radius: var(--arevantes-radius) !important; }
    html:not(.dark) .fi-header-heading { color: var(--arevantes-ink); }
</style>
