import { Form, router } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

export default function ProjectDelete({
    projectId,
    name,
    blockers,
}: {
    projectId: number;
    name: string;
    blockers?: string[] | null;
}) {
    return (
        <Dialog
            onOpenChange={(open) => {
                if (open) {
                    router.reload({ only: ['deletionBlockers'] });
                }
            }}
        >
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant="ghost"
                    className="justify-self-start text-muted-foreground"
                >
                    Eliminar proyecto
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar {name}</DialogTitle>
                    <DialogDescription>
                        {!blockers
                            ? 'Comprobando si tiene datos vinculados…'
                            : blockers.length
                              ? `No se puede eliminar porque tiene ${blockers.join(', ')}. Si no sigue adelante, edítalo y cambia su estado a Cancelado.`
                              : 'El proyecto está vacío y se eliminará definitivamente. No se puede deshacer.'}
                    </DialogDescription>
                </DialogHeader>
                {blockers?.length === 0 && (
                    <Form
                        action={`/installations/${projectId}`}
                        method="delete"
                    >
                        {({ processing, errors }) => (
                            <div className="grid gap-3">
                                <InputError message={errors.project} />
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Eliminar definitivamente
                                </Button>
                            </div>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}
