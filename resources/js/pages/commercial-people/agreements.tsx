import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/hooks/use-locale';

type Tier = { from: string; percent: string };
type Conditions = {
    type: string;
    base?: string;
    rate?: string;
    amount?: string;
    tiers?: Tier[];
    battery?: string;
    charger?: string;
};
type Version = {
    id: number;
    version: number;
    revision: number;
    status: string;
    effective_from: string;
    effective_until: string | null;
    superseded_at: string | null;
    conditions: Conditions;
    reason: string;
    notes: string | null;
};
type Assignment = {
    id: number;
    version: number;
    status: string;
    effective_from: string;
    reason: string;
    target_type: string;
    target_id: number;
    commission_mode: string | null;
};
type Exception = {
    id: number;
    agreement_version_id: number;
    scope_type: string;
    scope_id: number | null;
    priority: number;
    effective_from: string;
    effective_until: string | null;
    status: string;
    revision: number;
    reason: string;
    conditions: Conditions;
};
type Options = {
    commercials: { id: number; name: string }[];
    opportunities: { id: number; title: string }[];
    installations: {
        id: number;
        project_reference: string | null;
        site_name: string | null;
    }[];
};

function statusLabel(value: string, english: boolean): string {
    const labels: Record<string, [string, string]> = {
        draft: ['Borrador', 'Draft'],
        pending: ['Pendiente de revisión', 'Pending review'],
        approved: ['Aprobado', 'Approved'],
        confirmed: ['Confirmado', 'Confirmed'],
        created: ['Creación', 'Created'],
        edited: ['Edición', 'Edited'],
        submitted: ['Envío a revisión', 'Submitted'],
        rejected: ['Rechazado', 'Rejected'],
        percentage: ['Porcentual', 'Percentage'],
        fixed: ['Fija', 'Fixed'],
        progressive: ['Progresiva', 'Progressive'],
        opportunity: ['Oportunidad', 'Opportunity'],
        installation: ['Instalación', 'Installation'],
        all: ['General', 'General'],
    };

    return labels[value]?.[english ? 1 : 0] ?? value;
}
type Props = {
    commercial: { id: number; name: string };
    versions: Version[];
    decisions: {
        version_id: number;
        decision: string;
        reason: string;
        actor: string;
        created_at: string;
    }[];
    permissions: {
        edit: boolean;
        approve: boolean;
        assign: boolean;
        simulate: boolean;
    };
    assignments: Assignment[];
    assignmentMembers: {
        assignment_version_id: number;
        share: string;
        name: string;
    }[];
    assignmentOptions: Options | null;
    simulationInvoices: { id: number; number: string }[];
    exceptions: Exception[];
    exceptionsAvailable: boolean;
    exceptionDecisions: {
        exception_id: number;
        decision: string;
        reason: string;
        actor: string;
        created_at: string;
    }[];
    simulation: {
        amount: string | null;
        commission_mode?: string;
        total?: string | null;
        participants?: {
            id: number;
            name: string;
            share: string;
            amount: string | null;
            version?: number | null;
            rule?: string | null;
        }[];
        missing: string[];
        version: number | null;
        share: string;
        base?: string;
        invoice?: string;
        rule?: string;
        exception?: {
            id: number;
            scope: string;
            priority: number;
            reason: string;
        } | null;
        components?: {
            kind: string;
            from?: string;
            to?: string | null;
            base?: string;
            rate?: string;
            quantity?: number;
            amount_unrounded: string;
        }[];
    } | null;
};

