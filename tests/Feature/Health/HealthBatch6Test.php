<?php
namespace Tests\Feature\Health;
use App\Health\Models\{Customer,CustomerImport,Center,Catalog,CustomerProject,ServiceRecord,ServicePlan,Staff,SmsNotice,Followup};
use App\Health\Services\{HealthStatistics,HealthWorkbook,CustomerImportService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class HealthBatch6Test extends TestCase
{
    use RefreshDatabase;
    public function createApplication()
    {
        $app=parent::createApplication();
        if(!$app->environment('testing'))throw new \RuntimeException('仅允许 testing 环境');
        $app['config']->set(['database.default'=>'sqlite','database.connections.sqlite.url'=>null,'database.connections.sqlite.database'=>':memory:',
            'session.driver'=>'array','cache.default'=>'array','rui_health.office_password'=>'','app.timezone'=>'Asia/Shanghai',
            'app.key'=>'base64:'.base64_encode(str_repeat('x',32)),'rui_health_sms.mode'=>'mock','rui_health_sms.allow_live'=>false]);
        $app['db']->purge('sqlite');return $app;
    }
    protected function setUp(): void{parent::setUp();Http::preventStrayRequests();}
    private function customer(string $name,string $phone,?int $center=null,string $state='active'): Customer
    {
        return Customer::create(['code'=>'RZ'.Str::ulid(),'name'=>$name,'phone'=>$phone,'sex'=>'unknown','source'=>'unknown',
            'deal_status'=>'lead','service_status'=>$state,'center_id'=>$center,'sms_opt_in'=>false]);
    }
    private function project(Customer $c,Catalog $catalog): CustomerProject
    {
        return CustomerProject::create(['customer_id'=>$c->id,'catalog_id'=>$catalog->id,'project_name'=>$catalog->name,
            'confirmed_on'=>'2026-01-01','scheme'=>'虚构测试记录','planned_count'=>10,'schedule_mode'=>'custom','status'=>'in_progress']);
    }
    private function record(CustomerProject $p,int $i,string $date,string $status,string $type='测试A',?string $unit='亿',?string $qty='2.25',bool $done=false,?int $center=null): ServiceRecord
    {
        $s=$p->plans()->create(['sequence'=>$i,'status'=>$done?'completed':'scheduled','planned_on'=>$date,'actual_on'=>$done?$date:null]);
        return ServiceRecord::create(['customer_id'=>$p->customer_id,'customer_project_id'=>$p->id,'service_plan_id'=>$s->id,
            'center_id'=>$center,'outbound_status'=>$status,'outbound_on'=>$date,'cell_type'=>$type,'outbound_unit'=>$unit,'outbound_quantity'=>$qty,
            'actual_quantity'=>$done?'1.5':null,'actual_unit'=>$done?'袋':null,'actual_service_name'=>$done?'虚构执行':null]);
    }
    public function test_statistics_only_counts_issued_and_separates_units_historical_and_actual_completion(): void
    {
        $old=Center::create(['name'=>'历史测试中心','enabled'=>true]);$new=Center::create(['name'=>'当前测试中心','enabled'=>true]);
        $c=$this->customer('虚构甲','13800000001',$new->id,'deceased');
        $catalog=Catalog::create(['name'=>'虚构项目','kind'=>'service','enabled'=>true]);
        $p=$this->project($c,$catalog);
        $this->record($p,1,'2026-01-10','issued','测试A','亿','2.25',false,$old->id);
        $this->record($p,2,'2026-01-11','issued','测试A','亿','1.75',true,$old->id);
        $this->record($p,3,'2026-02-01','issued','测试A','万','8',false,$old->id);
        $this->record($p,4,'2026-02-02','issued','测试B','袋','1',false,$old->id);
        $this->record($p,5,'2026-02-03','scheduled','测试A','亿','100',false,$new->id);
        $this->record($p,6,'2026-02-04','canceled','测试A','亿','100',false,$old->id);
        $this->record($p,7,'2025-12-31','issued','测试A','亿','100',false,$old->id);
        $this->record($p,8,'2026-03-02','none','测试A',null,null,true,$old->id);
        $this->record($p,9,'2026-03-03','issued','测试A','亿',null,false,$old->id);
        $stats=app(HealthStatistics::class);
        $f=['view'=>'annual','year'=>2026,'month'=>null,'center_id'=>$old->id];
        $this->assertSame(5,(int)$stats->totals($f)->total);
        $annual=$stats->annual($f)->get();$stats->decorateAnnual($f,$annual);
        $this->assertCount(1,$annual);$this->assertSame(['测试A×2'],$annual[0]->months[1]);
        $this->assertEqualsCanonicalizing(['测试A×1','测试B×1'],$annual[0]->months[2]);
        $f['view']='matrix';$matrix=$stats->matrix($f)->get();$this->assertCount(3,$matrix);
        $row=$matrix->firstWhere('outbound_unit','亿');
        $this->assertSame(3,(int)$row->total_count);$this->assertSame('4',$stats->quantity($row->total_quantity));$this->assertSame(1,(int)$row->missing);
        $this->assertSame(2,(int)$row->m01_count);$this->assertSame(0,(int)$row->m02_count);
        $f['view']='completed';$this->assertSame(2,(int)$stats->totals($f)->total);
        $f['view']='detail';$f['month']=2;$this->assertSame(2,(int)$stats->totals($f)->total);
        foreach(array_keys(HealthStatistics::VIEWS) as $v)$this->get(route('health.reports.index',['view'=>$v,'year'=>2026]))->assertOk();
        $this->get(route('health.reports.export',['view'=>'matrix','year'=>2026,'format'=>'csv']))->assertDownload();
    }
    public function test_preview_ignores_duplicates_blocks_stopped_and_requires_review(): void
    {
        $center=Center::create(['name'=>'虚构中心','enabled'=>true]);
        Staff::create(['name'=>'虚构负责人','center_id'=>$center->id,'enabled'=>true]);
        $existing=$this->customer('已有客户','13800000001',null,'deceased');
        $csv="客户姓名,手机号,中心,负责人,服务状态\n已有客户,13800000001,,,正常服务\n新客户,13800000002,虚构中心,虚构负责人,正常服务\n共用电话客户,13800000001,,,正常服务\n历史停用,13900000001,,,已故\n新客户,13800000002,,,正常服务\n";
        $upload=UploadedFile::fake()->createWithContent('customers.csv',$csv);
        $this->post(route('health.imports.preview'),['file'=>$upload])->assertSessionHasNoErrors()->assertRedirect();
        $batch=CustomerImport::firstOrFail();$rows=collect($batch->payload['analysis']['rows'])->keyBy('line');
        $this->assertSame('blocked',$rows[2]['status']);$this->assertSame('review',$rows[3]['status']);
        $this->assertSame('review',$rows[4]['status']);$this->assertSame('blocked',$rows[5]['status']);$this->assertSame('blocked',$rows[6]['status']);
        $this->get(route('health.imports.preview.show',$batch->token))->assertOk();
        $url=route('health.imports.commit',$batch->token);
        $this->post($url,['selected'=>[3],'confirm'=>1])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('customers',1);
        $this->post($url,['selected'=>[3,4],'confirm'=>1,'accept_review'=>1])->assertSessionHasNoErrors()->assertRedirect(route('health.customers.index'));
        $this->assertDatabaseCount('customers',3);
        $this->assertDatabaseHas('customers',['name'=>'新客户','followup_hold'=>true,'sms_opt_in'=>false,'center_id'=>$center->id]);
        $this->assertSame('deceased',$existing->fresh()->service_status);
        $this->assertNull($batch->fresh()->payload);$this->assertNotNull($batch->fresh()->completed_at);
        $this->assertDatabaseCount('followups',0);$this->assertDatabaseCount('health_sms_notices',0);Http::assertNothingSent();
        $this->post($url,['selected'=>[3],'confirm'=>1])->assertStatus(410);
        $this->get(route('health.customers.export',['q'=>'新客户','format'=>'csv']))->assertDownload();
        $this->get(route('health.logs.index'))->assertOk();
    }
    public function test_rechecks_duplicate_before_commit_without_writing_partial_rows(): void
    {
        $csv="姓名,电话\n甲测试,13800000011\n乙测试,13800000012\n";
        $this->post(route('health.imports.preview'),['file'=>UploadedFile::fake()->createWithContent('a.csv',$csv)])->assertRedirect();
        $batch=CustomerImport::firstOrFail();$this->customer('乙测试','13800000012');
        $this->post(route('health.imports.commit',$batch->token),['confirm'=>1,'selected'=>[2,3]])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('customers',1);$this->assertNull($batch->fresh()->completed_at);
    }
    public function test_excel_roundtrip_and_csv_formula_protection(): void
    {
        $book=app(HealthWorkbook::class);
        $csv=$book->download('test','csv',['姓名','备注'],[['虚构','=1+1']]);
        $path=$csv->getFile()->getPathname();
        try{$this->assertStringContainsString("'=1+1",file_get_contents($path));}finally{@unlink($path);}
        if(!class_exists(\ZipArchive::class)||!class_exists(\XMLWriter::class)||!class_exists(\DOMDocument::class))$this->markTestSkipped('需要 PHP zip、XML 扩展');
        $xlsx=$book->download('test','xlsx',['客户姓名','手机号','备注'],[['虚构客户','013800000001','=1+1']]);
        $path=$xlsx->getFile()->getPathname();
        try{
            $doc=$book->read(new UploadedFile($path,'test.xlsx',null,null,true));
            $this->assertSame('013800000001',$doc['rows'][1]['cells'][1]);$this->assertSame('=1+1',$doc['rows'][1]['cells'][2]);
            $this->assertSame('ready',app(CustomerImportService::class)->analyze($doc)['rows'][0]['status']);
        }finally{@unlink($path);}
    }
}
