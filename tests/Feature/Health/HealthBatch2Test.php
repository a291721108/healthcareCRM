<?php
namespace Tests\Feature\Health;

use App\Health\Models\{Customer,Catalog,HealthRecord,HealthIndicator,HealthReportItem};
use App\Health\Services\{HealthDecimal,HealthComparison};
use Database\Seeders\Health\{HealthFoundationSeeder,HealthBatch2Seeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class HealthBatch2Test extends TestCase
{
    use RefreshDatabase;
    private string $attachmentRoot;
    public function createApplication()
    {
        $app=parent::createApplication();
        if(!$app->environment('testing')) throw new \RuntimeException('仅可在 testing 环境测试');
        $app['config']->set(['database.default'=>'sqlite','database.connections.sqlite.url'=>null,
            'database.connections.sqlite.database'=>':memory:','session.driver'=>'array',
            'cache.default'=>'array','rui_health.office_password'=>'']);
        $app['db']->purge('sqlite');
        return $app;
    }
    protected function setUp(): void
    {
        parent::setUp();
        $this->attachmentRoot=sys_get_temp_dir().'/rui-health-test-'.Str::uuid();
        config(['rui_health.test_reports_root'=>$this->attachmentRoot]);
        $this->seed([HealthFoundationSeeder::class,HealthBatch2Seeder::class]);
    }
    protected function tearDown(): void
    {
        if(isset($this->attachmentRoot) && is_dir($this->attachmentRoot)) File::deleteDirectory($this->attachmentRoot);
        parent::tearDown();
    }
    private function client(): Customer
    {
        return Customer::create(['code'=>'TEST-'.Str::ulid(),'name'=>'虚构测试客户','source'=>'unknown','deal_status'=>'lead','service_status'=>'active','sms_opt_in'=>false]);
    }
    private function report(Customer $c,string $day='2026-01-01',string $institution='虚构检验机构'): HealthRecord
    {
        return HealthRecord::create(['customer_id'=>$c->id,'title'=>'虚构体检报告','report_date'=>$day,'test_date'=>$day,'source'=>'self','institution'=>$institution,'result_label'=>'pending']);
    }
    private function item(HealthRecord $r,string $value='10',string $unit='示例单位',string $max='20'): HealthReportItem
    {
        return $r->items()->create([
            'indicator_id'=>HealthIndicator::where('code','CREA')->firstOrFail()->id,'raw_name'=>'虚构示例',
            'raw_result'=>$value,'numeric_value'=>HealthDecimal::clean($value),'unit'=>$unit,'unit_key'=>hash('sha256',$unit),
            'reference_low'=>'1','reference_high'=>$max,'reference_text'=>'示例范围',
        ]);
    }
    public function test_catalog_seed_additive_and_idempotent(): void
    {
        $this->assertSame(23,Catalog::where('kind','test')->count());
        $this->assertSame(18,Catalog::where('kind','service')->count());
        $this->assertSame(38,HealthIndicator::count());
        $catalog=Catalog::where('kind','test')->firstOrFail();$catalog->update(['sample'=>'人工修改值','enabled'=>false]);
        $this->seed(HealthBatch2Seeder::class);
        $this->assertSame('人工修改值',$catalog->fresh()->sample);
        $this->assertFalse($catalog->fresh()->enabled);
        $this->assertDatabaseHas('catalogs',['kind'=>'service','name'=>'干眼','enabled'=>false]);
        $this->assertSame(38,HealthIndicator::count());
        $this->assertDatabaseCount('customers',0);
    }
    public function test_record_and_correct_item_with_history_and_owner_guard(): void
    {
        $c=$this->client();$other=$this->client();
        $this->post(route('health.records.store',$c),['title'=>'虚构报告','report_date'=>'2026-01-01','source'=>'self','result_label'=>'pending','institution'=>'测试机构'])->assertSessionHasNoErrors()->assertRedirect();
        $r=HealthRecord::where('customer_id',$c->id)->firstOrFail();
        $payload=['indicator_id'=>HealthIndicator::where('code','CREA')->firstOrFail()->id,'raw_result'=>'12.5','unit'=>'示例单位','reference_low'=>'1','reference_high'=>'10'];
        $this->post(route('health.records.items.store',[$c,$r]),$payload)->assertSessionHasNoErrors()->assertRedirect();
        $item=$r->items()->firstOrFail();
        $this->assertSame('high',$item->flag());
        $this->post(route('health.records.items.store',[$c,$r]),$payload)->assertSessionHasErrors('indicator_id');
        $this->put(route('health.records.items.update',[$c,$r,$item]),array_replace($payload,['raw_result'=>'9','reason'=>'核对更正']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('within',$item->fresh()->flag());
        $this->assertSame('12.5',$item->revisions()->firstOrFail()->previous_data['raw_result']);
        $this->get(route('health.records.show',[$other,$r]))->assertNotFound();
        $this->get(route('health.records.items.edit',[$other,$r,$item]))->assertNotFound();
        $this->get(route('health.records.compare',['customer'=>$other,'report_ids'=>[$r->id]]))->assertSessionHasErrors('report_ids');
        $this->get(route('health.records.show',[$c,$r]))->assertOk()->assertSee('核对更正');
    }
    public function test_compare_only_matching_conditions_and_no_inferred_results(): void
    {
        $c=$this->client();
        $r1=$this->report($c,'2026-01-01');$r2=$this->report($c,'2026-02-01');
        $r3=$this->report($c,'2026-03-01','另一虚构机构');$r4=$this->report($c,'2026-04-01');
        $this->item($r1,'10.5');$this->item($r2,'11.75');$this->item($r3,'12');
        $this->item($r4,'>12');
        $rows=(new HealthComparison())->build(HealthRecord::with('items.indicator')->orderBy('report_date')->get());
        $this->assertCount(1,$rows);
        $this->assertSame('+1.25',$rows[0]['cells'][$r2->id]['comparison']['text']);
        $this->assertSame('不可直接比较',$rows[0]['cells'][$r3->id]['comparison']['text']);
        $this->assertSame('unknown',$rows[0]['cells'][$r4->id]['item']->flag());
        $this->assertCount(1,$rows[0]['trends']);
        $this->assertCount(2,$rows[0]['trends'][0]['points']);
        $r5=$this->report($c,'2026-05-01');
        $this->item($r5,'13','不同单位');
        $r6=$this->report($c,'2026-06-01');
        $this->item($r6,'14','示例单位','21');
        $rows=(new HealthComparison())->build(HealthRecord::with('items.indicator')->orderBy('report_date')->get());
        $this->assertCount(2,$rows);
        $this->get(route('health.records.compare',['customer'=>$c,'report_ids'=>[$r1->id,$r2->id,$r3->id]]))->assertOk()->assertSee('+1.25')->assertSee('不可直接比较');
        $this->assertSame('0.00000001',HealthDecimal::clean('0.00000001'));
        $this->assertNull(HealthDecimal::parse('>10'));
        $this->assertNull(HealthDecimal::parse('阳性'));
    }
    public function test_private_append_only_attachment_and_ownership(): void
    {
        $c=$this->client();$other=$this->client();$r=$this->report($c);
        foreach([1,2] as $n){
            $pdf=UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\n% fictional fixture {$n}\n%%EOF");
            $this->post(route('health.records.attachments.store',[$c,$r]),['attachments'=>[$pdf]])->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertSame(2,$r->attachments()->count());
        $a=$r->attachments()->firstOrFail();
        $this->assertFileExists($this->attachmentRoot.'/'.$a->path);
        $this->get(route('health.records.attachments.download',[$other,$r,$a]))->assertNotFound();
        $this->get(route('health.records.attachments.download',[$c,$r,$a]))->assertOk()->assertDownload('test.pdf');
        $this->assertNotSame($r->attachments()->first()->path,$r->attachments()->latest('id')->first()->path);
    }
    public function test_pages_render(): void
    {
        $c=$this->client();$r=$this->report($c);$item=$this->item($r);
        foreach([
            route('health.records.index'),route('health.records.customer',$c),route('health.records.create',$c),
            route('health.records.show',[$c,$r]),route('health.records.edit',[$c,$r]),
            route('health.records.items.create',[$c,$r]),route('health.records.items.edit',[$c,$r,$item]),
            route('health.records.compare',$c),route('health.indicators.index'),route('health.indicators.create'),route('health.indicators.edit',$item->indicator),
        ] as $url) $this->get($url)->assertOk();
    }
}
