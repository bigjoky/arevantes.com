import '../../../css/projects-mobile.css';
import { quoteDate, quoteMoney } from '@/components/quotes/types';
export const money = quoteMoney;
export const date = quoteDate;
export type Filters = Record<string, string>;
export type Permissions = {
    catalog?: boolean;
    manage: boolean;
    quotes: boolean;
    customer: boolean;
    planning: boolean;
    finance: boolean;
    assets?: boolean;
    read_only?: boolean;
    after_sales?: boolean;
    sync?: boolean;
    ai?: boolean;
};
export type Pagination = {
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
};
export type InstallationRow = {
    id: number;
    person_id: number | null;
    project_reference: string | null;
    site_name: string | null;
    service_type: string;
    status: string;
    phase: string | null;
    system_power_kw: string | null;
    customer_name: string;
    customer_company: string | null;
    technician_name: string | null;
    commercial_name?: string | null;
    cancellation_reason?: string | null;
    site_address_line_1: string | null;
    site_city: string | null;
    site_province_state: string | null;
    survey_date: string | null;
    scheduled_date: string | null;
    completed_date: string | null;
    site_notes?: string | null;
    cadastral_reference?: string | null;
    legalisation?: {
        cups: string | null;
        cau: string | null;
        cie_number: string | null;
        cie_date: string | null;
        commissioning_reference: string | null;
        commissioning_date: string | null;
    };
    technical_notes?: string | null;
    service_state?: string;
    open_tickets?: number;
    has_plan?: boolean;
    next_review?: string | null;
    last_review?: string | null;
    address?: string | null;
    coordinates?: string | null;
    people?: {
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
        role: string;
        ownership_percentage: string | null;
        is_primary: boolean;
    }[];
};
export const projectName = (
    row: Pick<InstallationRow, 'id' | 'project_reference' | 'site_name'>,
) => row.project_reference || row.site_name || 'Proyecto ' + row.id;
export const phaseLabels: Record<string, string> = {
    preparation: 'En preparación',
    execution: 'En ejecución',
    completed: 'Finalizados',
    after_sales: 'En postventa',
    cancelled: 'Cancelados',
    other: 'Otros estados',
};
export const attentionLabels: Record<string, string> = {
    blocked: 'Bloqueados',
    overdue: 'Atrasados',
    no_technician: 'Sin técnico',
    uninvoiced: 'Terminados sin facturar',
    no_reference: 'Sin referencia',
};
export const stateLabels: Record<string, string> = {
    lead: 'Pendiente',
    survey_booked: 'Visita programada',
    quoted: 'Presupuestado',
    approved: 'Aprobado',
    scheduled: 'Programado',
    in_progress: 'En ejecución',
    completed: 'Finalizado',
    cancelled: 'Cancelado',
};
export function projectUrl(filters: Filters, id?: number, tab?: string) {
    const params = new URLSearchParams(
        Object.entries(filters).filter(([, v]) => v !== '' && v != null),
    );
    params.delete('tab');
    params.delete('section_page');

    if (tab && tab !== 'summary') {
        params.set('tab', tab);
    }

    return (
        '/execution/projects' +
        (id ? '/' + id : '') +
        (params.size ? '?' + params : '')
    );
}
export const customerName = (row: InstallationRow) =>
    row.customer_company || row.customer_name || '—';
export const power = (value?: string | number | null) =>
    value == null
        ? '—'
        : new Intl.NumberFormat('es-ES', { maximumFractionDigits: 2 }).format(
              Number(value),
          ) + ' kW';
