import { useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { SkillChecklist } from '@/components/operations/skill-checklist';
import type { SkillOption } from '@/components/operations/skill-checklist';
import { kinds } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useLocale } from '@/hooks/use-locale';
import { useOperationsFormProtection } from '@/hooks/use-operations-form-protection';
import { translate } from '@/i18n';
import { serviceLabels } from '@/lib/business-lines';
import { duration, keyFor } from '@/lib/operations/team';

export type Template = {
    id: number;
    name: string;
    kind: string;
    service_type: string | null;
    title: string;
    estimated_duration_minutes: number;
    required_skills: string[] | null;
    checklist: { label: string; is_required: boolean }[] | null;
    required_evidence:
        | { key: string; label: string; kind: string; min_count: number }[]
        | null;
    handover_documents: { key: string; label: string }[] | null;
    is_active: boolean;
    active_plans_count: number;
};

/** The supplied templates are written in English: they are edited as read, and only what changes is saved. */
function useOriginalTexts(template: Template | null) {
    const { locale } = useLocale();
    const texts = template
        ? [
              template.name,
              template.title,
              ...(template.checklist ?? []).map((item) => item.label),
              ...(template.required_evidence ?? []).map((item) => item.label),
              ...(template.handover_documents ?? []).map((item) => item.label),
          ]
        : [];
    const originals = new Map(
        texts.map((text) => [translate(text, locale), text]),
    );

    return {
        shown: (text: string) => translate(text, locale),
        saved: (text: string) => originals.get(text.trim()) ?? text.trim(),
    };
}

function withKeys<T extends { key: string; label: string }>(items: T[]): T[] {
    const taken = items.map((item) => item.key).filter(Boolean);

    return items.map((item) => {
        if (item.key) {
            return item;
        }

        const key = keyFor(item.label, taken);
        taken.push(key);

        return { ...item, key };
    });
}

