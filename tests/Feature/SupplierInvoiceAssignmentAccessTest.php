<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\PurchaseDocument;
use App\Models\PurchaseInboxDocument;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupplierInvoiceAssignmentAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_attachment_routes_require_permission_and_assignment(): void
    {
        Storage::fake('local');
        $profile = PermissionProfile::create(['name' => 'Assigned invoices', 'slug' => 'assigned-invoices']);
        $permission = Permission::firstOrCreate(['key' => 'manage-catalog'], ['name' => 'Catalog', 'category' => 'supply']);
        $profile->permissions()->sync([$permission->id]);
        $alice = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $bob = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $supplier = Supplier::create(['legal_name' => 'Synthetic supplier', 'tax_id' => 'B12345678', 'country' => 'ES']);
        $documents = [];
        foreach (['own' => $alice->id, 'other' => $bob->id, 'unassigned' => null] as $name => $assignee) {
            $document = PurchaseDocument::create(['type' => 'supplier_invoice', 'supplier_id' => $supplier->id, 'assigned_to' => $assignee, 'number' => 'AUD-'.$name, 'supplier_number' => 'INV-'.$name, 'status' => 'registered', 'issue_date' => '2026-07-13', 'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121]);
            Storage::disk('local')->put('audit/'.$name.'.pdf', 'synthetic');
            $document->attachment()->create(['original_name' => $name.'.pdf', 'path' => 'audit/'.$name.'.pdf', 'mime_type' => 'application/pdf', 'size' => 9, 'file_hash' => hash('sha256', $name), 'extraction_status' => 'extracted']);
            $documents[$name] = $document;
        }

        $this->actingAs($alice)->get(route('supplier-invoices.document.download', $documents['own']))->assertOk();
        foreach (['other', 'unassigned'] as $name) {
            $document = $documents[$name];
            $this->get(route('supplier-invoices.document.download', $document))->assertForbidden();
            $this->post(route('supplier-invoices.document.store', $document))->assertForbidden();
            $this->post(route('supplier-invoices.document.extract', $document))->assertForbidden();
            $this->post(route('supplier-invoices.document.verify', $document))->assertForbidden();
        }
        $this->post(route('supplier-invoices.document.verify', $documents['own']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('verified', $documents['own']->attachment()->firstOrFail()->extraction_status);
        $this->actingAs($admin)->get(route('supplier-invoices.document.download', $documents['other']))->assertOk();

        $alice->permissionOverrides()->attach($permission, ['allowed' => false]);
        $this->actingAs($alice)->get(route('supplier-invoices.document.download', $documents['own']))->assertForbidden();
    }

    public function test_unassigned_inbox_download_does_not_bypass_invoice_assignment(): void
    {
        Storage::fake('local');
        $profile = PermissionProfile::create(['name' => 'Inbox user', 'slug' => 'inbox-user']);
        $permission = Permission::firstOrCreate(['key' => 'manage-purchases'], ['name' => 'Purchases', 'category' => 'supply']);
        $profile->permissions()->sync([$permission->id]);
        $user = User::factory()->create(['role' => 'commercial', 'permission_profile_id' => $profile->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        Storage::disk('local')->put('audit/inbox.pdf', 'synthetic');
        $inbox = PurchaseInboxDocument::create(['uploaded_by' => $user->id, 'original_name' => 'inbox.pdf', 'path' => 'audit/inbox.pdf', 'mime_type' => 'application/pdf', 'size' => 9, 'file_hash' => hash('sha256', 'inbox')]);

        $this->actingAs($user)->get(route('purchase-inbox.download', $inbox))->assertForbidden();
        $this->actingAs($admin)->get(route('purchase-inbox.download', $inbox))->assertOk();
    }
}
