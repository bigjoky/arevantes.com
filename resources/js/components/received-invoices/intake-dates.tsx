import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormSection } from '@/components/forms/form-layout';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLocale } from '@/hooks/use-locale';
import { translate } from '@/i18n';

/**
 * The four dates of a received invoice, always visible and editable.
 * Defaults: operation = invoice date, accounting = today (never before the
 * invoice), registration = accounting. The server validates the same rules.
 */
export function IntakeDates({
    errors: providedErrors,
    today,
    issueName = 'issue_date',
    initialIssue,
    initialDue,
}: {
    errors?: Record<string, string | undefined>;
    today: string;
    issueName?: string;
    initialIssue?: string;
    initialDue?: string;
}) {
    const { locale } = useLocale();
    const pageErrors = usePage().props.errors as Record<
        string,
        string | undefined
    >;
    const errors = providedErrors ?? pageErrors ?? {};
    const [issue, setIssue] = useState(initialIssue || today);
    const [operation, setOperation] = useState<string | null>(null);
    const [accounting, setAccounting] = useState(today);
    const [registered, setRegistered] = useState<string | null>(null);
    const [confirmed, setConfirmed] = useState(false);
    const operationValue = operation ?? issue;
    const registeredValue = registered ?? accounting;
    const otherYear =
        issue !== '' &&
        accounting !== '' &&
        issue.slice(0, 4) !== accounting.slice(0, 4);
    const accountingBeforeIssue =
        accounting !== '' && issue !== '' && accounting < issue;
    const registeredBeforeIssue =
        registeredValue !== '' && issue !== '' && registeredValue < issue;
    const operationAfterIssue =
        operationValue !== '' && issue !== '' && operationValue > issue;

    const date = ({
        name,
        label,
        help,
        value,
        onChange,
        warning,
    }: {
        name: string;
        label: string;
        help: string;
        value: string;
        onChange: (value: string) => void;
        warning?: string | false;
    }) => (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={`intake-${name}`}>{label}</Label>
            <Input
                id={`intake-${name}`}
                name={name}
                type="date"
                value={value}
                required
                onChange={(event) => onChange(event.target.value)}
                aria-describedby={`intake-${name}-help`}
            />
            <p
                id={`intake-${name}-help`}
                className="text-xs text-muted-foreground"
            >
                {help}
            </p>
            {warning ? (
                <p
                    className="text-xs text-amber-700 dark:text-amber-400"
                    role="status"
                >
                    {warning}
                </p>
            ) : null}
            <InputError message={errors[name]} />
        </div>
    );

    return (
        <FormSection
            title={translate('Invoice dates', locale)}
            description={translate(
                'Each date has its own meaning. Past invoices use the same form: enter their real dates.',
                locale,
            )}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                {date({
                    name: issueName,
                    label: translate('Invoice date', locale),
                    help: translate(
                        'Date the supplier issued the document, as printed on the invoice.',
                        locale,
                    ),
                    value: issue,
                    onChange: (value) => {
                        setIssue(value);

                        if (accounting < value) {
                            setAccounting(value);
                        }
                    },
                })}
                {date({
                    name: 'operation_date',
                    label: translate('Operation date', locale),
                    help: translate(
                        'Date of the supply or service (accrual). It may be earlier or, for advance payments, later than the invoice date.',
                        locale,
                    ),
                    value: operationValue,
                    onChange: setOperation,
                    warning:
                        operationAfterIssue &&
                        translate(
                            'The operation date is later than the invoice date. Check that the invoice documents an advance payment.',
                            locale,
                        ),
                })}
                {date({
                    name: 'accounting_date',
                    label: translate('Accounting date', locale),
                    help: translate(
                        'Date of the journal entry. It cannot precede the invoice date and must fall in an open month and fiscal year.',
                        locale,
                    ),
                    value: accounting,
                    onChange: setAccounting,
                    warning:
                        accountingBeforeIssue &&
                        translate(
                            'The accounting date cannot precede the invoice date.',
                            locale,
                        ),
                })}
                {date({
                    name: 'registered_on',
                    label: translate('Registration date', locale),
                    help: translate(
                        'Entry in the received-invoice book: the date the invoice was received. It sets the VAT book period; the deduction quarter is confirmed in the fiscal review.',
                        locale,
                    ),
                    value: registeredValue,
                    onChange: setRegistered,
                    warning:
                        registeredBeforeIssue &&
                        translate(
                            'The registration date cannot precede the invoice date.',
                            locale,
                        ),
                })}
                <div className="grid min-w-0 gap-2">
                    <Label htmlFor="intake-due_date">
                        {translate('Due date', locale)}
                    </Label>
                    <Input
                        id="intake-due_date"
                        name="due_date"
                        type="date"
                        defaultValue={initialDue}
                    />
                    <p className="text-xs text-muted-foreground">
                        {translate(
                            'Payment due date agreed with the supplier.',
                            locale,
                        )}
                    </p>
                    <InputError message={errors.due_date} />
                </div>
                <div className="grid min-w-0 gap-2">
                    <Label htmlFor="intake-document_reference">
                        {translate('Documentary reference (optional)', locale)}
                    </Label>
                    <Input
                        id="intake-document_reference"
                        name="document_reference"
                        maxLength={255}
                    />
                    <p className="text-xs text-muted-foreground">
                        {translate(
                            'Delivery note, contract or file that supports the invoice. Not the invoice number.',
                            locale,
                        )}
                    </p>
                    <InputError message={errors.document_reference} />
                </div>
            </div>
            {otherYear ? (
                <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                    <p>
                        {translate(
                            'The invoice is posted in a fiscal year different from its issue year. Corporate tax: LIS art. 11.3 applies to expenses recorded in a later year.',
                            locale,
                        )}
                    </p>
                    <label className="mt-2 flex items-center gap-2">
                        <input
                            type="checkbox"
                            name="confirm_other_year"
                            value="1"
                            checked={confirmed}
                            onChange={(event) =>
                                setConfirmed(event.target.checked)
                            }
                        />
                        {translate(
                            'I confirm the posting in this fiscal year',
                            locale,
                        )}
                    </label>
                    <InputError message={errors.confirm_other_year} />
                </div>
            ) : null}
            <InputError message={errors.accounting_period} />
        </FormSection>
    );
}