function AgreementEditor({
    url,
    version,
    exceptionFor,
    english,
}: {
    url: string;
    version?: Version;
    exceptionFor?: number;
    english: boolean;
}) {
    const t = (es: string, en: string) => (english ? en : es);
    const conditions = version?.conditions;
    const form = useForm({
        revision: version?.revision ?? 0,
        effective_from: version?.effective_from.slice(0, 10) ?? '',
        effective_until: version?.effective_until?.slice(0, 10) ?? '',
        reason: '',
        notes: version?.notes ?? '',
        scope_type: 'all',
        scope_id: '',
        priority: '1',
        conditions: {
            type: conditions?.type ?? 'percentage',
            rate: conditions?.rate ?? '',
            amount: conditions?.amount ?? '',
            battery: conditions?.battery ?? '',
            charger: conditions?.charger ?? '',
            tiers: conditions?.tiers ?? [{ from: '0', percent: '' }],
        },
    });
    const { setData } = form;
    const revision = version?.revision;
    useEffect(() => {
        if (revision !== undefined) {
            setData('revision', revision);
        }
    }, [revision, setData]);
    function setCondition<K extends keyof typeof form.data.conditions>(
        key: K,
        value: (typeof form.data.conditions)[K],
    ) {
        form.setData('conditions', { ...form.data.conditions, [key]: value });
    }
    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.transform((data) => {
            const c = data.conditions;
            const rule: Conditions = { type: c.type };

            if (c.type !== 'fixed') {
                rule.base = 'issued_invoice_net';
            }

            if (c.type === 'percentage') {
                rule.rate = c.rate;
            }

            if (c.type === 'fixed') {
                rule.amount = c.amount;
            }

            if (c.type === 'progressive') {
                rule.tiers = c.tiers;
            }

            if (c.battery) {
                rule.battery = c.battery;
            }

            if (c.charger) {
                rule.charger = c.charger;
            }

            return {
                ...(version ? { revision: data.revision } : {}),
                effective_from: data.effective_from,
                effective_until: data.effective_until || null,
                reason: data.reason,
                notes: data.notes || null,
                ...(exceptionFor
                    ? {
                          scope_type: data.scope_type,
                          scope_id:
                              data.scope_type === 'all' ? null : data.scope_id,
                          priority: data.priority,
                      }
                    : {}),
                conditions: rule,
            };
        });

        if (exceptionFor) {
            form.post(`${url}/${exceptionFor}/exceptions`, {
                preserveScroll: true,
                onSuccess: () => form.reset(),
            });
        } else if (version) {
            form.patch(`${url}/${version.id}`, { preserveScroll: true });
        } else {
            form.post(url, {
                preserveScroll: true,
                onSuccess: () => form.reset(),
            });
        }
    }
    const inputClass = 'mt-1 w-full';

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-xl border bg-white p-5 text-slate-900 dark:bg-card dark:text-foreground"
        >
            <h3 className="font-semibold">
                {exceptionFor
                    ? t('Nueva excepción negociada', 'New negotiated exception')
                    : version
                      ? t('Editar borrador', 'Edit draft')
                      : t('Nuevo borrador', 'New draft')}
            </h3>
            {Object.keys(form.errors).length > 0 && (
                <div
                    role="alert"
                    className="rounded-md border border-destructive p-3 text-sm text-destructive"
                >
                    {Object.values(form.errors).join(' · ')}
                </div>
            )}
            <div className="grid gap-4 md:grid-cols-2">
                {exceptionFor && (
                    <>
                        <label>
                            {t('Alcance', 'Scope')}
                            <select
                                className="mt-1 h-10 w-full rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                                value={form.data.scope_type}
                                onChange={(e) =>
                                    form.setData('scope_type', e.target.value)
                                }
                            >
                                <option value="all">
                                    {t('General', 'General')}
                                </option>
                                <option value="installation">
                                    {t('Instalación', 'Installation')}
                                </option>
                                <option value="opportunity">
                                    {t('Oportunidad', 'Opportunity')}
                                </option>
                            </select>
                        </label>
                        {form.data.scope_type !== 'all' && (
                            <label>
                                {t(
                                    'Identificador de la operación',
                                    'Operation ID',
                                )}
                                <Input
                                    type="number"
                                    min="1"
                                    required
                                    value={form.data.scope_id}
                                    onChange={(e) =>
                                        form.setData('scope_id', e.target.value)
                                    }
                                />
                            </label>
                        )}
                        <label>
                            {t('Prioridad (1–1000)', 'Priority (1–1000)')}
                            <Input
                                type="number"
                                min="1"
                                max="1000"
                                required
                                value={form.data.priority}
                                onChange={(e) =>
                                    form.setData('priority', e.target.value)
                                }
                            />
                        </label>
                    </>
                )}
                <label>
                    {t('Inicio de vigencia', 'Effective from')}
                    <Input
                        className={inputClass}
                        type="date"
                        value={form.data.effective_from}
                        onChange={(e) =>
                            form.setData('effective_from', e.target.value)
                        }
                        required
                    />
                </label>
                <label>
                    {t(
                        'Fin de vigencia (opcional)',
                        'Effective until (optional)',
                    )}
                    <Input
                        className={inputClass}
                        type="date"
                        value={form.data.effective_until}
                        onChange={(e) =>
                            form.setData('effective_until', e.target.value)
                        }
                    />
                </label>
                <label>
                    {t('Tipo de regla', 'Rule type')}
                    <select
                        className="mt-1 h-10 w-full rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                        value={form.data.conditions.type}
                        onChange={(e) => setCondition('type', e.target.value)}
                    >
                        <option value="percentage">
                            {t('Porcentual', 'Percentage')}
                        </option>
                        <option value="fixed">{t('Fija', 'Fixed')}</option>
                        <option value="progressive">
                            {t('Progresiva', 'Progressive')}
                        </option>
                    </select>
                </label>
                {form.data.conditions.type !== 'fixed' && (
                    <p className="text-sm">
                        {t(
                            'Base: importe neto de factura emitida, sin IVA.',
                            'Base: net amount of an issued invoice, excluding VAT.',
                        )}
                    </p>
                )}
                {form.data.conditions.type === 'percentage' && (
                    <label>
                        {t('Porcentaje', 'Percentage')}
                        <Input
                            className={inputClass}
                            inputMode="decimal"
                            value={form.data.conditions.rate}
                            onChange={(e) =>
                                setCondition('rate', e.target.value)
                            }
                            required
                        />
                    </label>
                )}
                {form.data.conditions.type === 'fixed' && (
                    <label>
                        {t('Importe fijo (€)', 'Fixed amount (€)')}
                        <Input
                            className={inputClass}
                            inputMode="decimal"
                            value={form.data.conditions.amount}
                            onChange={(e) =>
                                setCondition('amount', e.target.value)
                            }
                            required
                        />
                    </label>
                )}
                <label>
                    {t('Incentivo por batería (€)', 'Battery incentive (€)')}
                    <Input
                        className={inputClass}
                        inputMode="decimal"
                        value={form.data.conditions.battery}
                        onChange={(e) =>
                            setCondition('battery', e.target.value)
                        }
                    />
                </label>
                <label>
                    {t('Incentivo por cargador (€)', 'Charger incentive (€)')}
                    <Input
                        className={inputClass}
                        inputMode="decimal"
                        value={form.data.conditions.charger}
                        onChange={(e) =>
                            setCondition('charger', e.target.value)
                        }
                    />
                </label>
            </div>
            {form.data.conditions.type === 'progressive' && (
                <fieldset className="space-y-2">
                    <legend className="font-medium">
                        {t('Tramos progresivos', 'Progressive tiers')}
                    </legend>
                    {form.data.conditions.tiers.map((tier, index) => (
                        <div
                            className="flex flex-wrap items-end gap-2"
                            key={index}
                        >
                            <label>
                                {t('Desde (€)', 'From (€)')}
                                <Input
                                    inputMode="decimal"
                                    value={tier.from}
                                    onChange={(e) =>
                                        setCondition(
                                            'tiers',
                                            form.data.conditions.tiers.map(
                                                (x, i) =>
                                                    i === index
                                                        ? {
                                                              ...x,
                                                              from: e.target
                                                                  .value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                    required
                                />
                            </label>
                            <label>
                                {t('Porcentaje', 'Percentage')}
                                <Input
                                    inputMode="decimal"
                                    value={tier.percent}
                                    onChange={(e) =>
                                        setCondition(
                                            'tiers',
                                            form.data.conditions.tiers.map(
                                                (x, i) =>
                                                    i === index
                                                        ? {
                                                              ...x,
                                                              percent:
                                                                  e.target
                                                                      .value,
                                                          }
                                                        : x,
                                            ),
                                        )
                                    }
                                    required
                                />
                            </label>
                            {index > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="bg-white text-slate-900 dark:bg-white dark:text-slate-900"
                                    onClick={() =>
                                        setCondition(
                                            'tiers',
                                            form.data.conditions.tiers.filter(
                                                (_, i) => i !== index,
                                            ),
                                        )
                                    }
                                >
                                    {t('Quitar', 'Remove')}
                                </Button>
                            )}
                        </div>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        className="bg-white text-slate-900 dark:bg-white dark:text-slate-900"
                        onClick={() =>
                            setCondition('tiers', [
                                ...form.data.conditions.tiers,
                                { from: '', percent: '' },
                            ])
                        }
                    >
                        {t('Añadir tramo', 'Add tier')}
                    </Button>
                </fieldset>
            )}
            <label className="block">
                {t('Motivo de la revisión', 'Reason for revision')}
                <Input
                    className={inputClass}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    minLength={10}
                    required
                />
            </label>
            <label className="block">
                {t('Observaciones', 'Notes')}
                <Input
                    className={inputClass}
                    value={form.data.notes}
                    onChange={(e) => form.setData('notes', e.target.value)}
                />
            </label>
            <Button disabled={form.processing}>
                {form.processing
                    ? t('Guardando…', 'Saving…')
                    : t('Guardar borrador', 'Save draft')}
            </Button>
        </form>
    );
}

function Decision({
    url,
    version,
    action,
    english,
}: {
    url: string;
    version: Version;
    action: 'submit' | 'approve' | 'reject';
    english: boolean;
}) {
    const form = useForm({ revision: version.revision, reason: '' });
    const { setData } = form;
    useEffect(() => {
        setData('revision', version.revision);
    }, [version.revision, setData]);
    const labels = {
        submit: english ? 'Send for review' : 'Enviar a revisión',
        approve: english ? 'Approve' : 'Aprobar',
        reject: english ? 'Reject' : 'Rechazar',
    };

    return (
        <form
            className="flex flex-wrap items-end gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`${url}/${version.id}/${action}`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset('reason'),
                });
            }}
        >
            <label className="grow text-sm">
                {english ? 'Decision reason' : 'Motivo de la decisión'}
                <Input
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    minLength={10}
                    required
                />
            </label>
            <Button
                variant="outline"
                className="bg-white text-slate-900 dark:bg-white dark:text-slate-900"
                disabled={form.processing}
            >
                {labels[action]}
            </Button>
            {Object.keys(form.errors).length > 0 && (
                <p role="alert" className="w-full text-sm text-destructive">
                    {Object.values(form.errors).join(' · ')}
                </p>
            )}
        </form>
    );
}

