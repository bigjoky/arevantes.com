import { ExternalWorkerForm } from '@/components/operations/external-workers';
import type { ExternalWorker } from '@/components/operations/external-workers';
import { ProfileForm } from '@/components/operations/profile-form';
import type { Profile } from '@/components/operations/profile-form';
import type { SkillOption } from '@/components/operations/skill-checklist';
import { Card, Frame } from '@/components/operations/workspace';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';
import { weekdays, weekSummary } from '@/lib/operations/team';

type User = {
    id: number;
    name: string;
    role: string;
    field_service_profile: Profile | null;
};

/** Technicians and hours: a line per person, and everything about them inside. */
export default function FieldService({
    users,
    skillOptions,
    externalWorkers,
}: {
    users: User[];
    skillOptions: SkillOption[];
    externalWorkers: ExternalWorker[] | null;
}) {
    const { locale } = useLocale();
    const schedule = (profile: Profile | null) =>
        weekSummary(profile?.weekly_schedule)
            .map(({ from, to, shifts }) => {
                const days = [from, to].map((day) =>
                    translate(weekdays[day], locale),
                );

                return `${from === to ? days[0] : days.join('–')} ${shifts}`;
            })
            .join(' · ');

    return (
        <Frame
            title="Técnicos y horarios"
            description="Horario, habilidades y zona de cada persona. El calendario los usa para saber quién puede hacer cada trabajo."
        >
            <Card title="Técnicos">
                {users.map((user) => {
                    const profile = user.field_service_profile;
                    const hours = schedule(profile);

                    return (
                        <details key={user.id} className="ops-team">
                            <summary>
                                <strong translate="no">{user.name}</strong>
                                <span>{hours || 'Sin horario'}</span>
                                {profile && !profile.is_available && (
                                    <span>No se le asignan trabajos</span>
                                )}
                                {!profile?.skills?.length && (
                                    <span>Sin habilidades indicadas</span>
                                )}
                            </summary>
                            <ProfileForm
                                user={user}
                                skillOptions={skillOptions}
                            />
                        </details>
                    );
                })}
                {users.length === 0 && (
                    <p>Todavía no hay técnicos con acceso a la plataforma.</p>
                )}
            </Card>
            {externalWorkers && (
                <Card title="Personal externo">
                    <p className="ops-hint">
                        Gente de fuera, como ayudantes o subcontratas, que puede
                        ir en el equipo de una orden. No tiene acceso al
                        programa.
                    </p>
                    <ExternalWorkerForm />
                    {externalWorkers.map((worker) => (
                        <ExternalWorkerForm key={worker.id} worker={worker} />
                    ))}
                </Card>
            )}
        </Frame>
    );
}
