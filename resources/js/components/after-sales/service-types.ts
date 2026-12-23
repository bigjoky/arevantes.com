export type Installation = {
    id: number;
    project_reference: string | null;
    site_name: string | null;
    service_type: string;
    status: string;
    customer?: {
        first_name: string;
        last_name: string | null;
        company_name: string | null;
    } | null;
    assets?: Asset[];
};
export type Asset = {
    id: number;
    asset_tag: string;
    name: string;
    category: string;
    status?: string;
    manufacturer?: string | null;
    model?: string | null;
    serial_number?: string | null;
    last_serviced_at?: string | null;
    service_count?: number;
    warranty_ends_on?: string | null;
};
export type StockProduct = {
    id: number;
    sku: string | null;
    name: string;
    supply_criticality: string;
};
export type User = { id: number; name: string };
export type WorkTemplate = { id: number; name: string; kind: string };
export type SlaPolicy = {
    id: number;
    name: string;
    priority: string;
    first_response_minutes: number;
    resolution_minutes: number;
    escalation_minutes: number;
};
export type Ticket = {
    id: number;
    number: string;
    kind: string;
    priority: string;
    status: string;
    title: string;
    description: string | null;
    resolution: string | null;
    first_response_due_at: string | null;
    resolution_due_at: string | null;
    escalation_level: number;
    satisfaction_rating: number | null;
    installation: Installation;
    assigned_user: User | null;
    work_order: { id: number; number: string; status: string } | null;
};
export type Plan = {
    id: number;
    name: string;
    version: number;
    service_level: string;
    coverage_type: string;
    included_visits: number | null;
    response_minutes: number | null;
    resolution_minutes: number | null;
    interval_months: number;
    lead_days: number;
    starts_on: string;
    contract_ends_on: string | null;
    renewal_notice_days: number;
    billing_frequency_months?: number | null;
    billing_amount?: string | null;
    next_billing_on?: string | null;
    next_due_on: string;
    last_completed_on: string | null;
    is_active: boolean;
    generate_work_order: boolean;
    scope: string | null;
    installation: Installation;
    assigned_user: User | null;
    template: WorkTemplate | null;
    covered_assets: Asset[];
    preventive_materials: {
        id: number;
        quantity_per_visit: string;
        expected_usage_percent: string;
        minimum_stock: string;
        notes: string | null;
        product: StockProduct;
    }[];
    versions: {
        id: number;
        version: number;
        change_note: string;
        created_at: string;
        creator: User | null;
    }[];
    renewal_opportunity: {
        id: number;
        code: string;
        title: string;
        stage: string;
    } | null;
    cycle_commitments: ServiceCycleCommitment[];
};
export type ServiceCycleCommitment = {
    id: number;
    maintenance_plan_version: number;
    period_starts_on: string;
    period_ends_on: string;
    status: string;
    planned_minutes: number;
    planned_revenue?: string;
    planned_labor_cost?: string;
    planned_material_cost?: string;
    planned_travel_cost?: string;
    approved_at: string;
    schedule_status: string;
    materialized_at: string | null;
    schedule_confirmed_at: string | null;
    completed_at: string | null;
    approver: User | null;
    completer: User | null;
    completion_summary: {
        completed_at: string;
        checklist_completed: number;
        checklist_required: number;
        evidence_total: number;
        pending_documents: number;
        consumed_quantity: number;
        minutes: number;
        travel_km: number;
        assets_serviced: number;
        next_due_on: string | null;
    } | null;
    service_ticket: { id: number; number: string; status: string } | null;
    work_order: {
        id: number;
        number: string;
        status: string;
        scheduled_start: string | null;
        scheduled_end: string | null;
    } | null;
    schedule_revisions: {
        id: number;
        version: number;
        status: string;
        scheduled_start: string;
        scheduled_end: string;
        reason: string;
    }[];
    billing: {
        id: number;
        status: string;
        net_amount: string;
        gross_amount: string;
        due_on: string;
        preparer: User | null;
        invoice: {
            id: number;
            number: string;
            status: string;
            amount: string;
            paid_amount: string;
            due_date: string;
        } | null;
    } | null;
    communications: {
        id: number;
        type: string;
        channel: string;
        status: string;
        subject: string;
        message: string;
        scheduled_for: string;
        confirmed_at: string | null;
        sent_at: string | null;
        delivery_note: string | null;
        confirmer: User | null;
        sender: User | null;
    }[];
};
export type Warranty = {
    id: number;
    installation_id: number;
    serial_number: string;
    status: string;
    warranty_starts_on: string | null;
    warranty_ends_on: string | null;
    product: { name: string; sku: string | null };
    installation: Installation | null;
};
export type Equipment = Asset & { installation: Installation };
export type ServiceCapacity = {
    summary: {
        due_plans: number;
        unassigned_plans: number;
        critical_unassigned: number;
        uncommitted_service_minutes: number;
        projected_overloaded_weeks: number;
    };
    weeks: {
        week_start: string;
        week_end: string;
        remaining_minutes: number;
        uncommitted_service_minutes: number;
        projected_remaining_minutes: number;
        projected_overload_minutes: number;
        due_plans: number;
        unassigned_plans: number;
        critical_unassigned: number;
    }[];
    disclaimer: string;
};
export type ServiceEconomics = {
    summary: {
        cycles: number;
        planned_revenue: number;
        planned_margin: number;
        settled_revenue: number;
        actual_cost: number;
        actual_margin: number;
        unsettled_cycles: number;
    } | null;
    cycles: {
        id: number;
        plan: string;
        plan_version: number;
        installation: string | null;
        business_line: string | null;
        period_starts_on: string;
        period_ends_on: string;
        status: string;
        planned_revenue: number;
        planned_cost: number;
        planned_margin: number;
        settled_revenue: number;
        actual_cost: number;
        actual_margin: number;
        tickets: number;
        approved_by: string | null;
    }[];
    definition: string;
};
