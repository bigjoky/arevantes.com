export type SkillOption = { value: string; label: string };

export function SkillChecklist({
    label,
    value,
    onChange,
    options,
}: {
    label: string;
    value: string[];
    onChange: (value: string[]) => void;
    options: SkillOption[];
}) {
    return (
        <fieldset className="grid gap-3">
            <legend className="mb-2 text-sm font-semibold">{label}</legend>
            <div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">
                {options.map((option) => (
                    <label
                        key={option.value}
                        className="ops-check flex cursor-pointer items-start gap-2 text-sm"
                    >
                        <input
                            type="checkbox"
                            checked={value.includes(option.value)}
                            onChange={(event) =>
                                onChange(
                                    event.target.checked
                                        ? [...value, option.value]
                                        : value.filter(
                                              (key) => key !== option.value,
                                          ),
                                )
                            }
                            className="mt-0.5 size-4 shrink-0 accent-primary"
                        />
                        <span>{option.label}</span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
