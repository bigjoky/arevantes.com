import type { WorkspaceNavItem } from '@/types';

/** Match child URLs and required query keys; ignore unrelated filters and years. */
export function navigationScore(href: string, currentUrl: string): number {
    const target = new URL(href, 'http://localhost');
    const current = new URL(currentUrl, 'http://localhost');

    if (
        current.pathname !== target.pathname &&
        !current.pathname.startsWith(`${target.pathname}/`)
    ) {
        return -1;
    }

    for (const [key, value] of target.searchParams) {
        if (current.searchParams.get(key) !== value) {
            return -1;
        }
    }

    if (
        target.pathname === '/accounting' &&
        !target.searchParams.has('view') &&
        current.searchParams.has('view')
    ) {
        return -1;
    }

    return target.pathname.length + target.searchParams.size * 100;
}

/** Quality screens with their own address belong to the Calidad destination. */
export function afterSalesUrl(links: { href: string }[], url: string): string {
    const { pathname } = new URL(url, 'http://localhost');

    return /^\/(improvement-decisions|after-sales\/quality)(\/|$)/.test(
        pathname,
    ) && links.some((link) => link.href === '/quality/service')
        ? '/quality/service'
        : url;
}

function fiscalSection(target: URL): string | undefined {
    const path = target.pathname;

    if (path.startsWith('/fiscal/declaraciones/')) {
        return path.startsWith('/fiscal/declaraciones/303/')
            ? 'tax.vat'
            : 'tax.models';
    }

    if (path === '/tax/declarations') {
        return ['390', '347'].includes(target.searchParams.get('model') ?? '')
            ? 'tax.models'
            : 'tax.vat';
    }

    if (/^\/tax\/(issued|received|expenses|purchases)(\/|$)/.test(path)) {
        return 'tax.invoices';
    }

    return path === '/company-fiscal/census' ? 'tax.settings' : undefined;
}

export function activeNavigation(
    items: WorkspaceNavItem[],
    currentUrl: string,
): string | undefined {
    const url = afterSalesUrl(
        items.flatMap((item) =>
            (item.children ?? []).flatMap((child) => child.links ?? []),
        ),
        currentUrl,
    );
    let best = -1;
    let selected: string | undefined;

    for (const item of items) {
        for (const child of item.children
            ? [...(item.navigable ? [item] : []), ...item.children]
            : [item]) {
            for (const href of [
                child.href,
                ...(item.children && child.id
                    ? [`/workspace/modules/${child.id.replace('.', '/')}`]
                    : []),
                ...(child.links ?? []).map((link) => link.href),
            ]) {
                const score = navigationScore(href, url);

                // On a tie, a section wins over its own module.
                if (
                    score > best ||
                    (score >= 0 &&
                        score === best &&
                        child !== item &&
                        selected === item.id)
                ) {
                    best = score;
                    selected = child.id;
                }
            }
        }
    }

    if (
        new URL(url, 'http://localhost').pathname.startsWith(
            '/accounting/parties/',
        ) &&
        items.some((module) =>
            module.children?.some((child) => child.id === 'accounting.reports'),
        )
    ) {
        return 'accounting.reports';
    }

    if (
        new URL(url, 'http://localhost').pathname.startsWith(
            '/accounting/entries/',
        ) &&
        items.some((module) =>
            module.children?.some((child) => child.id === 'accounting.entries'),
        )
    ) {
        return 'accounting.entries';
    }

    // Fiscal screens opened from a destination keep it selected.
    const fiscal = fiscalSection(new URL(url, 'http://localhost'));

    if (
        fiscal &&
        items.some((module) =>
            module.children?.some((child) => child.id === fiscal),
        )
    ) {
        return fiscal;
    }

    // Legacy accounting deep links retain their destination without requiring new query keys.
    const current = new URL(url, 'http://localhost');

    // Project forms and after-sales screens without a menu entry of their own.
    for (const [path, section] of [
        ['/installations', 'projects.projects'],
        ['/after-sales', 'projects.after-sales'],
    ]) {
        if (
            best < 0 &&
            (current.pathname === path ||
                current.pathname.startsWith(`${path}/`)) &&
            items.some((module) =>
                module.children?.some((child) => child.id === section),
            )
        ) {
            return section;
        }
    }

    // Store screens without a menu entry of their own (technical settings, record
    // details) belong to the Tienda online section.
    if (
        best < 0 &&
        current.pathname.startsWith('/store/') &&
        items.some((module) =>
            module.children?.some((child) => child.id === 'supply.store'),
        )
    ) {
        return 'supply.store';
    }

    if (best < 0 && current.pathname === '/accounting') {
        const view =
            current.searchParams.get('view') ??
            (current.searchParams.has('account') ? 'ledger' : 'journal');
        selected =
            view === 'journal'
                ? 'accounting.entries'
                : view === 'mappings'
                  ? items.some((module) =>
                        module.children?.some(
                            (child) => child.id === 'accounting.settings',
                        ),
                    )
                      ? 'accounting.settings'
                      : 'accounting'
                  : 'accounting.reports';

        if (
            !items.some(
                (module) =>
                    module.id === selected ||
                    module.children?.some((child) => child.id === selected),
            )
        ) {
            return undefined;
        }
    }

    return selected;
}

export function contextualHref(href: string, year?: number): string {
    const target = new URL(href, 'http://localhost');

    if (
        (year &&
            [
                '/accounting',
                '/accounting/accounts',
                '/accounting/templates',
                '/tax/models/303',
                '/finance',
                '/fiscal',
                '/fiscal/modelos',
                '/fiscal/ajustes',
                '/tax',
                '/tax/issued',
                '/tax/received',
                '/corporate-tax',
            ].includes(target.pathname)) ||
        (year && target.pathname.startsWith('/workspace/modules/'))
    ) {
        target.searchParams.set('year', String(year));
    }

    return `${target.pathname}${target.search}${target.hash}`;
}
