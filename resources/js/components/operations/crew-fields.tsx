import { X } from 'lucide-react';
import { useState } from 'react';
import { availabilityLabel } from '@/components/operations/availability';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import {
    memberName,
    newOutsider,
    toggleRole,
    userKey,
} from '@/lib/operations/crew';
import type {
    CrewDecision,
    CrewMember,
    CrewPerson,
    CrewRole,
} from '@/lib/operations/crew';

const groups = [
    ['user', 'Con usuario'],
    ['person', 'Personal sin usuario'],
    ['external', 'Personal externo'],
] as const;

/** Who goes to a job and what each person does there. */
export function CrewFields({
    responsible,
    people,
    roles,
    value,
    onChange,
    decisions,
}: {
    responsible: { id: number; name: string } | null;
    people: CrewPerson[];
    roles: CrewRole[];
    value: CrewMember[];
    onChange: (crew: CrewMember[]) => void;
    decisions?: CrewDecision[] | null;
}) {
    const { locale } = useLocale();
    const [outsider, setOutsider] = useState<{
        name: string;
        company: string;
    } | null>(null);
    const inCharge = userKey(responsible?.id);
    const companions = value.filter((member) => member.key !== inCharge);
    const free = people.filter(
        (person) =>
            person.key !== inCharge &&
            !companions.some((member) => member.key === person.key),
    );
    const add = (member: CrewMember) =>
        onChange([...value.filter((item) => item.key !== member.key), member]);
    const addOutsider = () => {
        const member = outsider && newOutsider(outsider.name, outsider.company);

        if (!member) {
            return;
        }

        // Whoever is already in the list is chosen from it instead of being written twice.
        const known = people.find(
            (person) =>
                person.kind === 'external' &&
                person.name.toLowerCase() ===
                    memberName(member, []).toLowerCase(),
        );

        if (!value.some((item) => item.key === (known?.key ?? member.key))) {
            add(known ? { key: known.key, roles: [] } : member);
        }

        setOutsider(null);
    };
    const row = (key: string, name: string) => {
        const chosen = value.find((member) => member.key === key)?.roles ?? [];
        const decision =
            key === inCharge
                ? undefined
                : decisions?.find((item) => item.key === key);

        return (
            <fieldset className="ops-crew-person" key={key}>
                <legend>
                    <span translate="no">{name}</span>
                    {key === inCharge && <small>Responsable</small>}
                    {key.startsWith('person:') && <small>Sin usuario</small>}
                    {/^(external|new):/.test(key) && <small>Externo</small>}
                </legend>
                {key !== inCharge && (
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        aria-label={`${translate('Quitar del equipo', locale)}: ${name}`}
                        onClick={() =>
                            onChange(
                                value.filter((member) => member.key !== key),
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
                                    onChange(toggleRole(value, key, role.value))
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
                        {decision.status === 'free' && (
                            <span>
                                Confirma con la persona que puede ir: su horario
                                no está en el programa.
                            </span>
                        )}
                    </span>
                )}
            </fieldset>
        );
    };

    return (
        <div className="ops-crew">
            {responsible && row(inCharge!, responsible.name)}
            {companions.map((member) =>
                row(member.key, memberName(member, people)),
            )}
            <div className="ops-crew-add">
                {free.length > 0 && (
                    <label>
                        <span>Añadir persona al equipo</span>
                        <select
                            value=""
                            onChange={(event) =>
                                add({ key: event.target.value, roles: [] })
                            }
                        >
                            <option value="">Seleccionar</option>
                            {groups.map(([kind, label]) => {
                                const own = free.filter(
                                    (person) => person.kind === kind,
                                );

                                return (
                                    own.length > 0 && (
                                        <optgroup
                                            key={kind}
                                            label={translate(label, locale)}
                                        >
                                            {own.map((person) => (
                                                <option
                                                    key={person.key}
                                                    value={person.key}
                                                    translate="no"
                                                >
                                                    {person.name}
                                                </option>
                                            ))}
                                        </optgroup>
                                    )
                                );
                            })}
                        </select>
                    </label>
                )}
                {!outsider && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setOutsider({ name: '', company: '' })}
                    >
                        Añadir a alguien de fuera
                    </Button>
                )}
            </div>
            {outsider && (
                <fieldset
                    className="ops-crew-outsider"
                    onKeyDown={(event) => {
                        // Enter adds the person; it must not save the whole form.
                        if (
                            event.key === 'Enter' &&
                            event.target instanceof HTMLInputElement
                        ) {
                            event.preventDefault();
                            addOutsider();
                        }
                    }}
                >
                    <legend>Alguien de fuera</legend>
                    <label>
                        <span>Nombre</span>
                        <input
                            autoFocus
                            maxLength={255}
                            value={outsider.name}
                            onChange={(event) =>
                                setOutsider({
                                    ...outsider,
                                    name: event.target.value,
                                })
                            }
                        />
                    </label>
                    <label>
                        <span>Empresa (opcional)</span>
                        <input
                            maxLength={255}
                            value={outsider.company}
                            onChange={(event) =>
                                setOutsider({
                                    ...outsider,
                                    company: event.target.value,
                                })
                            }
                        />
                    </label>
                    <Button
                        type="button"
                        disabled={!outsider.name.trim()}
                        onClick={addOutsider}
                    >
                        Añadir
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setOutsider(null)}
                    >
                        Cancelar
                    </Button>
                    <p>
                        Al guardar quedará en la lista de personal externo para
                        otras órdenes.
                    </p>
                </fieldset>
            )}
        </div>
    );
}
