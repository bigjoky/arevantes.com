<?php
namespace Tests\Feature;
use App\Models\Person;
use App\Models\SalesDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
class Prod02ArchiveAtomicityTest extends TestCase {
 use RefreshDatabase;
 public static function failures():array{return [['write_failure'],['hash_mismatch']];}
 #[DataProvider('failures')]
 public function test_failed_archive_cannot_commit_a_new_invoice(string $failure):void {
  $this->actingAs(User::factory()->create(['role'=>'admin']));
  $p=Person::create(['category'=>'customer','first_name'=>'SYN-PROD02']);
  $this->post(route('sales-documents.store'),['type'=>'invoice','person_id'=>$p->id,'issue_date'=>'2026-09-01','lines'=>[['description'=>'SYNTHETIC ONLY','quantity'=>1,'unit_price'=>100,'discount_percent'=>0,'tax_percent'=>21]]])->assertSessionHasNoErrors();
  $d=SalesDocument::firstOrFail();$before=$d->getAttributes();$series=DB::table('document_series')->orderBy('id')->get()->toJson();$journals=DB::table('journal_entries')->count();
  $name='prod02-failing-documents';config(['filesystems.private'=>$name]);$disk=\Mockery::mock(FilesystemAdapter::class);$disk->shouldReceive('exists')->andReturnFalse();$disk->shouldReceive('put')->andReturn($failure!=='write_failure');$disk->shouldReceive('get')->andReturn('synthetic corrupted bytes');$disk->shouldReceive('delete')->andReturnTrue();Storage::partialMock()->shouldReceive('disk')->with($name)->andReturn($disk);
  $this->withoutExceptionHandling();
  try{$this->post(route('sales-documents.issue',$d),['issue_date'=>'2026-09-01']);$this->fail('Emission must fail before commit.');}catch(\RuntimeException $e){$this->assertStringContainsString($failure==='write_failure'?'could not be archived':'integrity check',$e->getMessage());}
  $this->assertSame($before,$d->fresh()->getAttributes());$this->assertSame($series,DB::table('document_series')->orderBy('id')->get()->toJson());$this->assertSame($journals,DB::table('journal_entries')->count());$this->assertNull($d->fresh()->archived_pdf_path);$this->assertNull($d->fresh()->archived_pdf_hash);
 }
}
