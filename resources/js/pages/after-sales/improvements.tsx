import { Head, Link } from '@inertiajs/react';
import { ImprovementDecisionInbox } from '@/components/after-sales/improvement-decision-inbox';
import type { ImprovementInboxProposal } from '@/components/after-sales/improvement-decision-inbox';
import {
    AfterSalesPage,
    Indicators,
    qualityViews,
} from '@/components/after-sales/shared';
import { PaginationBar } from '@/components/page-shell';
import type { PaginationLink } from '@/components/page-shell';
import { Button } from '@/components/ui/button';

type Props = {
    proposals: {
        data: ImprovementInboxProposal[];
        links: PaginationLink[];
        total: number;
    };
    filters: { status: 'open' | 'approved' | 'applied' | 'rejected' | 'all' };
    summary: {
        open: number;
        approved: number;
        applied: number;
        rejected: number;
        conflicting: number;
    };
    canManageOperations: boolean;
    successorCandidates: Array<{
        id: number;
        plan_id: number;
        type: string;
        title: string;
        applied_at: string;
    }>;
};

const views = ['open', 'approved', 'applied', 'rejected', 'all'] as const;

export default function ImprovementDecisions({
    proposals,
    filters,
    summary,
    canManageOperations,
    successorCandidates,
}: Props) {
    return (
        <>
            <Head title="Mejoras" />
            <AfterSalesPage
                title={canManageOperations ? 'Calidad' : 'Mejoras'}
                description="Cambios propuestos a raíz de los planes correctivos. Aprobar no los aplica: se hace después, a mano."
                views={
                    canManageOperations
                        ? qualityViews('improvements', {
                              improvements: summary.open,
                          })
                        : undefined
                }
            >
                <Indicators
                    items={[
                        {
                            label: 'En conflicto',
                            value: summary.conflicting,
                            attention: true,
                        },
                        {
                            label: 'Listas para aplicar',
                            value: summary.approved,
                        },
                    ]}
                />

                <nav
                    className="flex flex-wrap gap-2"
                    aria-label="Filtrar por estado"
                >
                    {views.map((view) => (
                        <Button
                            key={view}
                            size="sm"
                            variant={
                                filters.status === view ? 'default' : 'outline'
                            }
                            asChild
                        >
                            <Link
                                href={`/improvement-decisions?status=${view}`}
                            >
                                {viewLabels[view]}
                            </Link>
                        </Button>
                    ))}
                </nav>

                <ImprovementDecisionInbox
                    proposals={proposals.data}
                    successorCandidates={successorCandidates}
                />
                <PaginationBar
                    links={proposals.links}
                    total={proposals.total}
                    noun="propuestas"
                />
            </AfterSalesPage>
        </>
    );
}

const viewLabels: Record<(typeof views)[number], string> = {
    open: 'Por decidir',
    approved: 'Aprobadas',
    applied: 'Aplicadas',
    rejected: 'Rechazadas',
    all: 'Todas',
};

ImprovementDecisions.layout = {
    breadcrumbs: [{ title: 'Mejoras', href: '/improvement-decisions' }],
};
