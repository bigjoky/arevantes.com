import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import InputError from '@/components/input-error';
import { SkillChecklist } from '@/components/operations/skill-checklist';
import type { SkillOption } from '@/components/operations/skill-checklist';
import { WeekEditor } from '@/components/operations/week-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    duration,
    fullWeek,
    savedWeek,
    wrongDays,
} from '@/lib/operations/team';
import type { Week } from '@/lib/operations/team';

export type Profile = {
    weekly_schedule: Week | null;
    daily_capacity_minutes: number;
    max_travel_km: number;
    home_postal_code: string | null;
    service_zones: string[] | null;
    skills: string[] | null;
    is_available: boolean;
};

export function ProfileForm({
    user,
    skillOptions,
}: {
    user: { id: number; field_service_profile: Profile | null };
    skillOptions: SkillOption[];
}) {
    const profile = user.field_service_profile;
    const form = useForm({
        weekly_schedule: fullWeek(profile?.weekly_schedule),
        daily_capacity_minutes: String(profile?.daily_capacity_minutes ?? 480),
        max_travel_km: String(profile?.max_travel_km ?? 150),
        home_postal_code: profile?.home_postal_code ?? '',
        service_zones: (profile?.service_zones ?? []).join(', '),
        skills: profile?.skills ?? [],
        is_available: profile?.is_available ?? true,
    });
    const errors = [...new Set(Object.values(form.errors))];

    return (
        <form
            className="grid gap-6"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    weekly_schedule: savedWeek(data.weekly_schedule),
                    service_zones: data.service_zones
                        .split(',')
                        .map((zone) => zone.trim())
                        .filter(Boolean),
                }));
                form.put(`/operations/field-service/users/${user.id}`, {
                    preserveScroll: true,
                });
            }}
        >
            <label className="flex items-center gap-2 text-sm font-medium">
                <input
                    type="checkbox"
                    className="size-4 accent-primary"
                    checked={form.data.is_available}
                    onChange={(event) =>
                        form.setData('is_available', event.target.checked)
                    }
                />
                <span>Se le pueden asignar trabajos</span>
            </label>
            <WeekEditor
                week={form.data.weekly_schedule}
                onChange={(week) => form.setData('weekly_schedule', week)}
            />
            <SkillChecklist
                label="Habilidades del técnico"
                value={form.data.skills}
                onChange={(skills) => form.setData('skills', skills)}
                options={skillOptions}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <label className="grid content-start gap-2 text-sm">
                    <span>Minutos de trabajo al día</span>
                    <Input
                        type="number"
                        required
                        min={60}
                        max={1440}
                        value={form.data.daily_capacity_minutes}
                        onChange={(event) =>
                            form.setData(
                                'daily_capacity_minutes',
                                event.target.value,
                            )
                        }
                    />
                    <span className="text-xs text-muted-foreground">
                        {duration(Number(form.data.daily_capacity_minutes))}
                    </span>
                </label>
                <label className="grid content-start gap-2 text-sm">
                    <span>Desplazamiento máximo (km)</span>
                    <Input
                        type="number"
                        required
                        min={1}
                        max={1000}
                        value={form.data.max_travel_km}
                        onChange={(event) =>
                            form.setData('max_travel_km', event.target.value)
                        }
                    />
                </label>
                <label className="grid content-start gap-2 text-sm">
                    <span>Código postal de salida</span>
                    <Input
                        maxLength={20}
                        value={form.data.home_postal_code}
                        onChange={(event) =>
                            form.setData('home_postal_code', event.target.value)
                        }
                    />
                </label>
                <label className="grid content-start gap-2 text-sm">
                    <span>Códigos postales que atiende</span>
                    <Input
                        value={form.data.service_zones}
                        onChange={(event) =>
                            form.setData('service_zones', event.target.value)
                        }
                    />
                    <span className="text-xs text-muted-foreground">
                        Separados por comas. Vacío: atiende cualquier zona.
                    </span>
                </label>
            </div>
            {errors.map((error) => (
                <InputError key={error} message={error} />
            ))}
            <div className="flex items-center gap-3">
                <Button
                    disabled={
                        form.processing ||
                        wrongDays(form.data.weekly_schedule).length > 0
                    }
                >
                    <Save /> <span>Guardar horario y datos</span>
                </Button>
                {form.recentlySuccessful && (
                    <span role="status" className="text-sm">
                        Guardado
                    </span>
                )}
            </div>
        </form>
    );
}
