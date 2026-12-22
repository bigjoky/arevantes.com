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
}: {
    installation: InstallationFormValue;
    customers: CustomerOption[];
    remoteStations: RemoteStationOption[];
    assignees: AssigneeOption[];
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
                    title="Edit installation"
                    description="Update project status, site details, and the service-specific technical fields."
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
                                Cancel
                            </Link>
                        </Button>
                    }
                />
                <Card className="rounded-lg">
                    <CardContent>
                        <InstallationForm
                            action={`/installations/${installation.id}`}
                            method="patch"
                            customers={customers}
                            remoteStations={remoteStations}
                            assignees={assignees}
                            installation={installation}
                            submitLabel="Guardar cambios"
                        />
                    </CardContent>
                </Card>
            </PageShell>
        </>
    );
}
