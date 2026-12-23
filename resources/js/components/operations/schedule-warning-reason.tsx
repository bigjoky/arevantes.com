import { useEffect, useRef } from 'react';

/**
 * What the planning rules warn about and the reason to go ahead, inside an Inertia <Form>.
 * Only appears when there is a warning, so no form asks for it in advance.
 */
export function ScheduleWarningReason({
    warnings,
    onPlanChange,
}: {
    warnings?: string;
    /** The warning belongs to the plan that was checked: with another one it has to be asked again. */
    onPlanChange?: () => void;
}) {
    const block = useRef<HTMLDivElement>(null);
    const planChange = useRef(onPlanChange);

    useEffect(() => {
        planChange.current = onPlanChange;
    });

    useEffect(() => {
        const form = block.current?.closest('form');

        if (!form) {
            return;
        }

        // In a long form it would otherwise appear out of sight after sending.
        block.current?.scrollIntoView({ block: 'center' });

        const changed = (event: Event) => {
            const field = event.target as HTMLInputElement;

            if (!['text', 'textarea'].includes(field.type)) {
                planChange.current?.();
            }
        };

        form.addEventListener('change', changed);

        return () => form.removeEventListener('change', changed);
    }, [warnings]);

    if (!warnings) {
        return null;
    }

    return (
        <div ref={block} className="ops-warning ops-warning-reason">
            <span role="alert">{warnings}</span>
            <label>
                <span>Motivo para planificar igualmente</span>
                <input
                    type="text"
                    name="schedule_warning_reason"
                    required
                    maxLength={1000}
                />
            </label>
        </div>
    );
}
