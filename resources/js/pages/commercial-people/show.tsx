import { Head, Link } from '@inertiajs/react';
import { useLocale } from '@/hooks/use-locale';

type Props = {
    commercial: { id: number; name: string };
    installations:
        | {
              id: number;
              project_reference: string | null;
              site_name: string | null;
          }[]
        | null;
    opportunities: {
        id: number;
        code: string | null;
        title: string;
        stage: string;
    }[];
    preview: string | null;
    canAgreements: boolean;
    inputs: { base: string; percent: string };
};
export default function CommercialPerson({
    commercial,
    installations,
    opportunities,
    preview,
    canAgreements,
    inputs,
}: Props) {
    const { locale } = useLocale();

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 md:p-8">
            <Head title={commercial.name} />
            <header>
                <Link href="/commercial/people" className="text-sm underline">
                    ← Comerciales
                </Link>
                <h1 className="mt-3 text-3xl font-semibold">
                    {commercial.name}
                </h1>
                <p className="mt-2 text-muted-foreground">
                    Ficha basada en las asignaciones actuales. No representa el
                    histórico.
                </p>
            </header>
            {canAgreements && (
                <Link
                    className="inline-flex rounded-md bg-primary px-4 py-2 text-primary-foreground"
                    href={`/commercial/people/${commercial.id}/agreements`}
                >
                    {locale === 'en'
                        ? 'Commercial agreements'
                        : 'Acuerdos comerciales'}
                </Link>
            )}
            <div className="grid gap-4 md:grid-cols-2">
                <section className="rounded-xl border bg-card p-5">
                    <h2 className="font-semibold">Instalaciones actuales</h2>
                    {installations === null ? (
                        <p className="mt-3 text-muted-foreground">
                            Sin permiso para consultar instalaciones.
                        </p>
                    ) : installations.length ? (
                        <ul className="mt-3 space-y-2">
                            {installations.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        className="underline"
                                        href={`/execution/projects/${item.id}`}
                                    >
                                        {item.project_reference ||
                                            item.site_name ||
                                            `Instalación ${item.id}`}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-3 text-muted-foreground">
                            Sin asignaciones actuales registradas.
                        </p>
                    )}
                </section>
                <section className="rounded-xl border bg-card p-5">
                    <h2 className="font-semibold">Oportunidades actuales</h2>
                    {opportunities.length ? (
                        <ul className="mt-3 space-y-2">
                            {opportunities.map((item) => (
                                <li key={item.id}>
                                    {item.title} · {item.stage}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-3 text-muted-foreground">
                            Sin oportunidades actuales registradas.
                        </p>
                    )}
                </section>
            </div>
            <section className="rounded-xl border bg-card p-5">
                <h2 className="font-semibold">Vista previa orientativa</h2>
                <p className="mt-2 text-sm text-muted-foreground">
                    Ejemplo manual sobre una base sin IVA. No consulta acuerdos,
                    no verifica el margen ni crea una liquidación.
                </p>
                <form
                    className="mt-4 flex flex-wrap items-end gap-3"
                    method="get"
                >
                    <label className="grid gap-1">
                        Base (€)
                        <input
                            className="rounded-md border bg-background px-3 py-2"
                            name="base"
                            inputMode="decimal"
                            defaultValue={inputs.base}
                            required
                        />
                    </label>
                    <label className="grid gap-1">
                        Porcentaje
                        <input
                            className="rounded-md border bg-background px-3 py-2"
                            name="percent"
                            inputMode="decimal"
                            defaultValue={inputs.percent}
                            required
                        />
                    </label>
                    <button className="rounded-md bg-primary px-4 py-2 text-primary-foreground">
                        Calcular
                    </button>
                </form>
                {preview !== null && (
                    <p className="mt-4" role="status">
                        Resultado orientativo: <strong>{preview} €</strong>
                    </p>
                )}
            </section>
            <p className="text-sm text-muted-foreground">
                Los acuerdos versionados y el reparto histórico están pendientes
                de implementación.
            </p>
        </main>
    );
}
CommercialPerson.layout = {
    breadcrumbs: [{ title: 'Comerciales', href: '/commercial/people' }],
};
