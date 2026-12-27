<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Person;
use App\Models\SupplyPoint;
use App\Models\SupplyPointConsumption;
use App\Models\SupplyPointImport;
use App\Models\User;
use App\Services\Energy\SupplyPointSummary;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SupplyPointImportTest extends TestCase
{
    use RefreshDatabase;

    private const CUPS = 'ES0000000000000001TR';

    private Person $person;

    private SupplyPoint $point;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27 12:00:00');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->person = Person::create(['category' => 'customer', 'first_name' => 'Ana']);
        $this->point = SupplyPoint::create(['person_id' => $this->person->id, 'name' => 'Vivienda', 'cups' => self::CUPS, 'contracted_power_kw' => ['P1' => 4.6]]);
    }

    /** Días completos en el formato de i-DE, UFD y Datadis. */
    private function rows(string $from, string $to, string $kwh = '0,5', string $method = 'R'): string
    {
        $rows = '';
        for ($day = CarbonImmutable::parse($from, 'Europe/Madrid'); $day->toDateString() <= $to; $day = $day->addDay()) {
            $hours = intdiv($day->addDay()->getTimestamp() - $day->getTimestamp(), 3600);
            foreach (range(1, $hours) as $hour) {
                $rows .= self::CUPS.';'.$day->format('d/m/Y').";{$hour};{$kwh};{$method}\n";
            }
        }

        return $rows;
    }

    private function csv(string $rows, string $header = 'CUPS;Fecha;Hora;Consumo_kWh;Metodo_obtencion'): string
    {
        return $header."\n".$rows;
    }

    private function preview(string $content, bool $replace = false, string $name = 'consumo.csv'): TestResponse
    {
        return $this->post(route('people.supply-points.imports.preview', [$this->person, $this->point]), ['file' => UploadedFile::fake()->createWithContent($name, $content), 'replace' => $replace ? '1' : '0'], ['Accept' => 'application/json']);
    }

    private function import(string $content, bool $replace = false): TestResponse
    {
        $token = $this->preview($content, $replace)->assertOk()->json('token');

        return $this->post(route('people.supply-points.imports.store', [$this->person, $this->point]), ['file' => UploadedFile::fake()->createWithContent(self::CUPS.'.csv', $content), 'replace' => $replace ? '1' : '0', 'token' => $token]);
    }

    public function test_a_year_is_previewed_without_writing_and_then_saved_by_months(): void
    {
        $csv = $this->csv($this->rows('2025-12-01', '2026-11-30'));
        $this->preview($csv)->assertOk()->assertJson(['days' => 365, 'kwh' => 4380, 'from' => '2025-12-01', 'to' => '2026-11-30', 'missing_days' => 0, 'warnings' => [], 'estimated_hours' => 0])->assertJsonCount(12, 'periods');
        $this->assertDatabaseCount('supply_point_imports', 0);
        $this->assertDatabaseCount('supply_point_consumptions', 0);

        $this->import($csv)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('supply_point_days', 365);
        $summary = app(SupplyPointSummary::class)->consumption($this->point->consumptions()->get());
        $this->assertTrue($summary['complete']);
        $this->assertSame(4380.0, $summary['kwh']);
        $this->assertSame('[REDACTED]', AuditLog::where('auditable_type', (new SupplyPointImport)->getMorphClass())->sole()->new_values['original_name']);

        // El mismo fichero otra vez no duplica nada.
        $this->preview($csv)->assertOk()->assertJson(['days' => 0, 'already_recorded_days' => 365]);
        $this->import($csv)->assertSessionHasErrors('file');
        $this->assertDatabaseCount('supply_point_imports', 1);
    }

    public function test_clock_change_days_accept_every_known_numbering(): void
    {
        $line = fn (string $date, int|string $hour, string $kwh = '1') => self::CUPS.";{$date};{$hour};{$kwh};R\n";
        $day = fn (string $date, array $hours) => implode('', array_map(fn ($hour) => $line($date, $hour), $hours));
        $valid = [
            $day('29/03/2026', range(1, 23)),
            $day('29/03/2026', array_diff(range(1, 24), [3])),
            $day('29/03/2026', array_diff(range(1, 24), [2])),
            $day('25/10/2026', range(1, 25)),
            $day('25/10/2026', [1, 2, 3, 3, ...range(4, 24)]),
            $day('2026/10/25', ['01:00', '02:00', '02:00', ...array_map(fn ($hour) => sprintf('%02d:00', $hour), range(3, 24))]),
            $day('24/10/2026', array_map(fn ($hour) => sprintf('%02d:00', $hour), range(0, 23))),
        ];
        foreach ([23, 23, 23, 25, 25, 25, 24] as $index => $hours) {
            $this->preview($this->csv($valid[$index]))->assertOk()->assertJson(['days' => 1, 'kwh' => $hours, 'duplicates' => 0]);
        }
        $invalid = [
            $day('25/10/2026', range(1, 24)),
            $day('29/03/2026', range(1, 24)),
            $day('29/03/2026', array_diff(range(1, 24), [9])),
            $day('24/10/2026', range(1, 23)),
            $day('24/10/2026', range(1, 25)),
        ];
        foreach ($invalid as $rows) {
            $this->preview($this->csv($rows))->assertOk()->assertJson(['days' => 0, 'missing_days' => 1]);
        }
        // Dos lecturas del cambio de hora se guardan en su orden.
        $this->import($this->csv(str_replace('25/10/2026;3;1;R'."\n".self::CUPS.';25/10/2026;3;1;R', '25/10/2026;3;7;R'."\n".self::CUPS.';25/10/2026;3;8;R', $valid[4])))->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 7, 8, 1], array_slice(json_decode(DB::table('supply_point_days')->sole()->grid_kwh), 0, 5));
    }

    public function test_gaps_duplicates_and_contradictions_are_reported_and_left_out(): void
    {
        $rows = $this->rows('2026-11-01', '2026-11-10');
        $rows = str_replace(self::CUPS.";03/11/2026;5;0,5;R\n", '', $rows); // Falta una hora.
        $rows = str_replace(self::CUPS.';05/11/2026;5;0,5;R', self::CUPS.';05/11/2026;5;;R', $rows); // Hora sin lectura.
        $rows .= self::CUPS.";07/11/2026;5;0,5;R\n".self::CUPS.";08/11/2026;5;0,9;R\n".self::CUPS.";31/02/2026;1;0,5;R\n".self::CUPS.";09/11/2026;1;-3;R\n";
        $this->preview($this->csv($rows))->assertOk()->assertJson([
            'days' => 7, 'missing_days' => 3, 'conflict_days' => 1, 'duplicates' => 1, 'invalid_rows' => 2,
            'gaps' => [['from' => '2026-11-03', 'to' => '2026-11-03'], ['from' => '2026-11-05', 'to' => '2026-11-05'], ['from' => '2026-11-08', 'to' => '2026-11-08']],
        ]);
        $this->import($this->csv($rows))->assertSessionHasNoErrors();
        $this->assertSame(4, SupplyPointConsumption::count());
        $this->assertSame(7, app(SupplyPointSummary::class)->consumption($this->point->consumptions()->get())['covered_days']);
    }

    public function test_units_decimals_and_self_consumption_are_recognised(): void
    {
        $header = 'CUPS;Fecha;Hora;AE_kWh;AS_KWh;AE_AUTOCONS_kWh;REAL/ESTIMADO';
        $solar = '';
        foreach (range(1, 24) as $hour) {
            $solar .= self::CUPS.";10/11/2026;{$hour};0,25;0,1;0,2;".($hour > 20 ? 'E' : 'R')."\n";
        }
        $this->preview("\xEF\xBB\xBF".$this->csv($solar, $header))->assertOk()->assertJson(['kwh' => 6, 'export_kwh' => 2.4, 'self_consumption_kwh' => 4.8, 'estimated_hours' => 4, 'warnings' => ['self_consumption_not_recorded']]);
        // Sin dato de excedentes en una hora no se inventa un cero.
        $this->preview($this->csv(str_replace(';5;0,25;0,1;', ';5;0,25;;', $solar), $header))->assertOk()->assertJson(['kwh' => 6, 'export_kwh' => null]);

        $this->preview($this->csv($this->rows('2026-11-10', '2026-11-10', '250'), 'CUPS;Fecha;Hora;Consumo (Wh);Metodo'))->assertOk()->assertJson(['kwh' => 6, 'warnings' => []]);
        $this->preview($this->csv($this->rows('2026-11-10', '2026-11-10', '250'), 'CUPS;Fecha;Hora;Consumo;Metodo'))->assertOk()->assertJson(['kwh' => 6000, 'warnings' => ['no_unit', 'over_power']]);
        $datadis = implode('', array_map(fn ($hour) => self::CUPS.sprintf(',2026/11/10,%02d:00,0.25,Real', $hour)."\n", range(1, 24)));
        $this->preview($this->csv($datadis, 'cups,date,time,consumptionKWh,obtainMethod'))->assertOk()->assertJson(['kwh' => 6, 'days' => 1]);
        $catalan = mb_convert_encoding($this->csv($this->rows('2026-11-10', '2026-11-10', '0,25'), 'CUPS;Data;Hora;AE_kWh;LECTURA REAL/ESTIMADA'), 'UTF-16LE', 'UTF-8');
        $this->preview("\xFF\xFE".$catalan)->assertOk()->assertJson(['kwh' => 6]);
    }

    public function test_files_that_are_not_an_hourly_curve_of_this_supply_are_rejected(): void
    {
        $ok = $this->rows('2026-11-10', '2026-11-10');
        $other = str_replace(self::CUPS, 'ES0000000000000002TW', $ok);
        foreach ([
            'suministro' => $this->csv($other),
            'más de un suministro' => $this->csv($ok.$other),
            'cuartohorario' => $this->csv(self::CUPS.";10/11/2026;00:15;0,1;R\n"),
            'No es un fichero horario' => "mes;consumo_punta_kWh\n2026-11;20\n",
            'ninguna hora' => $this->csv("x;y;z;w;R\n"),
            'vacío' => ' ',
        ] as $message => $content) {
            $response = $this->withHeader('Accept-Language', 'es')->preview($content)->assertUnprocessable();
            $this->assertStringContainsString($message, $response->json('errors.file.0'));
        }
        $this->preview($this->csv($ok), name: 'consumo.xlsx')->assertUnprocessable();
        $this->point->update(['cups' => null]);
        $this->preview($this->csv($ok))->assertUnprocessable();
    }

    public function test_recorded_consumption_is_kept_unless_replacement_is_requested(): void
    {
        $manual = fn (string $from, string $to) => $this->point->consumptions()->create(['starts_on' => $from, 'ends_on' => $to, 'kwh' => 99, 'source' => 'invoice']);
        $partial = $manual('2026-10-20', '2026-11-05');
        $covered = $manual('2026-11-10', '2026-11-12');
        $csv = $this->csv($this->rows('2026-11-01', '2026-11-20'));

        $this->preview($csv)->assertOk()->assertJson(['days' => 12, 'already_recorded_days' => 8])->assertJsonCount(1, 'replaceable');
        $this->preview($csv, true)->assertOk()->assertJson(['days' => 15, 'already_recorded_days' => 5]);
        $this->import($csv, true)->assertSessionHasNoErrors();
        $this->assertModelExists($partial);
        $this->assertModelMissing($covered);
        $this->assertSame(1, AuditLog::where('event', 'deleted')->where('auditable_id', $covered->id)->where('auditable_type', $covered->getMorphClass())->count());

        // La descarga del mes siguiente solo añade lo que falta.
        $this->import($this->csv($this->rows('2026-11-15', '2026-11-25')))->assertSessionHasNoErrors();
        $this->assertSame(5, SupplyPointImport::latest('id')->first()->days);
    }

    public function test_days_of_another_holder_and_unfinished_days_are_left_out(): void
    {
        $this->point->update(['holder_from' => '2026-12-20']);
        $this->preview($this->csv($this->rows('2026-12-15', '2026-12-28')))->assertOk()->assertJson(['days' => 7, 'from' => '2026-12-20', 'to' => '2026-12-26', 'outside_holder_days' => 5, 'unfinished_days' => 2]);
    }

    public function test_the_preview_must_match_what_is_saved_and_imports_are_deleted_whole(): void
    {
        $csv = $this->csv($this->rows('2026-11-01', '2026-11-03'));
        $token = $this->preview($csv)->json('token');
        $this->point->consumptions()->create(['starts_on' => '2026-11-02', 'ends_on' => '2026-11-02', 'kwh' => 9, 'source' => 'invoice']);
        $this->post(route('people.supply-points.imports.store', [$this->person, $this->point]), ['file' => UploadedFile::fake()->createWithContent('a.csv', $csv), 'token' => $token])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('supply_point_imports', 0);

        $this->import($csv)->assertSessionHasNoErrors();
        $import = SupplyPointImport::sole();
        $row = $import->consumptions()->firstOrFail();
        $this->delete(route('people.supply-points.consumptions.destroy', [$this->person, $this->point, $row]))->assertSessionHasErrors('consumption');
        $this->delete(route('people.supply-points.imports.destroy', [$this->person, $this->point, $import]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('supply_point_days', 0);
        $this->assertSame(1, SupplyPointConsumption::count());
    }

    public function test_another_commercial_cannot_preview_import_or_delete(): void
    {
        $csv = $this->csv($this->rows('2026-11-01', '2026-11-01'));
        $this->import($csv)->assertSessionHasNoErrors();
        $import = SupplyPointImport::sole();
        $this->person->forceFill(['owner_user_id' => User::factory()->create(['role' => 'commercial'])->id])->save();
        $other = User::factory()->create(['role' => 'commercial']);
        $foreign = Person::create(['category' => 'customer', 'first_name' => 'Eva']);
        $foreign->forceFill(['owner_user_id' => $other->id])->save();

        $this->actingAs($other);
        $this->preview($csv)->assertForbidden();
        $this->delete(route('people.supply-points.imports.destroy', [$this->person, $this->point, $import]))->assertForbidden();
        $this->delete(route('people.supply-points.imports.destroy', [$foreign, $this->point, $import]))->assertNotFound();
        $this->person = $foreign;
        $this->preview($csv)->assertNotFound();
        $this->assertModelExists($import);
    }
}
