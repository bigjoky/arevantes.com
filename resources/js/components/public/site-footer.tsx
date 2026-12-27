import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useCompanyBrand } from '@/components/brand-logo';
import { useAppearance } from '@/hooks/use-appearance';

/** Enlace a la web principal: normal si está en otro dominio, de Inertia si no. */
function SiteLink({
    siteUrl,
    href,
    ...props
}: {
    siteUrl: string;
    href: string;
    children: ReactNode;
    'aria-label'?: string;
}) {
    return siteUrl ? (
        <a href={siteUrl + href} {...props} />
    ) : (
        <Link href={href} {...props} />
    );
}

/**
 * Pie de la web principal. La tienda añade sus propios textos legales y, si va en
 * su propio subdominio, pasa `siteUrl` para que los enlaces de la web principal
 * apunten a ella (enlaces normales, no visitas de Inertia, al ser otro dominio).
 * La tienda es siempre clara: con `lightOnly` el logotipo no sigue el tema.
 */
export function PublicSiteFooter({
    extraLegalLinks = [],
    siteUrl = '',
    lightOnly = false,
}: {
    extraLegalLinks?: { href: string; label: string }[];
    siteUrl?: string;
    lightOnly?: boolean;
}) {
    const brand = useCompanyBrand();
    const { resolvedAppearance } = useAppearance();
    const logo =
        resolvedAppearance === 'dark' && !lightOnly
            ? brand.canonicalDarkLogoUrl
            : brand.canonicalLogoUrl;

    return (
        <footer className="av-footer">
            <div className="av-footer-top">
                <SiteLink
                    siteUrl={siteUrl}
                    href="/"
                    aria-label="Arevantes, inicio"
                >
                    <img
                        className="av-logo"
                        src={logo}
                        alt="Arevantes"
                        width="182"
                        height="42"
                    />
                </SiteLink>
                <nav aria-label="Navegación de pie de página">
                    <SiteLink siteUrl={siteUrl} href="/servicios">
                        Servicios
                    </SiteLink>
                    <SiteLink siteUrl={siteUrl} href="/proyectos">
                        Proyectos
                    </SiteLink>
                    <SiteLink siteUrl={siteUrl} href="/empresa">
                        Empresa
                    </SiteLink>
                    <SiteLink siteUrl={siteUrl} href="/proceso">
                        Proceso
                    </SiteLink>
                    <SiteLink siteUrl={siteUrl} href="/contacto">
                        Contacto
                    </SiteLink>
                </nav>
                <span>Baena · Córdoba · Andalucía</span>
            </div>
            <div className="av-footer-bottom">
                <span>© {new Date().getFullYear()} Arevantes, S.L.</span>
                <nav aria-label="Información legal">
                    <SiteLink siteUrl={siteUrl} href="/aviso-legal">
                        Aviso legal
                    </SiteLink>
                    <SiteLink siteUrl={siteUrl} href="/privacidad">
                        Privacidad
                    </SiteLink>
                    <SiteLink siteUrl={siteUrl} href="/cookies">
                        Cookies
                    </SiteLink>
                    {extraLegalLinks.map((link) => (
                        <Link key={link.href} href={link.href}>
                            {link.label}
                        </Link>
                    ))}
                    <SiteLink siteUrl={siteUrl} href="/login">
                        Área privada
                    </SiteLink>
                </nav>
            </div>
        </footer>
    );
}
