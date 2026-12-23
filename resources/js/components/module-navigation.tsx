import { Link, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { useShellContext } from '@/components/shell-context';
import {
    activeNavigation,
    afterSalesUrl,
    contextualHref,
    navigationScore,
} from '@/lib/workspace-navigation';

export function ModuleNavigation() {
    const page = usePage();
    const { year } = useShellContext();
    const tabs = useRef<HTMLElement>(null);

    // On narrow screens the current tab may start outside the visible strip.
    useEffect(() => {
        const strip = tabs.current;
        const current = strip?.querySelector<HTMLElement>('[aria-current]');

        if (strip && current) {
            strip.scrollLeft +=
                current.getBoundingClientRect().left -
                strip.getBoundingClientRect().left -
                (strip.clientWidth - current.clientWidth) / 2;
        }
    }, [page.url]);

    const navigation = page.props.auth.navigation;
    const selected = activeNavigation(navigation, page.url);
    const module = navigation.find((item) =>
        item.children?.some((child) => child.id === selected),
    );
    const section = module?.children?.find((child) => child.id === selected);

    if (!module || !section) {
        return null;
    }

    const links = section.links ?? [];
    const url = afterSalesUrl(links, page.url);
    const best = Math.max(
        -1,
        ...links.map((link) => navigationScore(link.href, url)),
    );

    if (links.length < 2 && !section.pending?.length) {
        return null;
    }

    return (
        <nav ref={tabs} aria-label={section.title} className="shell-tabs">
            {links.map((link) => (
                <Link
                    key={link.href}
                    href={contextualHref(link.href, year)}
                    aria-current={
                        best >= 0 && navigationScore(link.href, url) === best
                            ? 'page'
                            : undefined
                    }
                    className="shell-tab"
                >
                    {link.title}
                </Link>
            ))}
            {section.pending?.map((label) => (
                <span
                    key={label}
                    className="shell-tab opacity-50"
                    aria-disabled="true"
                    title={label}
                >
                    {label}
                </span>
            ))}
        </nav>
    );
}
