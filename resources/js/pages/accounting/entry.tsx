import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, PencilLine, Plus, Save, Scale, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { roleNames } from '@/components/accounting/account-input';
import {
    JournalCorrectionHistory,
    JournalCorrectionPanel,
} from '@/components/accounting/journal-correction';
import { Panel, date, money } from '@/components/billing/workspace';
import { PageHeader, PageShell } from '@/components/page-shell';
import Form from '@/components/projects/protected-form';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import { entryNumber } from '@/lib/accounting/entry-number';
import { accountingReturn } from '@/lib/accounting/mobile-navigation';
import ConfirmSubmit from '@/pages/human-resources/confirm-submit';
import { State } from './workspace';
import type { Entry, Line } from './workspace';
import '@/../css/accounting.css';
type Detail = Entry & {
    draft_metadata?: {
        notes?: string | null;
        reference?: string | null;
    } | null;
    resolution?: {
        configuration_revision: number;
        decisions: {
            role: string;
            code: string;
            origin: string;
            rule_position?: number | null;
        }[];
    } | null;
    correction_revision: string;
    can_correct: boolean;
    corrections: React.ComponentProps<
        typeof JournalCorrectionPanel
    >['entry']['corrections'];
    period: null | { year: number; month: number; status: string };
    created_at: string;
    posted_at: string | null;
    creator: string | null;
    source: null | {
        type: string;
        id: number;
        number: string | null;
        href: string | null;
    };
    original: null | { id: number; number: string };
    reversal: null | { id: number };
    fiscalYear: null | { year: number; status: string };
    history: {
        id: number;
        event: string;
        user_id: number | null;
        created_at: string;
    }[];
};
export default function JournalEntry({
    entry,
    canManage,
    postingAccounts,
    initialAccount = '',
}: {
    entry: Detail | null;
    canManage: boolean;
    initialAccount?: string;
    postingAccounts: { code: string; name: string }[];
}) {
    const { url } = usePage();
    const returnTo =
        accountingReturn(
            new URL(url, 'https://arevantes.invalid').searchParams.get(
                'return_to',
            ),
        ) ?? '/accounting?area=entries';
    const [editing, setEditing] = useState(!entry);
    const [correcting, setCorrecting] = useState<
        null | 'choose' | 'accounts' | 'reverse'
    >(null);
    const posted = entry?.status === 'posted';
    const canChange = posted && !!entry?.can_correct;
    const reverseBlocked = !entry
        ? ''
        : entry.source || entry.entry_kind !== 'manual'
          ? 'Los asientos generados por un documento se anulan desde ese documento.'
          : entry.reversal
            ? 'Este asiento ya tiene una reversión registrada.'
            : !canManage
              ? 'Tu perfil no puede registrar reversiones.'
              : '';
    const canReverse = posted && !reverseBlocked;
    const form = useForm({
        entry_date: entry?.entry_date ?? new Date().toLocaleDateString('en-CA'),
        description: entry?.description ?? '',
        notes: entry?.draft_metadata?.notes ?? '',
        reference: entry?.draft_metadata?.reference ?? '',
        lines: entry?.lines.map((l) => ({
            account_code: l.code,
            description: l.description ?? '',
            debit: l.debit,
            credit: l.credit,
        })) ?? [
            {
                account_code: initialAccount,
                description: '',
                debit: '0.00',
                credit: '0.00',
            },
            {
                account_code: '',
                description: '',
                debit: '0.00',
                credit: '0.00',
            },
        ],
    });
    const update = (i: number, key: string, value: string) =>
        form.setData(
            'lines',
            form.data.lines.map((l, n) =>
                i === n ? { ...l, [key]: value } : l,
            ),
        );
    const accountNames = new Map(postingAccounts.map((a) => [a.code, a.name]));
    const totalDebit = form.data.lines.reduce((t, l) => t + cents(l.debit), 0);
    const totalCredit = form.data.lines.reduce(
        (t, l) => t + cents(l.credit),
        0,
    );
    const difference = totalDebit - totalCredit;
    const balanceLast = () => {
        const last = form.data.lines.length - 1;
        const others = form.data.lines
            .slice(0, last)
            .reduce((t, l) => t + cents(l.debit) - cents(l.credit), 0);
        form.setData(
            'lines',
            form.data.lines.map((l, n) =>
                n === last
                    ? {
                          ...l,
                          debit:
                              others < 0 ? (-others / 100).toFixed(2) : '0.00',
                          credit:
                              others > 0 ? (others / 100).toFixed(2) : '0.00',
                      }
                    : l,
            ),
        );
    };
    const protection = useOperationsFormProtection(() => form);
    const save = () => {
        if (!protection.beginSubmit()) {
            return;
        }

        const options = {
            onSuccess: () => protection.saved(() => setEditing(false)),
            onFinish: protection.finishSubmit,
        };

        if (entry) {
            form.patch(`/accounting/drafts/${entry.id}`, options);
        } else {
            form.post('/accounting/drafts', options);
        }
    };

    return (
        <>
            <Head
                title={
                    entry
                        ? `Asiento ${entryNumber(entry.number)}`
                        : 'Nuevo asiento'
                }
            />
            {protection.confirmation}
            <PageShell mode="full" className="accounting-workspace">
                <PageHeader
                    title={
                        entry
                            ? `Asiento ${entryNumber(entry.number)}`
                            : 'Nuevo asiento'
                    }
                    description={
                        entry?.description ??
                        'Prepara los apuntes y guarda el borrador antes de contabilizar.'
                    }
                    secondaryNavigation={null}
                    actions={
                        <>
                            <Button asChild variant="outline">
                                <Link href={returnTo}>
                                    <ArrowLeft />
                                    Volver a asientos
                                </Link>
                            </Button>
                            {entry?.status === 'draft' && canManage && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        editing
                                            ? protection.requestClose(() =>
                                                  setEditing(false),
                                              )
                                            : setEditing(true)
                                    }
                                >
                                    Editar borrador
                                </Button>
                            )}
                            {(canChange || (posted && canManage)) && (
                                <Button
                                    variant={
                                        correcting ? 'secondary' : 'default'
                                    }
                                    onClick={() =>
                                        setCorrecting(
                                            correcting ? null : 'choose',
                                        )
                                    }
                                >
                                    <PencilLine />
                                    {correcting
                                        ? 'Cerrar corrección'
                                        : 'Corregir'}
                                </Button>
                            )}
                        </>
                    }
                />
                {entry?.draft_metadata &&
                    (entry.draft_metadata.notes ||
                        entry.draft_metadata.reference) && (
                        <Panel title="Observaciones y referencia registradas">
                            <p>{entry.draft_metadata.notes}</p>
                            <p>{entry.draft_metadata.reference}</p>
                        </Panel>
                    )}
                {entry && (
                    <>
                        <div>
                            <State status={entry.status} />
                        </div>
                        <Panel title="Información del asiento">
                            <dl className="accounting-details">
                                <div>
                                    <dt>Fecha contable</dt>
                                    <dd>{date(entry.entry_date)}</dd>
                                </div>
                                <div>
                                    <dt>Ejercicio</dt>
                                    <dd>
                                        {entry.fiscalYear?.year ??
                                            'Sin ejercicio'}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Periodo contable</dt>
                                    <dd>
                                        {entry.period
                                            ? `${entry.period.month}/${entry.period.year} · ${entry.period.status === 'closed' ? 'Cerrado' : 'Abierto'}`
                                            : 'Sin periodo registrado'}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Creado por</dt>
                                    <dd>
                                        {entry.creator ??
                                            'Usuario no disponible'}
                                    </dd>
                                </div>
                                <div>
                                    <dt>Fecha de creación</dt>
                                    <dd>{date(entry.created_at)}</dd>
                                </div>
                                <div>
                                    <dt>Contabilizado</dt>
                                    <dd>{date(entry.posted_at)}</dd>
                                </div>
                                <div>
                                    <dt>Documento origen</dt>
                                    <dd>
                                        {entry.source?.href ? (
                                            <Link href={entry.source.href}>
                                                {entry.source.number}
                                            </Link>
                                        ) : (
                                            (entry.source?.number ??
                                            'Asiento manual')
                                        )}
                                    </dd>
                                </div>
                            </dl>
                        </Panel>
                    </>
                )}
                {editing && canManage ? (
                    <Panel title="Borrador de asiento">
                        <form
                            className="accounting-entry-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                save();
                            }}
                        >
                            <label>
                                Fecha
                                <Input
                                    type="date"
                                    value={form.data.entry_date}
                                    onChange={(e) =>
                                        form.setData(
                                            'entry_date',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label>
                                Concepto
                                <Input
                                    maxLength={255}
                                    value={form.data.description}
                                    onChange={(e) =>
                                        form.setData(
                                            'description',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <div
                                className="accounting-draft-lines"
                                role="table"
                                aria-label="Apuntes"
                            >
                                <div
                                    className="accounting-draft-line accounting-draft-head"
                                    role="row"
                                >
                                    <span role="columnheader">Cuenta</span>
                                    <span role="columnheader">Descripción</span>
                                    <span role="columnheader">Debe</span>
                                    <span role="columnheader">Haber</span>
                                    <span />
                                </div>
                                {form.data.lines.map((l, i) => (
                                    <div
                                        className="accounting-draft-line"
                                        role="row"
                                        key={i}
                                    >
                                        <span>
                                            <Input
                                                aria-label={`Cuenta del apunte ${i + 1}`}
                                                list="posting-accounts"
                                                required
                                                value={l.account_code}
                                                onChange={(e) =>
                                                    update(
                                                        i,
                                                        'account_code',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <small className="accounting-muted">
                                                {l.account_code
                                                    ? (accountNames.get(
                                                          l.account_code,
                                                      ) ??
                                                      'Cuenta no encontrada')
                                                    : ' '}
                                            </small>
                                        </span>
                                        <Input
                                            aria-label={`Descripción del apunte ${i + 1}`}
                                            maxLength={255}
                                            value={l.description}
                                            onChange={(e) =>
                                                update(
                                                    i,
                                                    'description',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <Input
                                            aria-label={`Debe del apunte ${i + 1}`}
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            value={l.debit}
                                            onChange={(e) =>
                                                update(
                                                    i,
                                                    'debit',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <Input
                                            aria-label={`Haber del apunte ${i + 1}`}
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            value={l.credit}
                                            onChange={(e) =>
                                                update(
                                                    i,
                                                    'credit',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        {form.data.lines.length > 2 ? (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                aria-label="Quitar apunte"
                                                onClick={() =>
                                                    form.setData(
                                                        'lines',
                                                        form.data.lines.filter(
                                                            (_, n) => n !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        ) : (
                                            <span />
                                        )}
                                    </div>
                                ))}
                                <div
                                    className="accounting-draft-line accounting-draft-totals"
                                    role="row"
                                    data-balanced={
                                        difference === 0 && totalDebit > 0
                                            ? 'yes'
                                            : 'no'
                                    }
                                    aria-live="polite"
                                >
                                    <strong>
                                        {difference !== 0 ? (
                                            <>
                                                Descuadre:{' '}
                                                {money(
                                                    Math.abs(difference) / 100,
                                                )}
                                            </>
                                        ) : totalDebit > 0 ? (
                                            'Cuadrado'
                                        ) : (
                                            'Sin importes'
                                        )}
                                    </strong>
                                    <span>
                                        {difference !== 0 && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={balanceLast}
                                            >
                                                <Scale />
                                                Cuadrar con el último apunte
                                            </Button>
                                        )}
                                    </span>
                                    <strong>{money(totalDebit / 100)}</strong>
                                    <strong>{money(totalCredit / 100)}</strong>
                                    <span />
                                </div>
                            </div>
                            <datalist id="posting-accounts">
                                {postingAccounts.map((a) => (
                                    <option key={a.code} value={a.code}>
                                        {a.name}
                                    </option>
                                ))}
                            </datalist>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.data.lines.length >= 50}
                                onClick={() =>
                                    form.setData('lines', [
                                        ...form.data.lines,
                                        {
                                            account_code: '',
                                            description: '',
                                            debit: '0.00',
                                            credit: '0.00',
                                        },
                                    ])
                                }
                            >
                                <Plus />
                                Añadir apunte
                            </Button>
                            {Object.entries(form.errors).map(([k, error]) => (
                                <p
                                    key={k}
                                    role="alert"
                                    className="text-destructive"
                                >
                                    {error}
                                </p>
                            ))}
                            <details
                                open={
                                    !!(form.data.notes || form.data.reference)
                                }
                            >
                                <summary>
                                    Observaciones y referencia (opcional)
                                </summary>
                                <label>
                                    Observaciones
                                    <Input
                                        value={form.data.notes}
                                        onChange={(e) =>
                                            form.setData(
                                                'notes',
                                                e.target.value,
                                            )
                                        }
                                        maxLength={2000}
                                    />
                                </label>
                                <label>
                                    Referencia justificativa
                                    <Input
                                        value={form.data.reference}
                                        onChange={(e) =>
                                            form.setData(
                                                'reference',
                                                e.target.value,
                                            )
                                        }
                                        maxLength={255}
                                    />
                                </label>
                            </details>
                            <p className="accounting-muted">
                                El borrador no afecta a saldos. Para
                                contabilizar, Debe y Haber deben coincidir y
                                cada apunte debe tener un único lado positivo.
                            </p>
                            <Button disabled={form.processing}>
                                <Save />
                                Guardar borrador
                            </Button>
                        </form>
                    </Panel>
                ) : (
                    entry && (
                        <Panel title="Apuntes del asiento">
                            <LinesTable lines={entry.lines} />
                            <p className="accounting-muted">
                                Debe: {money(entry.debit)} · Haber:{' '}
                                {money(entry.credit)}
                            </p>
                            {entry.status === 'draft' && canManage && (
                                <Form
                                    action={`/accounting/drafts/${entry.id}/post`}
                                    method="post"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <input
                                                type="hidden"
                                                name="entry_date"
                                                value={entry.entry_date}
                                            />
                                            <ConfirmSubmit
                                                disabled={processing}
                                                description="El asiento se contabilizará y afectará a los saldos."
                                            >
                                                Validar y contabilizar
                                            </ConfirmSubmit>
                                            {Object.values(errors).map(
                                                (e, i) => (
                                                    <p key={i} role="alert">
                                                        {e}
                                                    </p>
                                                ),
                                            )}
                                        </>
                                    )}
                                </Form>
                            )}
                        </Panel>
                    )
                )}
                {entry && posted && correcting && (
                    <CorrectionChooser
                        choice={correcting}
                        onChoose={setCorrecting}
                        canChange={canChange}
                        canReverse={canReverse}
                        reverseBlocked={reverseBlocked}
                    />
                )}
                {entry && posted && correcting === 'accounts' && canChange && (
                    <JournalCorrectionPanel
                        key={entry.correction_revision}
                        entry={entry}
                        accounts={postingAccounts}
                    />
                )}
                {entry && posted && correcting === 'reverse' && canReverse && (
                    <Panel title="Anular con una reversión">
                        <p className="accounting-muted">
                            Se registra el asiento inverso en un periodo
                            abierto. El asiento original se conserva y la
                            reversión no puede repetirse.
                        </p>
                        <Form
                            action={`/accounting/entries/${entry.id}/reverse`}
                            method="post"
                            className="accounting-entry-form"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <label>
                                        Fecha de reversión
                                        <Input
                                            name="entry_date"
                                            type="date"
                                            required
                                        />
                                    </label>
                                    <label>
                                        Motivo
                                        <Input
                                            name="description"
                                            required
                                            maxLength={255}
                                        />
                                    </label>
                                    <ConfirmSubmit
                                        variant="outline"
                                        disabled={processing}
                                        description="Se registrará una reversión del asiento original."
                                    >
                                        Registrar reversión
                                    </ConfirmSubmit>
                                    {Object.values(errors).map((e, i) => (
                                        <p role="alert" key={i}>
                                            {e}
                                        </p>
                                    ))}
                                </>
                            )}
                        </Form>
                    </Panel>
                )}
                {entry && posted && <JournalCorrectionHistory entry={entry} />}
                {entry?.resolution && (
                    <Panel title="Origen de las cuentas contabilizadas">
                        <p>
                            Revisión de configuración:{' '}
                            {entry.resolution.configuration_revision}
                        </p>
                        {entry.resolution.decisions.map((d, i) => (
                            <p key={i}>
                                {roleNames[d.role] ?? d.role} · {d.code} ·{' '}
                                {(
                                    {
                                        operation: 'Selección de la operación',
                                        specific: 'Asignación específica',
                                        rule: 'Regla configurable',
                                        category: 'Predeterminado de categoría',
                                        system: 'Cuenta general',
                                        posted_document:
                                            'Cuenta del documento contabilizado',
                                    } as Record<string, string>
                                )[d.origin] ?? 'Origen no disponible'}
                                {d.rule_position ? ` · ${d.rule_position}` : ''}
                            </p>
                        ))}
                    </Panel>
                )}
                {entry && (
                    <>
                        <Panel title="Historial">
                            <div className="accounting-history">
                                {entry.history.map((h) => (
                                    <p key={h.id}>
                                        {date(h.created_at)} ·{' '}
                                        {(
                                            {
                                                created: 'Creado',
                                                updated: 'Actualizado',
                                                journal_draft_saved:
                                                    'Borrador guardado',
                                                posted: 'Contabilizado',
                                                deleted: 'Eliminado',
                                            } as Record<string, string>
                                        )[h.event] ?? h.event}{' '}
                                        · Usuario {h.user_id ?? '—'}
                                    </p>
                                ))}
                                {!entry.history.length && (
                                    <p>
                                        No hay eventos registrados para este
                                        asiento.
                                    </p>
                                )}
                            </div>
                        </Panel>
                        {entry.original && (
                            <Link
                                href={`/accounting/entries/${entry.original.id}`}
                            >
                                Asiento original:{' '}
                                {entryNumber(entry.original.number)}
                            </Link>
                        )}
                        {entry.reversal && (
                            <Link
                                href={`/accounting/entries/${entry.reversal.id}`}
                            >
                                Consultar asiento de reversión
                            </Link>
                        )}
                    </>
                )}
            </PageShell>
        </>
    );
}
function LinesTable({ lines }: { lines: Line[] }) {
    return (
        <>
            <div className="accounting-table accounting-convertible">
                <table>
                    <thead>
                        <tr>
                            <th>Cuenta</th>
                            <th>Descripción</th>
                            <th>Debe</th>
                            <th>Haber</th>
                        </tr>
                    </thead>
                    <tbody>
                        {lines.map((l) => (
                            <tr key={l.id}>
                                <td>
                                    {l.code} · {l.name}
                                </td>
                                <td>{l.description ?? '—'}</td>
                                <td>{money(l.debit)}</td>
                                <td>{money(l.credit)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="accounting-mobile-list">
                {lines.map((l) => (
                    <article className="accounting-mobile-row" key={l.id}>
                        <strong>
                            {l.code} · {l.name}
                        </strong>
                        <span>{l.description ?? '—'}</span>
                        <span>
                            Debe: {money(l.debit)} · Haber: {money(l.credit)}
                        </span>
                    </article>
                ))}
            </div>
        </>
    );
}

const cents = (value: string) =>
    Math.round((Number.parseFloat(value) || 0) * 100);

function CorrectionChooser({
    choice,
    onChoose,
    canChange,
    canReverse,
    reverseBlocked,
}: {
    choice: 'choose' | 'accounts' | 'reverse';
    onChoose: (choice: 'choose' | 'accounts' | 'reverse') => void;
    canChange: boolean;
    canReverse: boolean;
    reverseBlocked: string;
}) {
    const option = (
        key: 'accounts' | 'reverse',
        title: string,
        text: string,
        enabled: boolean,
        blocked: string,
    ) => (
        <button
            type="button"
            className={`accounting-choice ${choice === key ? 'active' : ''}`}
            aria-pressed={choice === key}
            disabled={!enabled}
            onClick={() => onChoose(key)}
        >
            <strong>{title}</strong>
            <span>{enabled ? text : blocked}</span>
        </button>
    );

    return (
        <Panel title="¿Qué quieres corregir?">
            <div className="accounting-choices">
                {option(
                    'accounts',
                    'Cambiar cuentas o conceptos',
                    'Los importes no cambian. Si cambias una cuenta se registra un asiento de rectificación enlazado.',
                    canChange,
                    'Tu perfil no puede rectificar asientos.',
                )}
                {option(
                    'reverse',
                    'Anular el asiento',
                    'Registra el asiento inverso y deja este sin efecto. El original se conserva.',
                    canReverse,
                    reverseBlocked,
                )}
                {canChange ? (
                    <Link
                        className="accounting-choice"
                        href="/accounting/reclassification"
                    >
                        <strong>Mover apuntes de varios asientos</strong>
                        <span>
                            Reclasificación supervisada por lotes: eliges
                            apuntes de una cuenta y los pasas a otra.
                        </span>
                    </Link>
                ) : null}
            </div>
        </Panel>
    );
}
