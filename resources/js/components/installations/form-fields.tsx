import InputError from '@/components/input-error';
import LocationFields from '@/components/locations/location-fields';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';

const fieldClassName = 'grid gap-2';
const textareaClassName =
    'rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

export type SiteValue = {
    site_address_line_1?: string | null;
    site_street_number?: string | null;
    site_address_line_2?: string | null;
    site_city?: string | null;
    site_locality?: string | null;
    site_province_state?: string | null;
    site_postal_code?: string | null;
    site_country?: string | null;
    cadastral_reference?: string | null;
};

/** Address of the works, shared by the registration and the edit form. */
export function SiteFields({
    site,
    errors,
}: {
    site?: SiteValue;
    errors: Record<string, string | undefined>;
}) {
    const { locale, t } = useLocale();

    return (
        <>
            <div className="grid gap-4 md:grid-cols-[minmax(0,2fr)_minmax(8rem,0.5fr)_minmax(0,1fr)]">
                <Field
                    id="site_address_line_1"
                    label={t.street}
                    placeholder={translate('Street name', locale)}
                    defaultValue={site?.site_address_line_1}
                    error={errors.site_address_line_1}
                    required
                />
                <Field
                    id="site_street_number"
                    label={t.streetNumber}
                    placeholder="10, 10B..."
                    defaultValue={site?.site_street_number}
                    error={errors.site_street_number}
                />
                <Field
                    id="site_address_line_2"
                    label={t.address2}
                    placeholder={translate(
                        'Garage, roof access or floor',
                        locale,
                    )}
                    defaultValue={site?.site_address_line_2}
                    error={errors.site_address_line_2}
                />
            </div>

            <LocationFields
                prefix="site_"
                errors={errors}
                defaults={{
                    country: site?.site_country,
                    province: site?.site_province_state,
                    municipality: site?.site_city,
                    locality: site?.site_locality,
                    postalCode: site?.site_postal_code,
                }}
            />

            <div className="grid gap-4 md:grid-cols-2">
                <div className={fieldClassName}>
                    <Label htmlFor="cadastral_reference">
                        {translate('Cadastral reference', locale)}
                    </Label>
                    <Input
                        id="cadastral_reference"
                        name="cadastral_reference"
                        maxLength={40}
                        autoComplete="off"
                        spellCheck={false}
                        className="font-mono uppercase"
                        placeholder="9872023VH5797S0001WX"
                        defaultValue={site?.cadastral_reference ?? ''}
                        aria-describedby="cadastral_reference_hint"
                    />
                    <p
                        id="cadastral_reference_hint"
                        className="text-xs text-muted-foreground"
                    >
                        {translate(
                            '20 characters of the dwelling where the work is done. It is printed on the invoices of this installation.',
                            locale,
                        )}
                    </p>
                    <InputError message={errors.cadastral_reference} />
                </div>
            </div>
        </>
    );
}

export function Field({
    id,
    label,
    error,
    defaultValue,
    required,
    type = 'text',
    step,
    placeholder,
}: {
    id: string;
    label: string;
    error?: string;
    defaultValue?: string | null;
    required?: boolean;
    type?: string;
    step?: string;
    placeholder?: string;
}) {
    return (
        <div className={fieldClassName}>
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name={id}
                type={type}
                min={type === 'number' ? '0' : undefined}
                step={step}
                required={required}
                placeholder={placeholder}
                defaultValue={defaultValue ?? ''}
            />
            <InputError message={error} />
        </div>
    );
}

export function TextareaField({
    id,
    label,
    error,
    defaultValue,
    placeholder,
}: {
    id: string;
    label: string;
    error?: string;
    defaultValue?: string | null;
    placeholder?: string;
}) {
    return (
        <div className={fieldClassName}>
            <Label htmlFor={id}>{label}</Label>
            <textarea
                id={id}
                name={id}
                rows={4}
                className={textareaClassName}
                placeholder={placeholder}
                defaultValue={defaultValue ?? ''}
            />
            <InputError message={error} />
        </div>
    );
}