export function TemplateDialog({
    template,
    skillOptions,
    onClose,
}: {
    template: Template | null;
    skillOptions: SkillOption[];
    onClose: () => void;
}) {
    const { locale } = useLocale();
    const { shown, saved } = useOriginalTexts(template);
    const inUse = (template?.active_plans_count ?? 0) > 0;
    const form = useForm({
        name: shown(template?.name ?? ''),
        service_type: template ? (template.service_type ?? '') : 'solar',
        kind: template?.kind ?? 'installation',
        title: shown(template?.title ?? ''),
        estimated_duration_minutes: String(
            template?.estimated_duration_minutes ?? 120,
        ),
        required_skills: template?.required_skills ?? [],
        checklist: (
            template?.checklist ?? [{ label: '', is_required: true }]
        ).map((item) => ({ ...item, label: shown(item.label) })),
        required_evidence: (template?.required_evidence ?? []).map((item) => ({
            ...item,
            label: shown(item.label),
        })),
        handover_documents: (template?.handover_documents ?? []).map(
            (item) => ({ ...item, label: shown(item.label) }),
        ),
    });
    const protection = useOperationsFormProtection(() => form);
    const close = () => protection.requestClose(onClose);
    const data = form.data;
    const errors = [...new Set(Object.values(form.errors))];
    const replace = <T,>(items: T[], index: number, values: Partial<T>) =>
        items.map((item, position) =>
            position === index ? { ...item, ...values } : item,
        );
    const without = <T,>(items: T[], index: number) =>
        items.filter((_, position) => position !== index);
    const line = (section: string, index: number) =>
        `${translate(section, locale)} ${index + 1}`;
    const remove = (section: string, index: number, onClick: () => void) => (
        <Button
            type="button"
            size="icon"
            variant="ghost"
            aria-label={`${translate('Quitar', locale)} · ${line(section, index)}`}
            onClick={onClick}
        >
            <X />
        </Button>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="ops-workspace ops-dialog max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {template ? shown(template.name) : 'Nueva plantilla'}
                    </DialogTitle>
                    <DialogDescription>
                        Los cambios se aplican a las órdenes nuevas. Las ya
                        creadas no cambian.
                    </DialogDescription>
                </DialogHeader>
                {protection.confirmation}
                <form
                    className="ops-dialog-form"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (!protection.beginSubmit()) {
                            return;
                        }

                        form.transform((values) => {
                            const text = <T extends { label: string }>(
                                items: T[],
                            ) =>
                                items
                                    .filter((item) => item.label.trim())
                                    .map((item) => ({
                                        ...item,
                                        label: saved(item.label),
                                    }));

                            return {
                                ...values,
                                name: saved(values.name),
                                title: saved(values.title),
                                service_type: values.service_type || null,
                                checklist: text(values.checklist),
                                required_evidence: withKeys(
                                    text(values.required_evidence),
                                ),
                                handover_documents: withKeys(
                                    text(values.handover_documents),
                                ),
                            } as unknown as typeof values;
                        });
                        const options = {
                            preserveScroll: true,
                            onSuccess: () => protection.saved(onClose),
                            onFinish: protection.finishSubmit,
                        };

                        if (template) {
                            form.patch(
                                `/operations/work-order-templates/${template.id}`,
                                options,
                            );
                        } else {
                            form.post(
                                '/operations/work-order-templates',
                                options,
                            );
                        }
                    }}
                >
                    <label className="ops-wide">
                        <span>Nombre de la plantilla</span>
                        <input
                            required
                            maxLength={255}
                            value={data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                    </label>
                    <label>
                        <span>Línea de negocio</span>
                        <select
                            disabled={inUse}
                            value={data.service_type}
                            onChange={(event) =>
                                form.setData('service_type', event.target.value)
                            }
                        >
                            <option value="">Todas las líneas</option>
                            {Object.entries(serviceLabels).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                    <label>
                        <span>Tipo de trabajo</span>
                        <select
                            disabled={inUse}
                            value={data.kind}
                            onChange={(event) =>
                                form.setData('kind', event.target.value)
                            }
                        >
                            {Object.entries(kinds).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                    {inUse && (
                        <p className="ops-wide ops-hint">
                            Hay contratos de mantenimiento activos que la usan:
                            no se puede cambiar su línea ni su tipo.
                        </p>
                    )}
                    <label>
                        <span>Título de la orden</span>
                        <input
                            required
                            maxLength={255}
                            value={data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                        />
                    </label>
                    <label>
                        <span>Duración prevista (minutos)</span>
                        <input
                            required
                            type="number"
                            min={1}
                            max={1440}
                            value={data.estimated_duration_minutes}
                            onChange={(event) =>
                                form.setData(
                                    'estimated_duration_minutes',
                                    event.target.value,
                                )
                            }
                        />
                        <span>
                            {duration(Number(data.estimated_duration_minutes))}
                        </span>
                    </label>
                    <fieldset className="ops-wide ops-lines">
                        <legend>Tareas</legend>
                        {data.checklist.map((item, index) => (
                            <div key={index}>
                                <input
                                    required
                                    maxLength={255}
                                    aria-label={line('Tarea', index)}
                                    value={item.label}
                                    onChange={(event) =>
                                        form.setData(
                                            'checklist',
                                            replace(data.checklist, index, {
                                                label: event.target.value,
                                            }),
                                        )
                                    }
                                />
                                <label className="ops-check">
                                    <input
                                        type="checkbox"
                                        checked={item.is_required}
                                        onChange={(event) =>
                                            form.setData(
                                                'checklist',
                                                replace(data.checklist, index, {
                                                    is_required:
                                                        event.target.checked,
                                                }),
                                            )
                                        }
                                    />{' '}
                                    <span>Obligatoria</span>
                                </label>
                                {data.checklist.length > 1 &&
                                    remove('Tarea', index, () =>
                                        form.setData(
                                            'checklist',
                                            without(data.checklist, index),
                                        ),
                                    )}
                            </div>
                        ))}
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                form.setData('checklist', [
                                    ...data.checklist,
                                    { label: '', is_required: true },
                                ])
                            }
                        >
                            <Plus /> <span>Añadir tarea</span>
                        </Button>
                    </fieldset>
                    <fieldset className="ops-wide ops-lines">
                        <legend>Pruebas para cerrar el trabajo</legend>
                        {data.required_evidence.map((item, index) => (
                            <div key={index}>
                                <input
                                    required
                                    maxLength={255}
                                    aria-label={line('Prueba', index)}
                                    value={item.label}
                                    onChange={(event) =>
                                        form.setData(
                                            'required_evidence',
                                            replace(
                                                data.required_evidence,
                                                index,
                                                { label: event.target.value },
                                            ),
                                        )
                                    }
                                />
                                <select
                                    aria-label={`${line('Prueba', index)} · ${translate('Formato', locale)}`}
                                    value={item.kind}
                                    onChange={(event) =>
                                        form.setData(
                                            'required_evidence',
                                            replace(
                                                data.required_evidence,
                                                index,
                                                { kind: event.target.value },
                                            ),
                                        )
                                    }
                                >
                                    <option value="photo">Foto</option>
                                    <option value="document">Documento</option>
                                </select>
                                <input
                                    required
                                    type="number"
                                    min={1}
                                    max={20}
                                    aria-label={`${line('Prueba', index)} · ${translate('Cantidad mínima', locale)}`}
                                    value={item.min_count}
                                    onChange={(event) =>
                                        form.setData(
                                            'required_evidence',
                                            replace(
                                                data.required_evidence,
                                                index,
                                                {
                                                    min_count: Number(
                                                        event.target.value,
                                                    ),
                                                },
                                            ),
                                        )
                                    }
                                />
                                {remove('Prueba', index, () =>
                                    form.setData(
                                        'required_evidence',
                                        without(data.required_evidence, index),
                                    ),
                                )}
                            </div>
                        ))}
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                form.setData('required_evidence', [
                                    ...data.required_evidence,
                                    {
                                        key: '',
                                        label: '',
                                        kind: 'photo',
                                        min_count: 1,
                                    },
                                ])
                            }
                        >
                            <Plus /> <span>Añadir prueba</span>
                        </Button>
                    </fieldset>
                    <fieldset className="ops-wide ops-lines">
                        <legend>Documentos de entrega</legend>
                        {data.handover_documents.map((item, index) => (
                            <div key={index}>
                                <input
                                    required
                                    maxLength={255}
                                    aria-label={line('Documento', index)}
                                    value={item.label}
                                    onChange={(event) =>
                                        form.setData(
                                            'handover_documents',
                                            replace(
                                                data.handover_documents,
                                                index,
                                                { label: event.target.value },
                                            ),
                                        )
                                    }
                                />
                                {remove('Documento', index, () =>
                                    form.setData(
                                        'handover_documents',
                                        without(data.handover_documents, index),
                                    ),
                                )}
                            </div>
                        ))}
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                form.setData('handover_documents', [
                                    ...data.handover_documents,
                                    { key: '', label: '' },
                                ])
                            }
                        >
                            <Plus /> <span>Añadir documento</span>
                        </Button>
                    </fieldset>
                    <div className="ops-wide">
                        <SkillChecklist
                            label="Habilidades necesarias"
                            value={data.required_skills}
                            onChange={(skills) =>
                                form.setData('required_skills', skills)
                            }
                            options={skillOptions}
                        />
                    </div>
                    {errors.map((error) => (
                        <p key={error} role="alert" className="ops-wide">
                            {error}
                        </p>
                    ))}
                    <div className="ops-wide ops-dialog-actions">
                        <Button disabled={form.processing}>
                            Guardar plantilla
                        </Button>
                        <Button type="button" variant="outline" onClick={close}>
                            Cancelar
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