function ExceptionApproval({
    url,
    exception,
    english,
}: {
    url: string;
    exception: Exception;
    english: boolean;
}) {
    const form = useForm({ revision: exception.revision, reason: '' });

    return (
        <form
            className="flex flex-wrap items-end gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(
                    `${url}/${exception.agreement_version_id}/exceptions/${exception.id}/approve`,
                    { preserveScroll: true },
                );
            }}
        >
            <label className="grow text-sm">
                {english ? 'Approval reason' : 'Motivo de aprobación'}
                <Input
                    required
                    minLength={10}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                />
            </label>
            <Button
                variant="outline"
                className="bg-white text-slate-900 dark:bg-white dark:text-slate-900"
                disabled={form.processing}
            >
                {english ? 'Approve exception' : 'Aprobar excepción'}
            </Button>
            {Object.keys(form.errors).length > 0 && (
                <p role="alert" className="w-full text-destructive">
                    {Object.values(form.errors).join(' · ')}
                </p>
            )}
        </form>
    );
}

function ExceptionDecision({
    url,
    exception,
    english,
    action,
}: {
    url: string;
    exception: Exception;
    english: boolean;
    action: 'submit' | 'reject';
}) {
    const form = useForm({
        revision: exception.revision,
        reason: '',
        confirmed: false,
    });
    const rejection = action === 'reject';

    return (
        <form
            className="flex flex-wrap items-end gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(
                    `${url}/${exception.agreement_version_id}/exceptions/${exception.id}/${action}`,
                    { preserveScroll: true },
                );
            }}
        >
            <label className="grow text-sm">
                {rejection
                    ? english
                        ? 'Reason for rejection'
                        : 'Motivo del rechazo'
                    : english
                      ? 'Reason for review'
                      : 'Motivo del envío'}
                <Input
                    required
                    minLength={10}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                />
            </label>
            {rejection && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        required
                        checked={form.data.confirmed}
                        onChange={(event) =>
                            form.setData('confirmed', event.target.checked)
                        }
                    />
                    {english
                        ? 'I confirm this rejection'
                        : 'Confirmo el rechazo de esta excepción'}
                </label>
            )}
            <Button
                variant="outline"
                className="bg-white text-slate-900 dark:bg-white dark:text-slate-900"
                disabled={form.processing}
            >
                {rejection
                    ? english
                        ? 'Reject exception'
                        : 'Rechazar excepción'
                    : english
                      ? 'Submit for review'
                      : 'Enviar excepción a revisión'}
            </Button>
            {Object.keys(form.errors).length > 0 && (
                <p role="alert" className="w-full text-destructive">
                    {Object.values(form.errors).join(' · ')}
                </p>
            )}
        </form>
    );
}

