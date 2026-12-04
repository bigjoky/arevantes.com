import { Head, Link } from '@inertiajs/react';

type Person = { id: number; name: string };

export default function CommercialPeople({
    people,
    search,
}: {
    people: Person[];
    search: string;
}) {
    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 md:p-8">
            <Head title="Comerciales" />
            <header>
                <h1 className="text-3xl font-semibold">Comerciales</h1>
                <p className="mt-2 text-muted-foreground">
                    Usuarios comerciales y asignaciones actuales del ERP.
                </p>
            </header>
            <form action="/commercial/people" className="flex flex-wrap gap-2">
                <label className="sr-only" htmlFor="search">
                    Buscar por nombre
                </label>
                <input
                    className="rounded-md border bg-background px-3 py-2"
                    id="search"
                    name="q"
                    defaultValue={search}
                    placeholder="Buscar por nombre"
                />
                <button className="rounded-md bg-primary px-4 py-2 text-primary-foreground">
                    Buscar
                </button>
            </form>
            <section className="rounded-xl border bg-card">
                <h2 className="border-b p-4 font-semibold">Equipo comercial</h2>
                {people.length === 0 ? (
                    <p className="p-4 text-muted-foreground">
                        No hay resultados disponibles.
                    </p>
                ) : (
                    <ul>
                        {people.map((person) => (
                            <li
                                className="border-b last:border-0"
                                key={person.id}
                            >
                                <Link
                                    className="block p-4 hover:bg-muted"
                                    href={`/commercial/people/${person.id}`}
                                >
                                    {person.name}{' '}
                                    <span className="float-right">
                                        Ver ficha →
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            <p className="text-sm text-muted-foreground">
                Los acuerdos, el historial de reparto y las liquidaciones aún no
                están disponibles.
            </p>
        </main>
    );
}
CommercialPeople.layout = {
    breadcrumbs: [{ title: 'Comerciales', href: '/commercial/people' }],
};
