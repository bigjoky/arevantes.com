import { Link } from '@inertiajs/react';
import { Panel } from '@/components/billing/workspace';

export const reviewLabels: Record<string, string> = {
    missing_party: 'Terceros sin cuenta específica',
    generic_accounts: 'Cuentas generales utilizadas',
    duplicate_accounts: 'Posibles subcuentas duplicadas',
    incompatible_assignments: 'Asignaciones incompatibles',
    poor_concepts: 'Conceptos poco informativos',
    missing_references: 'Referencias documentales pendientes',
    pending_classification: 'Movimientos pendientes de clasificación',
    inactive_rules: 'Reglas con cuentas inactivas',
};

/** Pending review warnings shown in the summary; each opens its list in «Revisión pendiente». */
export function ReviewInbox({ counts }: { counts: Record<string, number> }) {
    const issues = Object.entries(counts);

    return (
        <Panel
            title="Revisión pendiente"
            action={<Link href="/accounting/review">Abrir revisión →</Link>}
        >
            {issues.length ? (
                <ul className="accounting-review-inbox">
                    {issues.map(([key, count]) => (
                        <li key={key}>
                            <Link href={`/accounting/review?issue=${key}`}>
                                <span>{reviewLabels[key] ?? key}</span>
                                <strong>{count}</strong>
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="accounting-muted">
                    Sin avisos pendientes de revisión.
                </p>
            )}
            <p className="accounting-muted">
                Son avisos para revisar, no errores: nada se corrige
                automáticamente.
            </p>
        </Panel>
    );
}
