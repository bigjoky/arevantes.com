import '../../../css/projects-mobile.css';
import { Head, Link } from '@inertiajs/react';
import InstallationForm from '@/components/installations/installation-form';
import type {
    AssigneeOption,
    CustomerOption,
    InstallationFormValue,
    RemoteStationOption,
} from '@/components/installations/installation-form';
import { PageHeader, PageShell } from '@/components/page-shell';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

export default function InstallationEdit({
    installation,
    customers,
    remoteStations,
    assignees,
    editableDates,
}: {
    installation: InstallationFormValue;
    customers: CustomerOption[];
    remoteStations: RemoteStationOption[];
    assignees: AssigneeOption[];
    editableDates: string[];
}) {
    const project =
        installation.project_reference ||
        installation.site_name ||
        'Proyecto ' + installation.id;

    return (
        <>
            <Head title={'Editar ' + project} />

            <PageShell className="projects-workspace">
                <PageHeader
                    title={'Editar ' + project}
                    description="Abre solo las secciones que necesites; lo demás se conserva."
                    secondaryNavigation={null}
                    breadcrumbs={[
                        { title: 'Proyectos', href: '/execution/projects' },
                        {
                            title: project,
                            href: `/execution/projects/${installation.id}`,
                        },
                        {
                            title: 'Editar',
                            href: `/installations/${installation.id}/edit`,
                        },
                    ]}
                    actions={
                        <Button variant="outline" asChild>
                            <Link
                                href={`/execution/projects/${installation.id}`}
                            >
                                Cancelar
                            </Link>
                        </Button>
                    }
                />
                <Card className="rounded-lg">
                    <CardContent>
                        <InstallationForm
                            action={`/installations/${installation.id}`}
                            customers={customers}
                            remoteStations={remoteStations}
                            assignees={assignees}
                            installation={installation}
                            editableDates={editableDates}
                        />
                    </CardContent>
                </Card>
            </PageShell>
        </>
    );
}
