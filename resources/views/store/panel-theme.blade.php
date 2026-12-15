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