function Assignments({
    commercial,
    options,
    assignments,
    members,
    english,
}: {
    commercial: Props['commercial'];
    options: Options;
    assignments: Assignment[];
    members: Props['assignmentMembers'];
    english: boolean;
}) {
    const t = (es: string, en: string) => (english ? en : es);
    const root = `/commercial/people/${commercial.id}/assignments`;
    const form = useForm({
        target_type: 'opportunity',
        commission_mode: '',
        pool_commercial_user_id: '',
        target_id: '',
        effective_from: '',
        reason: '',
        members: [{ commercial_user_id: String(commercial.id), share: '' }],
    });
    const confirm = useForm({});
    const choices =
        form.data.target_type === 'opportunity'
            ? options.opportunities.map((x) => ({ id: x.id, label: x.title }))
            : options.installations.map((x) => ({
                  id: x.id,
                  label: x.project_reference || x.site_name || `#${x.id}`,
              }));

    return (
        <section className="space-y-4">
            <h2 className="text-xl font-semibold">
                {t('Repartos comerciales', 'Commercial allocations')}
            </h2>
            <form
                className="space-y-4 rounded-xl border bg-white p-5 text-slate-900 dark:bg-card dark:text-foreground"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(root, { preserveScroll: true });
                }}
            >
                {Object.keys(form.errors).length > 0 && (
                    <p role="alert" className="text-destructive">
                        {Object.values(form.errors).join(' · ')}
                    </p>
                )}
                <div className="grid gap-4 md:grid-cols-2">
                    <label>
                        {t('Tipo de operación', 'Operation type')}
                        <select
                            className="mt-1 h-10 w-full rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                            value={form.data.target_type}
                            onChange={(e) =>
                                form.setData((data) => ({
                                    ...data,
                                    target_type: e.target.value,
                                    target_id: '',
                                }))
                            }
                        >
                            <option value="opportunity">
                                {t('Oportunidad', 'Opportunity')}
                            </option>
                            <option value="installation">
                                {t('Instalación', 'Installation')}
                            </option>
                        </select>
                    </label>
                    <label>
                        {t('Operación', 'Operation')}
                        <select
                            required
                            className="mt-1 h-10 w-full rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                            value={form.data.target_id}
                            onChange={(e) =>
                                form.setData('target_id', e.target.value)
                            }
                        >
                            <option value="">
                                {t('Seleccionar', 'Select')}
                            </option>
                            {choices.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        {t('Fecha efectiva', 'Effective date')}
                        <Input
                            type="date"
                            value={form.data.effective_from}
                            onChange={(e) =>
                                form.setData('effective_from', e.target.value)
                            }
                            required
                        />
                    </label>
                    <label>
                        {t('Motivo', 'Reason')}
                        <Input
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                            minLength={10}
                            required
                        />
                    </label>
                </div>
                <label className="block">
                    {t('Modalidad de comisión', 'Commission mode')}
                    <select
                        required
                        className="mt-1 h-10 w-full rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                        value={form.data.commission_mode}
                        onChange={(e) =>
                            form.setData((data) => ({
                                ...data,
                                commission_mode: e.target.value,
                                pool_commercial_user_id: '',
                            }))
                        }
                    >
                        <option value="">{t('Seleccionar', 'Select')}</option>
                        <option value="pool">
                            {t('Bolsa común', 'Common pool')}
                        </option>
                        <option value="individual">
                            {t('Derechos individuales', 'Individual rights')}
                        </option>
                    </select>
                </label>
                {form.data.commission_mode === 'pool' && (
                    <label className="block">
                        {t(
                            'Comercial cuyo acuerdo define la bolsa',
                            'Commercial whose agreement defines the pool',
                        )}
                        <select
                            required
                            className="mt-1 h-10 w-full rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                            value={form.data.pool_commercial_user_id}
                            onChange={(e) =>
                                form.setData(
                                    'pool_commercial_user_id',
                                    e.target.value,
                                )
                            }
                        >
                            <option value="">
                                {t('Seleccionar', 'Select')}
                            </option>
                            {options.commercials
                                .filter((x) =>
                                    form.data.members.some(
                                        (m) =>
                                            m.commercial_user_id ===
                                            String(x.id),
                                    ),
                                )
                                .map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.name}
                                    </option>
                                ))}
                        </select>
                    </label>
                )}
                {form.data.commission_mode === 'individual' && (
                    <p>
                        {t(
                            'Cada acuerdo se calcula sobre la base completa; la participación no reduce el derecho individual.',
                            'Each agreement uses the full base; the share does not reduce the individual right.',
                        )}
                    </p>
                )}
                <fieldset className="space-y-3">
                    <legend>
                        {t(
                            'Participantes y porcentaje',
                            'Participants and percentage',
                        )}
                    </legend>
                    {form.data.members.map((member, index) => (
                        <div
                            key={index}
                            className="flex flex-wrap items-end gap-2"
                        >
                            <label>
                                {t('Comercial', 'Commercial')}
                                <select
                                    className="block h-10 rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                                    value={member.commercial_user_id}
                                    disabled={index === 0}
                                    onChange={(e) =>
                                        form.setData(
                                            'members',
                                            form.data.members.map((x, i) =>
                                                i === index
                                                    ? {
                                                          ...x,
                                                          commercial_user_id:
                                                              e.target.value,
                                                      }
                                                    : x,
                                            ),
                                        )
                                    }
                                >
                                    {options.commercials.map((x) => (
                                        <option key={x.id} value={x.id}>
                                            {x.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                {t('Participación (%)', 'Share (%)')}
                                <Input
                                    inputMode="decimal"
                                    value={member.share}
                                    onChange={(e) =>
                                        form.setData(
                                            'members',
                                            form.data.members.map((x, i) =>
                                                i === index
                                                    ? {
                                                          ...x,
                                                          share: e.target.value,
                                                      }
                                                    : x,
                                            ),
                                        )
                                    }
                                    required
                                />
                            </label>
                            {index > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="bg-white text-slate-900 dark:bg-white dark:text-slate-900"
                                    onClick={() =>
                                        form.setData(
                                            'members',
                                            form.data.members.filter(
                                                (_, i) => i !== index,
                                            ),
                                        )
                                    }
                                >
                                    {t('Quitar', 'Remove')}
                                </Button>
                            )}
                        </div>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        className="bg-white text-slate-900 dark:bg-white dark:text-slate-900"
                        onClick={() =>
                            form.setData('members', [
                                ...form.data.members,
                                {
                                    commercial_user_id: String(
                                        options.commercials.find(
                                            (x) =>
                                                !form.data.members.some(
                                                    (m) =>
                                                        m.commercial_user_id ===
                                                        String(x.id),
                                                ),
                                        )?.id ?? '',
                                    ),
                                    share: '',
                                },
                            ])
                        }
                    >
                        {t('Añadir comercial', 'Add commercial')}
                    </Button>
                </fieldset>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'El borrador puede estar incompleto; para confirmarlo debe sumar el 100 %.',
                        'A draft can be incomplete; confirmation requires exactly 100%.',
                    )}
                </p>
                <Button disabled={form.processing}>
                    {t('Guardar reparto', 'Save allocation')}
                </Button>
            </form>
            {Object.keys(confirm.errors).length > 0 && (
                <p role="alert" className="text-destructive">
                    {Object.values(confirm.errors).join(' · ')}
                </p>
            )}
            {assignments.length === 0 && (
                <p>
                    {t(
                        'No hay repartos registrados.',
                        'No allocations recorded.',
                    )}
                </p>
            )}
            {assignments.map((item) => (
                <article
                    key={item.id}
                    className="space-y-2 rounded-xl border bg-white p-4 text-slate-900 dark:bg-card dark:text-foreground"
                >
                    <p className="font-medium">
                        {statusLabel(item.target_type, english)} #
                        {item.target_id} · {t('versión', 'version')}{' '}
                        {item.version} · {statusLabel(item.status, english)}
                    </p>
                    <p>
                        {item.effective_from} · {item.reason}
                    </p>
                    <p>
                        {item.commission_mode === 'pool'
                            ? t('Modalidad: bolsa común', 'Mode: common pool')
                            : item.commission_mode === 'individual'
                              ? t(
                                    'Modalidad: derechos individuales',
                                    'Mode: individual rights',
                                )
                              : t(
                                    'Pendiente de revisión: reparto histórico sin modalidad.',
                                    'Review required: historical allocation has no mode.',
                                )}
                    </p>
                    <ul>
                        {members
                            .filter((x) => x.assignment_version_id === item.id)
                            .map((x, index) => (
                                <li key={index}>
                                    {`${x.name} — ${x.share} %`}
                                </li>
                            ))}
                    </ul>
                    {item.status === 'draft' && (
                        <Button
                            variant="outline"
                            className="bg-white text-slate-900 dark:bg-white dark:text-slate-900"
                            disabled={confirm.processing}
                            onClick={() =>
                                confirm.post(`${root}/${item.id}/confirm`, {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {t('Confirmar reparto', 'Confirm allocation')}
                        </Button>
                    )}
                </article>
            ))}
        </section>
    );
}

export default function Agreements({
    commercial,
    versions,
    decisions,
    permissions,
    assignments,
    assignmentMembers,
    assignmentOptions,
    simulation,
    simulationInvoices,
    exceptions,
    exceptionsAvailable,
    exceptionDecisions,
}: Props) {
    const { locale } = useLocale();
    const english = locale === 'en';
    const t = (es: string, en: string) => (english ? en : es);
    const url = `/commercial/people/${commercial.id}/agreements`;
    const simulationQuery = new URLSearchParams(
        usePage().url.split('?')[1] ?? '',
    );

    return (
        <main className="mx-auto min-h-screen max-w-6xl space-y-6 bg-slate-50 p-4 text-slate-900 md:p-8 dark:bg-muted dark:text-foreground dark:[&_input]:bg-card dark:[&_input]:text-foreground">
            <Head title={t('Acuerdos comerciales', 'Commercial agreements')} />
            <header>
                <Link
                    className="text-sm underline"
                    href={`/commercial/people/${commercial.id}`}
                >
                    ← {commercial.name}
                </Link>
                <h1 className="mt-3 text-3xl font-semibold">
                    {t('Acuerdos comerciales', 'Commercial agreements')}
                </h1>
                <p className="mt-2 text-muted-foreground">
                    {t(
                        'Condiciones versionadas y decisiones de revisión.',
                        'Versioned terms and review decisions.',
                    )}
                </p>
            </header>
            {permissions.edit && (
                <AgreementEditor url={url} english={english} />
            )}
            <section className="space-y-4">
                <h2 className="text-xl font-semibold">
                    {t('Histórico de versiones', 'Version history')}
                </h2>
                {versions.length === 0 && (
                    <p>{t('Todavía no hay acuerdos.', 'No agreements yet.')}</p>
                )}
                {versions.map((version) => (
                    <article
                        key={version.id}
                        className="space-y-4 rounded-xl border bg-white p-5 text-slate-900 dark:bg-card dark:text-foreground"
                    >
                        <h3 className="font-semibold">
                            {t('Versión', 'Version')} {version.version} ·{' '}
                            {statusLabel(version.status, english)}
                        </h3>
                        <p className="text-sm">
                            {version.effective_from.slice(0, 10)} —{' '}
                            {version.effective_until?.slice(0, 10) ??
                                t('sin fecha final', 'no end date')}
                        </p>
                        {version.superseded_at && (
                            <p className="text-sm">
                                {t('Sustituido a partir de', 'Superseded from')}{' '}
                                {version.superseded_at}
                            </p>
                        )}
                        <dl className="grid gap-2 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="font-medium">
                                    {t('Regla', 'Rule')}
                                </dt>
                                <dd>
                                    {statusLabel(
                                        version.conditions.type,
                                        english,
                                    )}
                                </dd>
                            </div>
                            {version.conditions.rate && (
                                <div>
                                    <dt>{t('Porcentaje', 'Percentage')}</dt>
                                    <dd>{version.conditions.rate} %</dd>
                                </div>
                            )}
                            {version.conditions.amount && (
                                <div>
                                    <dt>{t('Importe fijo', 'Fixed amount')}</dt>
                                    <dd>{version.conditions.amount} €</dd>
                                </div>
                            )}
                            {version.conditions.battery && (
                                <div>
                                    <dt>{t('Batería', 'Battery')}</dt>
                                    <dd>{version.conditions.battery} €</dd>
                                </div>
                            )}
                            {version.conditions.charger && (
                                <div>
                                    <dt>{t('Cargador', 'Charger')}</dt>
                                    <dd>{version.conditions.charger} €</dd>
                                </div>
                            )}
                        </dl>
                        {version.conditions.tiers && (
                            <ul className="text-sm">
                                {version.conditions.tiers.map((tier, index) => (
                                    <li key={index}>
                                        {t('Desde', 'From')} {tier.from} €:{' '}
                                        {tier.percent} %
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="text-sm">{version.reason}</p>
                        {exceptionsAvailable &&
                            version.status === 'approved' && (
                                <section className="space-y-3 rounded-md border p-3">
                                    <h4 className="font-semibold">
                                        {t(
                                            'Excepciones negociadas',
                                            'Negotiated exceptions',
                                        )}
                                    </h4>
                                    <p className="text-sm">
                                        {t(
                                            'Una excepción específica prevalece sobre una general; dentro del mismo alcance prevalece la prioridad mayor.',
                                            'A specific exception takes precedence over a general one; within the same scope, the highest priority wins.',
                                        )}
                                    </p>
                                    {exceptions
                                        .filter(
                                            (item) =>
                                                item.agreement_version_id ===
                                                version.id,
                                        )
                                        .map((item) => (
                                            <article
                                                key={item.id}
                                                className="space-y-2 rounded-md border p-3"
                                            >
                                                <p>
                                                    {statusLabel(
                                                        item.status,
                                                        english,
                                                    )}{' '}
                                                    ·{' '}
                                                    {statusLabel(
                                                        item.scope_type,
                                                        english,
                                                    )}{' '}
                                                    {item.scope_id
                                                        ? `#${item.scope_id}`
                                                        : ''}{' '}
                                                    ·{' '}
                                                    {t('prioridad', 'priority')}{' '}
                                                    {item.priority}
                                                </p>
                                                <p>
                                                    {item.effective_from} —{' '}
                                                    {item.effective_until ??
                                                        t(
                                                            'sin fecha final',
                                                            'no end date',
                                                        )}{' '}
                                                    ·{' '}
                                                    {statusLabel(
                                                        item.conditions.type,
                                                        english,
                                                    )}{' '}
                                                    {item.conditions.rate
                                                        ? `${item.conditions.rate}%`
                                                        : item.conditions.amount
                                                          ? `${item.conditions.amount} €`
                                                          : ''}
                                                </p>
                                                <p>{item.reason}</p>
                                                {exceptionDecisions
                                                    .filter(
                                                        (decision) =>
                                                            decision.exception_id ===
                                                            item.id,
                                                    )
                                                    .map((decision, index) => (
                                                        <p
                                                            key={index}
                                                            className="text-sm"
                                                        >
                                                            {
                                                                decision.created_at
                                                            }{' '}
                                                            · {decision.actor} ·{' '}
                                                            {statusLabel(
                                                                decision.decision,
                                                                english,
                                                            )}{' '}
                                                            · {decision.reason}
                                                        </p>
                                                    ))}
                                                {permissions.edit &&
                                                    item.status === 'draft' && (
                                                        <ExceptionDecision
                                                            url={url}
                                                            exception={item}
                                                            english={english}
                                                            action="submit"
                                                        />
                                                    )}
                                                {permissions.approve &&
                                                    item.status ===
                                                        'pending' && (
                                                        <ExceptionDecision
                                                            url={url}
                                                            exception={item}
                                                            english={english}
                                                            action="reject"
                                                        />
                                                    )}
                                                {permissions.approve &&
                                                    (item.status === 'draft' ||
                                                        item.status ===
                                                            'pending') && (
                                                        <ExceptionApproval
                                                            url={url}
                                                            exception={item}
                                                            english={english}
                                                        />
                                                    )}
                                            </article>
                                        ))}
                                    {permissions.edit && (
                                        <details>
                                            <summary className="cursor-pointer underline">
                                                {t(
                                                    'Crear excepción',
                                                    'Create exception',
                                                )}
                                            </summary>
                                            <AgreementEditor
                                                url={url}
                                                exceptionFor={version.id}
                                                english={english}
                                            />
                                        </details>
                                    )}
                                </section>
                            )}
                        {permissions.edit && version.status === 'draft' && (
                            <>
                                <AgreementEditor
                                    url={url}
                                    version={version}
                                    english={english}
                                />
                                <Decision
                                    url={url}
                                    version={version}
                                    action="submit"
                                    english={english}
                                />
                            </>
                        )}
                        {permissions.approve &&
                            version.status === 'pending' && (
                                <>
                                    <Decision
                                        url={url}
                                        version={version}
                                        action="approve"
                                        english={english}
                                    />
                                    <Decision
                                        url={url}
                                        version={version}
                                        action="reject"
                                        english={english}
                                    />
                                </>
                            )}
                        <div className="space-y-1 text-sm">
                            <h4 className="font-medium">
                                {t('Decisiones', 'Decisions')}
                            </h4>
                            {decisions
                                .filter(
                                    (item) => item.version_id === version.id,
                                )
                                .map((item, index) => (
                                    <p key={index}>
                                        {item.created_at} · {item.actor} ·{' '}
                                        {statusLabel(item.decision, english)} ·{' '}
                                        {item.reason}
                                    </p>
                                ))}
                        </div>
                    </article>
                ))}
            </section>
            {permissions.assign && assignmentOptions && (
                <Assignments
                    commercial={commercial}
                    options={assignmentOptions}
                    assignments={assignments}
                    members={assignmentMembers}
                    english={english}
                />
            )}
            {permissions.simulate && (
                <section className="space-y-4 rounded-xl border bg-white p-5 text-slate-900 dark:bg-card dark:text-foreground">
                    <h2 className="text-xl font-semibold">
                        {t(
                            'Simulación con acuerdo guardado',
                            'Simulation using saved agreement',
                        )}
                    </h2>
                    <p className="text-sm">
                        {t(
                            'Consulta de solo lectura. La base se obtiene de una factura emitida y vinculada; no crea pagos ni liquidaciones.',
                            'Read-only preview. The base comes from a linked issued invoice; no payments or settlements are created.',
                        )}
                    </p>
                    {simulationInvoices.length === 0 && (
                        <p className="text-sm">
                            {t(
                                'No hay facturas emitidas vinculadas a los repartos confirmados.',
                                'No issued invoices are linked to confirmed allocations.',
                            )}
                        </p>
                    )}
                    <form method="get" className="grid gap-4 md:grid-cols-3">
                        <label>
                            {t('Reparto confirmado', 'Confirmed allocation')}
                            <select
                                name="simulation_assignment"
                                defaultValue={
                                    simulationQuery.get(
                                        'simulation_assignment',
                                    ) ?? ''
                                }
                                required
                                className="mt-1 h-10 w-full rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                            >
                                <option value="">
                                    {t('Seleccionar', 'Select')}
                                </option>
                                {assignments
                                    .filter((x) => x.status === 'confirmed')
                                    .map((x) => (
                                        <option key={x.id} value={x.id}>
                                            {statusLabel(
                                                x.target_type,
                                                english,
                                            )}{' '}
                                            #{x.target_id} · {x.effective_from}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        <label>
                            {t('Factura emitida', 'Issued invoice')}
                            <select
                                name="simulation_invoice"
                                defaultValue={
                                    simulationQuery.get('simulation_invoice') ??
                                    ''
                                }
                                required
                                className="mt-1 h-10 w-full rounded-md border bg-white px-3 text-slate-900 dark:bg-card dark:text-foreground"
                            >
                                <option value="">
                                    {t('Seleccionar', 'Select')}
                                </option>
                                {simulationInvoices.map((invoice) => (
                                    <option key={invoice.id} value={invoice.id}>
                                        {invoice.number}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            {t('Fecha de referencia', 'Reference date')}
                            <Input
                                name="simulation_date"
                                defaultValue={
                                    simulationQuery.get('simulation_date') ?? ''
                                }
                                type="date"
                                required
                            />
                        </label>
                        <Button
                            disabled={
                                simulationInvoices.length === 0 ||
                                !assignments.some(
                                    (x) => x.status === 'confirmed',
                                )
                            }
                        >
                            {t('Simular', 'Simulate')}
                        </Button>
                    </form>
                    {simulation && (
                        <div
                            role="status"
                            data-localize="off"
                            className="space-y-1 rounded-md border p-3"
                        >
                            <p>
                                {t('Versión del acuerdo', 'Agreement version')}:{' '}
                                {simulation.version ?? '—'} ·{' '}
                                {t('Participación', 'Share')}:{' '}
                                {simulation.share} %
                            </p>
                            {simulation.commission_mode && (
                                <p>
                                    {t('Modalidad', 'Mode')}:{' '}
                                    {simulation.commission_mode === 'pool'
                                        ? t('Bolsa común', 'Common pool')
                                        : t(
                                              'Derechos individuales',
                                              'Individual rights',
                                          )}
                                </p>
                            )}
                            {simulation.commission_mode === 'pool' &&
                                simulation.total != null && (
                                    <p>
                                        {t(
                                            'Céntimos distribuidos por restos mayores; los empates se resuelven por identificador de comercial ascendente.',
                                            'Cents are allocated by largest remainder; ties use ascending commercial ID.',
                                        )}
                                    </p>
                                )}
                            {simulation.participants &&
                                simulation.participants.length > 0 && (
                                    <ul>
                                        {simulation.participants.map((p) => (
                                            <li key={p.id}>
                                                {p.name} — {p.share}% —{' '}
                                                {p.amount ??
                                                    t(
                                                        'No disponible',
                                                        'Unavailable',
                                                    )}{' '}
                                                €{' '}
                                                {p.version != null &&
                                                    ` · v${p.version} · ${statusLabel(p.rule ?? '', english)}`}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            {simulation.total != null && (
                                <p>
                                    {t(
                                        'Total de comisiones',
                                        'Total commissions',
                                    )}
                                    : {simulation.total} €
                                </p>
                            )}
                            {simulation.invoice && (
                                <p>
                                    {t('Factura', 'Invoice')}:{' '}
                                    {simulation.invoice} ·{' '}
                                    {t('Base sin IVA', 'Base excluding VAT')}:{' '}
                                    {simulation.base} €
                                </p>
                            )}
                            {simulation.exception && (
                                <p>
                                    {t(
                                        'Excepción aplicada',
                                        'Applied exception',
                                    )}{' '}
                                    #{simulation.exception.id} ·{' '}
                                    {statusLabel(
                                        simulation.exception.scope,
                                        english,
                                    )}{' '}
                                    · {t('prioridad', 'priority')}{' '}
                                    {simulation.exception.priority} ·{' '}
                                    {simulation.exception.reason}
                                </p>
                            )}
                            {!!simulation.components?.length && (
                                <div>
                                    <p>
                                        {simulation.commission_mode ===
                                        'individual'
                                            ? t(
                                                  'Desglose del acuerdo seleccionado, sin redondeos intermedios',
                                                  'Selected agreement breakdown, without intermediate rounding',
                                              )
                                            : t(
                                                  'Desglose antes del reparto y sin redondeos intermedios',
                                                  'Breakdown before allocation and intermediate rounding',
                                              )}
                                    </p>
                                    <ul>
                                        {simulation.components.map(
                                            (component, index) => (
                                                <li key={index}>
                                                    {component.kind === 'tier'
                                                        ? `${t('Tramo', 'Tier')} ${component.from}–${component.to ?? '∞'}: ${component.base} × ${component.rate}%`
                                                        : statusLabel(
                                                              component.kind,
                                                              english,
                                                          )}{' '}
                                                    —{' '}
                                                    {component.amount_unrounded}{' '}
                                                    €
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </div>
                            )}
                            {simulation.amount === null ? (
                                <p>
                                    {t('No calculable', 'Cannot calculate')}:{' '}
                                    {simulation.missing
                                        .map((item) =>
                                            item === 'battery'
                                                ? t(
                                                      'número de baterías verificado',
                                                      'verified battery count',
                                                  )
                                                : item === 'charger'
                                                  ? t(
                                                        'número de cargadores verificado',
                                                        'verified charger count',
                                                    )
                                                  : item === 'base'
                                                    ? t(
                                                          'base económica verificada',
                                                          'verified economic base',
                                                      )
                                                    : item,
                                        )
                                        .join(', ')}
                                </p>
                            ) : (
                                <p>
                                    {t(
                                        'Resultado orientativo',
                                        'Indicative result',
                                    )}
                                    : <strong>{simulation.amount} €</strong>
                                </p>
                            )}
                        </div>
                    )}
                </section>
            )}
        </main>
    );
}
Agreements.layout = {
    breadcrumbs: [{ title: 'Comerciales', href: '/commercial/people' }],
};
