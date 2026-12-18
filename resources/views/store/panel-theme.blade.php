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
<script>
    // ECOM-01-UI etapa 1: el panel vive dentro de Arevantes (/store/admin), que pone el
    // menú lateral y la barra superior. Fuera de ese marco se reabre dentro de él.
    (function () {
        const base = @json('/'.trim((string) config('store.panel.path'), '/'));
        const shell = '/store/admin';
        let embedded = false;
        try {
            embedded = window.self !== window.top && window.top.location.origin === window.location.origin;
        } catch (error) {
            embedded = false;
        }
        if (!embedded) {
            if (!/\/login\/?$/.test(window.location.pathname)) {
                window.location.replace(shell + window.location.pathname.slice(base.length) + window.location.search);
            }
            return;
        }
        // El escritorio de Lunar se sustituye por «Resumen del mes» de Arevantes.
        if (window.location.pathname.replace(/\/$/, '') === base) {
            window.top.location.assign('/store/web-orders/summary');
            return;
        }
        document.documentElement.classList.add('av-embedded');
        const announce = function () {
            window.parent.postMessage({
                type: 'arevantes:store-panel',
                path: window.location.pathname + window.location.search,
                title: (document.title || '').split(' - ')[0],
            }, window.location.origin);
        };
        document.addEventListener('DOMContentLoaded', announce);
        document.addEventListener('livewire:navigated', announce);
        // Los enlaces que salen del panel se abren en Arevantes, no dentro del marco.
        document.addEventListener('click', function (event) {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
            if (!link || link.target === '_blank' || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey) {
                return;
            }
            const url = new URL(link.href, window.location.href);
            if (url.origin === window.location.origin && url.pathname !== base && !url.pathname.startsWith(base + '/')) {
                event.preventDefault();
                event.stopImmediatePropagation();
                window.top.location.assign(url.href);
            }
        }, true);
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

    /*
     * ECOM-01-UI etapa 2: piezas de página con los valores de Arevantes (medidos en
     * /sales y tomados de resources/css/billing.css y app.css), en claro y oscuro.
     */
    :root {
        --av-heading: rgb(6 26 53);
        --av-muted: rgb(86 106 125);
        --av-tab: rgb(89 119 146);
        --av-tab-active: rgb(0 135 91);
        --av-tab-line: rgb(0 156 106);
        --av-tabs-border: rgb(233 237 239);
        --av-card-border: rgb(227 233 237);
        --av-th-bg: rgb(248 249 250);
        --av-th: rgb(85 112 137);
        --av-td: rgb(79 111 145);
        --av-td-line: rgb(238 240 242);
        --av-row-hover: rgb(243 251 247);
        --av-link: rgb(35 77 120);
        --av-field-border: oklch(0.922 0 0);
        --av-field-bg: oklab(0.97 0 0 / 0.3);
        --av-btn: rgb(0 134 90);
        --av-btn-hover: rgb(0 112 75);
        --av-btn-outline-text: rgb(7 40 60);
        --av-badge-gray-bg: rgb(241 243 246); --av-badge-gray: rgb(113 133 156);
        --av-badge-green-bg: rgb(217 249 233); --av-badge-green: rgb(0 107 69);
        --av-badge-blue-bg: rgb(227 242 255); --av-badge-blue: rgb(15 106 163);
        --av-badge-amber-bg: rgb(255 240 215); --av-badge-amber: rgb(181 102 0);
        --av-badge-red-bg: rgb(255 230 232); --av-badge-red: rgb(206 33 44);
    }
    html.dark {
        --av-heading: oklch(0.97 0.006 165);
        --av-muted: oklch(0.77 0.016 165);
        --av-tab: oklch(0.77 0.016 165);
        --av-tab-active: oklch(0.84 0.1 165);
        --av-tabs-border: oklch(0.35 0.012 165);
        --av-card-border: oklch(0.35 0.012 165);
        --av-th-bg: oklch(0.26 0.014 165);
        --av-th: oklch(0.77 0.016 165);
        --av-td: oklch(0.77 0.016 165);
        --av-td-line: oklch(0.35 0.012 165);
        --av-row-hover: oklch(0.26 0.014 165);
        --av-link: oklch(0.81 0.08 240);
        --av-field-border: oklch(0.58 0.014 165);
        --av-field-bg: oklab(0.26 -0.0135 0.0036 / 0.3);
        --av-btn-outline-text: oklch(0.95 0.006 165);
        --av-badge-gray-bg: oklch(0.26 0.014 165); --av-badge-gray: oklch(0.77 0.016 165);
        --av-badge-green-bg: rgb(16 185 129 / 0.16); --av-badge-green: oklch(0.84 0.1 165);
        --av-badge-blue-bg: rgb(59 130 246 / 0.18); --av-badge-blue: rgb(147 197 253);
        --av-badge-amber-bg: rgb(245 158 11 / 0.16); --av-badge-amber: rgb(252 211 77);
        --av-badge-red-bg: rgb(239 68 68 / 0.16); --av-badge-red: rgb(252 165 165);
    }

    /* Cabecera: ruta, título, descripción y acciones. */
    .fi-breadcrumbs, .fi-breadcrumbs :is(.fi-breadcrumbs-item-label, a, .fi-icon) { font-size: 11px !important; line-height: 1.43; color: var(--av-muted) !important; }
    .fi-header { gap: 12px; }
    .fi-header-heading { font-size: 30px !important; line-height: 1.15 !important; font-weight: 600 !important; letter-spacing: -0.04em !important; color: var(--av-heading) !important; }
    .fi-header-subheading { margin-top: 4px; max-width: 70ch; font-size: 13px !important; color: var(--av-muted) !important; }

    /* Pestañas subrayadas (en Filament son píldoras centradas). */
    .fi-tabs, .fi-sc-tabs-tablist {
        display: flex !important; justify-content: flex-start !important; gap: 8px !important;
        margin-inline: 0 !important; max-width: none !important; width: 100%;
        padding: 0 12px !important; border-radius: 0 !important; background: transparent !important;
        box-shadow: none !important; border-bottom: 1px solid var(--av-tabs-border) !important;
        overflow-x: auto; white-space: nowrap; --tw-ring-color: transparent !important;
    }
    .fi-tabs-item {
        padding: 11px 12px !important; border-radius: 0 !important; background: transparent !important;
        border-bottom: 2px solid transparent !important; margin-bottom: -1px; box-shadow: none !important;
    }
    .fi-tabs-item, .fi-tabs-item :is(.fi-tabs-item-label, .fi-icon) { font-size: 12px !important; font-weight: 400 !important; color: var(--av-tab) !important; }
    .fi-tabs-item:hover :is(.fi-tabs-item-label, .fi-icon) { color: var(--av-heading) !important; }
    .fi-tabs-item.fi-active { border-bottom-color: var(--av-tab-line) !important; }
    .fi-tabs-item.fi-active :is(.fi-tabs-item-label, .fi-icon) { color: var(--av-tab-active) !important; }

    /* Tablas: tarjeta con borde, cabecera gris y filas con línea fina. */
    .fi-ta-ctn, .fi-section { border-radius: 6px !important; border-color: var(--av-card-border) !important; }
    .fi-ta-ctn :is(.fi-ta-header-ctn, .fi-ta-header-toolbar, .fi-ta-filter-indicators, .fi-pagination, .fi-ta-content-ctn) { border-color: var(--av-card-border) !important; }
    .fi-ta-table { font-size: 12px; color: var(--av-td); }
    .fi-ta-table > thead > tr > th, .fi-ta-table > thead > tr { background: var(--av-th-bg) !important; }
    .fi-ta-table > thead th, .fi-ta-table > thead th :is(span, button, .fi-ta-header-cell-label) { font-size: 12px !important; font-weight: 500 !important; color: var(--av-th) !important; }
    .fi-ta-header-cell { padding: 10px 12px !important; white-space: nowrap; }
    .fi-ta-table > tbody > tr { border-top: 1px solid var(--av-td-line) !important; }
    .fi-ta-table > :is(thead, tbody), .fi-ta-table > tbody > tr > td { border-color: var(--av-td-line) !important; }
    .fi-ta-table > tbody > tr:hover { background: var(--av-row-hover) !important; }
    .fi-ta-table > tbody .fi-ta-text:not(.fi-inline) { padding: 9px 12px !important; }
    .fi-ta-table > tbody :is(.fi-ta-text-item, .fi-ta-text-item span, .fi-ta-text-item-label) { font-size: 12px !important; color: var(--av-td); }
    .fi-ta-table > tbody a.fi-ta-text-item, .fi-ta-table > tbody a .fi-ta-text-item-label { color: var(--av-link) !important; }
    .fi-ta-cell-reference .fi-ta-text-item-label, .fi-ta-cell-reference .fi-ta-text-item { white-space: nowrap; }

    /* Insignias de estado como las de facturación. */
    .fi-badge {
        border-radius: 4px !important; padding: 3px 7px !important; min-height: 0 !important;
        font-size: 12px !important; line-height: 1.25 !important; font-weight: 400 !important;
        box-shadow: none !important; --tw-ring-color: transparent !important;
        background: var(--av-badge-gray-bg) !important; color: var(--av-badge-gray) !important;
    }
    .fi-badge :is(.fi-badge-label, .fi-icon) { color: inherit !important; font-size: inherit !important; }
    .fi-badge:is(.fi-color-success, .fi-color-primary) { background: var(--av-badge-green-bg) !important; color: var(--av-badge-green) !important; }
    .fi-badge.fi-color-info { background: var(--av-badge-blue-bg) !important; color: var(--av-badge-blue) !important; }
    .fi-badge.fi-color-warning { background: var(--av-badge-amber-bg) !important; color: var(--av-badge-amber) !important; }
    .fi-badge.fi-color-danger { background: var(--av-badge-red-bg) !important; color: var(--av-badge-red) !important; }
    /* Estados de pedido de Lunar: color propio por estado (configurado en StoreServiceProvider). */
    .fi-badge[style*="--color-500"] { background: var(--color-100) !important; color: var(--color-700) !important; }
    html.dark .fi-badge[style*="--color-500"] { background: color-mix(in oklab, var(--color-500) 18%, transparent) !important; color: var(--color-300) !important; }

    /* Botones y campos. */
    .fi-btn { border-radius: 8px !important; font-weight: 500 !important; box-shadow: none !important; }
    .fi-btn.fi-size-md { min-height: 36px; padding: 8px 12px !important; font-size: 14px !important; }
    .fi-btn.fi-color-primary:not(.fi-outlined) { background: var(--av-btn) !important; color: #fff !important; }
    .fi-btn.fi-color-primary:not(.fi-outlined):hover { background: var(--av-btn-hover) !important; }
    .fi-btn:is(.fi-color-gray, .fi-outlined) { background: var(--av-surface) !important; border: 1px solid var(--av-field-border) !important; color: var(--av-btn-outline-text) !important; --tw-ring-color: transparent !important; }
    .fi-btn:is(.fi-color-gray, .fi-outlined) :is(.fi-btn-label, .fi-icon) { color: inherit !important; }
    /* Acciones secundarias con color (reembolsar, borrar): botón de contorno con el texto en su color. */
    .fi-btn:is(.fi-color-warning, .fi-color-danger, .fi-color-info, .fi-color-success):not(.fi-link) { background: var(--av-surface) !important; border: 1px solid var(--av-field-border) !important; --tw-ring-color: transparent !important; }
    .fi-btn.fi-color-warning:not(.fi-link), .fi-btn.fi-color-warning:not(.fi-link) :is(.fi-btn-label, .fi-icon) { color: var(--av-badge-amber) !important; }
    .fi-btn.fi-color-danger:not(.fi-link), .fi-btn.fi-color-danger:not(.fi-link) :is(.fi-btn-label, .fi-icon) { color: var(--av-badge-red) !important; }
    .fi-btn.fi-color-info:not(.fi-link), .fi-btn.fi-color-info:not(.fi-link) :is(.fi-btn-label, .fi-icon) { color: var(--av-badge-blue) !important; }
    .fi-btn.fi-color-success:not(.fi-link), .fi-btn.fi-color-success:not(.fi-link) :is(.fi-btn-label, .fi-icon) { color: var(--av-badge-green) !important; }
    .fi-input-wrp, .fi-select-input-btn {
        border-radius: 8px !important; border: 1px solid var(--av-field-border) !important;
        background: var(--av-field-bg) !important; box-shadow: none !important; --tw-ring-color: transparent !important;
    }
    .fi-input-wrp:focus-within { border-color: var(--av-tab-line) !important; box-shadow: 0 0 0 3px rgb(0 156 106 / 0.15) !important; }
    .fi-input, .fi-select-input, .fi-input-wrp input, .fi-input-wrp select, .fi-input-wrp textarea { font-size: 14px !important; color: var(--av-ink); }
    .fi-fo-field-label-content { font-size: 12px !important; font-weight: 500 !important; color: var(--av-heading) !important; }

    /* Dentro de Arevantes: sin el menú ni la barra de Filament; el contenido ocupa el marco. */
    html.av-embedded .fi-sidebar,
    html.av-embedded .fi-sidebar-close-overlay,
    html.av-embedded .fi-topbar-ctn,
    html.av-embedded .fi-topbar,
    html.av-embedded .fi-layout-sidebar-toggle-btn-ctn {
        display: none !important;
    }
    html.av-embedded .fi-main-ctn {
        margin-inline-start: 0 !important;
        width: 100%;
    }
    html.av-embedded .fi-main {
        max-width: none;
        padding-inline: 1rem;
    }
    @media (min-width: 768px) {
        html.av-embedded .fi-main {
            padding-inline: 26px;
        }
    }
</style>
