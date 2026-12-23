import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';

/** What the extra charge pays for: transport has its own account, picking goes to purchases. */
export function ChargeTypeField({ error }: { error?: string }) {
    const { locale } = useLocale();

    return (
        <div className="grid content-start gap-2">
            <Label htmlFor="shipping_concept">
                {translate('Charge type', locale)}
            </Label>
            <select
                id="shipping_concept"
                name="shipping_concept"
                defaultValue="transport"
                className="h-9 rounded-md border bg-background px-3 text-sm"
            >
                <option value="transport">
                    {translate('Transport', locale)}
                </option>
                <option value="picking">
                    {translate('Picking (goes to purchases)', locale)}
                </option>
            </select>
            <InputError message={error} />
        </div>
    );
}
