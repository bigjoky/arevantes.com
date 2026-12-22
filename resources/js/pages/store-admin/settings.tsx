import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { ModuleNavigation } from '@/components/module-navigation';

type Group = {
    title: string;
    items: { href: string; title: string; description: string }[];
};

export default function StoreSettings({ groups }: { groups: Group[] }) {
    return (
        <>
            <Head title="Configuración de la tienda" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header>
                    <h1 className="text-xl font-semibold">
                        Configuración de la tienda
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Ajustes técnicos de Suministros Arevantes. El día a día
                        (pedidos, clientes, artículos y descuentos) está en el
                        menú de la tienda.
                    </p>
                </header>
                <ModuleNavigation />
                <div className="grid gap-6 lg:grid-cols-2">
                    {groups.map((group) => (
                        <section key={group.title} className="grid gap-2">
                            <h2 className="text-sm font-medium text-muted-foreground">
                                {group.title}
                            </h2>
                            <ul className="divide-y border-y">
                                {group.items.map((item) => (
                                    <li key={item.href}>
                                        <Link
                                            href={item.href}
                                            className="flex items-center gap-3 py-3 hover:bg-muted/50"
                                        >
                                            <span className="grid flex-1 gap-0.5">
                                                <span className="font-medium">
                                                    {item.title}
                                                </span>
                                                <span className="text-sm text-muted-foreground">
                                                    {item.description}
                                                </span>
                                            </span>
                                            <ChevronRight className="size-4 text-muted-foreground" />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
            </div>
        </>
    );
}
