<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Facturas de la tienda online: factura simplificada (particulares) y serie de
 * numeración propia elegida al preparar el borrador (WEB y WEBS).
 */
return new class extends Migration
{
    private const SERIES = ['web_invoice' => 'WEB', 'web_simplified_invoice' => 'WEBS'];

    public function up(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            // complete = factura completa; simplified = factura simplificada (RD 1619/2012, art. 4).
            $table->string('invoice_kind', 12)->default('complete')->after('type');
            // Serie con la que se numera al emitir; vacía = la del tipo de documento.
            $table->string('numbering_series', 40)->nullable()->after('document_series_id');
        });
        Schema::table('store_order_links', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->after('sales_document_id')->unique()->constrained('sales_documents')->nullOnDelete();
        });

        $years = DB::table('document_series')->where('document_type', 'invoice')->whereNotNull('fiscal_year_id')->get(['fiscal_year_id', 'fiscal_year']);
        foreach ($years as $year) {
            foreach (self::SERIES as $type => $prefix) {
                $exists = DB::table('document_series')->where('document_type', $type)->where('fiscal_year_id', $year->fiscal_year_id)->exists();
                if (! $exists) {
                    DB::table('document_series')->insert([
                        'document_type' => $type, 'name' => $prefix.' '.$year->fiscal_year, 'prefix' => $prefix, 'next_number' => 1,
                        'fiscal_year' => $year->fiscal_year, 'fiscal_year_id' => $year->fiscal_year_id, 'is_active' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Solo se retiran las series sin ninguna factura emitida.
        DB::table('document_series')->whereIn('document_type', array_keys(self::SERIES))->where('next_number', 1)->delete();
        Schema::table('store_order_links', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_id');
        });
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->dropColumn(['invoice_kind', 'numbering_series']);
        });
    }
};
