<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\CommercialFieldSession;
use App\Models\CommercialVisit;
use App\Models\Expense;
use App\Models\PurchaseDocument;
use App\Models\SupplyPoint;
use App\Models\SupplyPointImport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AuditableObserver
{
    public function created(Model $model): void
    {
        $this->record($model, 'created', null, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        unset($changes['updated_at']);

        if ($changes !== []) {
            $this->record($model, 'updated', array_intersect_key($model->getOriginal(), $changes), $changes);
        }
    }

    public function deleted(Model $model): void
    {
        $this->record($model, 'deleted', $model->getOriginal(), null);
    }

    private function record(Model $model, string $event, ?array $old, ?array $new): void
    {
        if (app()->runningInConsole() && auth()->guest()) {
            return;
        }

        $request = app()->bound('request') ? request() : null;

        $sensitive = [
            'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'mailbox_password',
            'tax_id', 'merchant_tax_id', 'document_number', 'date_of_birth', 'emergency_contact_name', 'emergency_contact_phone',
            'instructions', 'annual_reference_salary', 'phone', 'prevention_notes', 'notes', 'decision_notes',
        ];
        if ($model instanceof CommercialVisit || $model instanceof CommercialFieldSession) {
            $sensitive = [...$sensitive, 'latitude', 'longitude', 'accuracy_meters', 'address', 'visited_at', 'started_at', 'ended_at'];
        }
        if ($model instanceof SupplyPoint) {
            $sensitive = [...$sensitive, 'cups', 'cups_key', 'address'];
        }
        if ($model instanceof SupplyPointImport) {
            // Las distribuidoras ponen el CUPS en el nombre del fichero.
            $sensitive = [...$sensitive, 'original_name'];
        }
        $sanitize = fn (?array $values) => $values === null ? null : collect($values)->mapWithKeys(
            fn ($value, $key) => [$key => in_array($key, $sensitive, true) ? '[REDACTED]' : $value]
        )->all();

        if ($new !== null && ($model instanceof Expense || $model instanceof PurchaseDocument)) {
            $owner = $model instanceof Expense ? 'expense_id' : 'purchase_document_id';
            $new['received_identity_ids'] = DB::table('received_invoice_identities')->where($owner, $model->getKey())->orderBy('id')->pluck('id')->all();
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'event' => $event,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'old_values' => $sanitize($old),
            'new_values' => $sanitize($new),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'correlation_id' => $request?->attributes->get('correlation_id'),
            'route' => $request?->route()?->getName(),
            'method' => $request?->method(),
        ]);
    }
}
