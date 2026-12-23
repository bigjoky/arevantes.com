import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { SkillOption } from '@/components/operations/skill-checklist';
import { TemplateDialog } from '@/components/operations/template-dialog';
import type { Template } from '@/components/operations/template-dialog';
import { Card, Frame, kinds } from '@/components/operations/workspace';
import { Button } from '@/components/ui/button';
import { serviceLabels } from '@/lib/business-lines';
import { duration } from '@/lib/operations/team';

/** What each kind of work includes; new orders start from here. */
export default function Templates({
    templates,
    skillOptions,
}: {
    templates: Template[];
    skillOptions: SkillOption[];
}) {
    const [editing, setEditing] = useState<Template | 'new' | null>(null);
    const [problem, setProblem] = useState<{
        id: number;
        message: string;
    } | null>(null);
    const [saving, setSaving] = useState<number | null>(null);
    const order = Object.keys(kinds);
    const lines = [
        ...Object.entries(serviceLabels),
        ['', 'Todas las líneas'],
    ].map(([value, label]) => ({
        value,
        label,
        items: templates
            .filter((item) => (item.service_type ?? '') === value)
            .sort((a, b) => order.indexOf(a.kind) - order.indexOf(b.kind)),
    }));
    const toggle = (template: Template) =>
        router.patch(
            `/operations/work-order-templates/${template.id}`,
            { is_active: !template.is_active },
            {
                preserveScroll: true,
                onStart: () => {
                    setSaving(template.id);
                    setProblem(null);
                },
                onError: (errors) =>
                    setProblem({
                        id: template.id,
                        message: Object.values(errors).join(' '),
                    }),
                onFinish: () => setSaving(null),
            },
        );

    return (
        <Frame
            title="Plantillas de trabajo"
            description="Tareas, pruebas, documentos y duración de cada tipo de trabajo. Una orden nueva parte de su plantilla."
            actions={
                <Button onClick={() => setEditing('new')}>
                    <Plus /> <span>Nueva plantilla</span>
                </Button>
            }
        >
            {lines
                .filter((line) => line.items.length > 0)
                .map((line) => (
                    <Card key={line.value} title={line.label}>
                        {line.items.map((template) => (
                            <div key={template.id} className="ops-template">
                                <div>
                                    <strong>{template.name}</strong>
                                    {!template.is_active && (
                                        <span className="ops-off">
                                            Desactivada
                                        </span>
                                    )}
                                    <p>
                                        <span>{kinds[template.kind]}</span>
                                        <span>
                                            {duration(
                                                template.estimated_duration_minutes,
                                            )}
                                        </span>
                                        <Count
                                            label="Tareas"
                                            total={template.checklist?.length}
                                        />
                                        <Count
                                            label="Pruebas"
                                            total={
                                                template.required_evidence
                                                    ?.length
                                            }
                                        />
                                        <Count
                                            label="Documentos"
                                            total={
                                                template.handover_documents
                                                    ?.length
                                            }
                                        />
                                    </p>
                                    {problem?.id === template.id && (
                                        <p role="alert">{problem.message}</p>
                                    )}
                                </div>
                                <div className="ops-dialog-actions">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setEditing(template)}
                                    >
                                        Editar
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        disabled={saving === template.id}
                                        onClick={() => toggle(template)}
                                    >
                                        {template.is_active
                                            ? 'Desactivar'
                                            : 'Activar'}
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </Card>
                ))}
            {templates.length === 0 && (
                <p>Todavía no hay plantillas de trabajo.</p>
            )}
            {editing && (
                <TemplateDialog
                    key={editing === 'new' ? 'new' : editing.id}
                    template={editing === 'new' ? null : editing}
                    skillOptions={skillOptions}
                    onClose={() => setEditing(null)}
                />
            )}
        </Frame>
    );
}

function Count({ label, total = 0 }: { label: string; total?: number }) {
    return total > 0 ? (
        <span>
            <span>{label}</span>
            {`: ${total}`}
        </span>
    ) : null;
}
