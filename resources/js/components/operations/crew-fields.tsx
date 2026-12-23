import { X } from 'lucide-react';
import { availabilityLabel } from '@/components/operations/availability';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import { toggleRole } from '@/lib/operations/crew';
import type { CrewMember, CrewRole } from '@/lib/operations/crew';

type Person = { id: number; name: string };

/** Who goes to a job and what each person does there. */
export function CrewFields({
    responsible,
    users,
    roles,
    value,
    onChange,
    decisions,
}: {
    responsible: Person | null;
    users: Person[];
    roles: CrewRole[];
    value: CrewMember[];
    onChange: (crew: CrewMember[]) => void;
    decisions?: (Person & { status: string; issues: string[] })[] | null;
}) {
    const { locale } = useLocale();
    const companions = value.filter(
        (member) => member.user_id !== responsible?.id,
    );
    const name = (id: number) =>
        users.find((user) => user.id === id)?.name ?? `#${id}`;
    const free = users.filter(
        (user) =>
            user.id !== responsible?.id &&
            !companions.some((member) => member.user_id === user.id),
    );
    const person = (id: number, inCharge: boolean) => {
        const chosen =
            value.find((member) => member.user_id === id)?.roles ?? [];
        const decision = inCharge
            ? undefined
            : decisions?.find((item) => item.id === id);

        return (
            <fieldset className="ops-crew-person" key={id}>
                <legend>
                    <span translate="no">{name(id)}</span>
                    {inCharge && <small>Responsable</small>}
                </legend>
                {!inCharge && (
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={`${translate('Quitar del equipo', locale)}: ${name(id)}`}
                        onClick={() =>
                            onChange(
                                value.filter((member) => member.user_id !== id),
                            )
                        }
                    >
                        <X />
                    </Button>
                )}
                <div className="ops-crew-roles">
                    {roles.map((role) => (
                        <label key={role.value} className="ops-crew-role">
                            <input
                                type="checkbox"
                                checked={chosen.includes(role.value)}
                                onChange={() =>
                                    onChange(toggleRole(value, id, role.value))
                                }
                            />
                            <span>{role.label}</span>
                        </label>
                    ))}
                </div>
                {decision && (
                    <span
                        className="ops-decision"
                        data-status={decision.status}
                    >
                        <strong>{availabilityLabel(decision.status)}</strong>
                        {decision.issues.map((issue) => (
                            <span key={issue}>{issue}</span>
                        ))}
                    </span>
                )}
            </fieldset>
        );
    };

    return (
        <div className="ops-crew">
            {responsible && person(responsible.id, true)}
            {companions.map((member) => person(member.user_id, false))}
            {free.length > 0 && (
                <label className="ops-crew-add">
                    <span>Añadir persona al equipo</span>
                    <select
                        value=""
                        onChange={(event) =>
                            onChange([
                                ...value.filter(
                                    (member) =>
                                        member.user_id !==
                                        Number(event.target.value),
                                ),
                                {
                                    user_id: Number(event.target.value),
                                    roles: [],
                                },
                            ])
                        }
                    >
                        <option value="">Seleccionar</option>
                        {free.map((user) => (
                            <option key={user.id} value={user.id}>
                                {user.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
        </div>
    );
}
