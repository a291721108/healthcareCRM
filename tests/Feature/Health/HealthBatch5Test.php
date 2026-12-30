<?php
namespace Tests\Feature\Health;
use App\Health\Models\{Customer,Staff,Catalog,CustomerProject,SmsNotice,SmsSetting};
use App\Health\Services\Sms\{LianluGateway,SmsPlanner,SmsDispatcher,SmsClock};
use Database\Seeders\Health\{HealthFoundationSeeder,HealthBatch2Seeder,HealthBatch4Seeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Carbon\{Carbon,CarbonImmutable};
use Tests\TestCase;

class HealthBatch5Test extends TestCase
{
    use RefreshDatabase;
    public function createApplication()
    {
        $app=parent::createApplication();
        if(!$app->environment('testing'))throw new \RuntimeException('仅允许 testing 环境');
        $app['config']->set(['database.default'=>'sqlite','database.connections.sqlite.url'=>null,
            'database.connections.sqlite.database'=>':memory:','session.driver'=>'array','cache.default'=>'array','rui_health.office_password'=>'','app.timezone'=>'Asia/Shanghai',
            'rui_health_sms.mode'=>'mock','rui_health_sms.allow_live'=>false,'rui_health_sms.timezone'=>'Asia/Shanghai','rui_health_sms.test_phones'=>'','rui_health_sms.retry_codes'=>'']);
        $app['db']->purge('sqlite');return $app;
    }
    protected function setUp(): void
    {
        parent::setUp();
        $this->clock('2026-12-30 08:00:00');
        Http::preventStrayRequests();
        $this->seed([HealthFoundationSeeder::class,HealthBatch2Seeder::class,HealthBatch4Seeder::class]);
    }
    protected function tearDown(): void
    {
        Carbon::setTestNow();CarbonImmutable::setTestNow();parent::tearDown();
    }
    private function clock(string $date): void
    {
        $d=CarbonImmutable::parse($date,'Asia/Shanghai');Carbon::setTestNow($d);CarbonImmutable::setTestNow($d);
    }
    private function customer(bool $consent=true): Customer
    {
        $staff=Staff::create(['name'=>'虚构测试员工','phone'=>'13900000002','enabled'=>true]);
        return Customer::create(['code'=>'T-'.Str::ulid(),'name'=>'虚构测试客户','sex'=>'unknown','source'=>'unknown','deal_status'=>'converted','service_status'=>'active','staff_id'=>$staff->id,
            'phone'=>'13800000001','sms_opt_in'=>$consent,'sms_consent_at'=>$consent?now():null]);
    }
    private function project(Customer $c,string $target='both',?string $date=null,?string $time=null): CustomerProject
    {
        $catalog=Catalog::where('kind','service')->where('enabled',true)->firstOrFail();
        $this->post(route('health.projects.store',$c),['catalog_id'=>$catalog->id,'confirmed_on'=>SmsClock::today(),'scheme'=>'虚构软件测试记录','confirmed_scheme'=>1,
            'schedule_mode'=>'fixed','interval_days'=>9,'planned_count'=>1,'first_date'=>$date??SmsClock::date(SmsClock::today(),1),'first_time'=>'10:00',
            'appointment_target'=>$target,'appointment_send_time'=>$time])->assertSessionHasNoErrors()->assertRedirect();
        return CustomerProject::where('customer_id',$c->id)->latest('id')->firstOrFail();
    }
    private function live(): void
    {
        config(['rui_health_sms.mode'=>'lianlu','rui_health_sms.allow_live'=>true,'rui_health_sms.mch_id'=>'test-mch','rui_health_sms.app_id'=>'test-app',
            'rui_health_sms.app_key'=>'test-key','rui_health_sms.test_phones'=>'13800000001']);
        SmsSetting::current()->update(['signature_name'=>'测试签名','appointment_customer_template'=>'test-template','appointment_staff_template'=>'test-staff',
            'followup_customer_template'=>'test-followup','followup_staff_template'=>'test-followup-staff']);
    }
    public function test_merge_by_customer_role_type_time_and_simulate_without_business_completion(): void
    {
        $c=$this->customer();$a=$this->project($c);$b=$this->project($c);
        $this->assertSame(2,SmsNotice::where('kind','appointment')->count());
        foreach(SmsNotice::where('kind','appointment')->get() as $n){
            $this->assertCount(2,$n->items);$this->assertSame('2026-12-30',$n->notice_on->toDateString());
        }
        $this->post(route('health.followups.store',$c),['title'=>'虚构沟通','due_on'=>SmsClock::today(),'target'=>'both','staff_id'=>$c->staff_id,'reason'=>'测试'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('health_sms_notices',4);
        SmsSetting::current()->update(['auto_enabled'=>true,'auto_mode'=>'mock']);
        $this->clock('2026-12-30 09:10:00');
        app(SmsDispatcher::class)->automatic();app(SmsDispatcher::class)->automatic();
        $this->assertSame(4,SmsNotice::where('status','simulated')->count());
        $this->assertDatabaseCount('health_sms_attempts',4);
        $this->assertSame('scheduled',$a->plans()->firstOrFail()->status);
        $this->assertDatabaseHas('followups',['customer_id'=>$c->id,'status'=>'pending']);
        Http::assertNothingSent();
        foreach([route('health.sms.index'),route('health.sms.settings'),route('health.sms.show',SmsNotice::firstOrFail())] as $url)$this->get($url)->assertOk();
    }
    public function test_reschedule_keeps_unrelated_project_and_deceased_blocks_all_recipients(): void
    {
        $c=$this->customer();$a=$this->project($c);$b=$this->project($c);
        $first=$a->plans()->firstOrFail();
        $this->put(route('health.projects.plans.action.update',[$c,$a,$first,'reschedule']),['planned_on'=>'2027-01-03','planned_time'=>'11:00','reason'=>'虚构改期','revision'=>$first->revision_count,'shift_following'=>1])->assertSessionHasNoErrors()->assertRedirect();
        foreach(SmsNotice::whereDate('notice_on','2026-12-30')->where('status','pending')->get() as $n){
            $this->assertCount(1,$n->items);$this->assertSame($b->id,$n->items[0]['project_id']);
        }
        $this->assertSame(2,SmsNotice::whereDate('notice_on','2027-01-02')->where('status','pending')->count());
        $this->put(route('health.customers.status.update',$c),['service_status'=>'deceased','status_on'=>SmsClock::today(),'reason'=>'虚构状态确认','confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(4,SmsNotice::where('status','canceled')->count());
        foreach(SmsNotice::all() as $n)app(SmsDispatcher::class)->dispatch($n->id,true,'尝试拦截测试');
        $this->assertDatabaseCount('health_sms_attempts',0);Http::assertNothingSent();
    }
    public function test_missing_consent_blocks_customer_not_staff_and_time_is_separate(): void
    {
        $c=$this->customer(false);$this->project($c);$this->project($c,'both',null,'11:00');
        $this->assertSame(2,SmsNotice::where('recipient','customer')->where('status','blocked')->count());
        $this->assertSame(2,SmsNotice::where('recipient','staff')->where('status','pending')->count());
    }
    public function test_lianlu_payload_and_report_are_distinct(): void
    {
        $this->live();$c=$this->customer();$p=$this->project($c,'customer');$n=SmsNotice::firstOrFail();
        Http::fake([
            LianluGateway::SEND=>Http::response(['status'=>'00','taskId'=>'fake-task-1','message'=>'success'],200),
            LianluGateway::REPORT=>Http::response(['status'=>'00','data'=>[['phone'=>'13800000001','status'=>'1','respCode'=>'DELIVRD']]],200),
        ]);
        $this->clock('2026-12-30 09:10:00');
        $this->assertSame('平台已受理',app(SmsDispatcher::class)->dispatch($n->id,true,'仅HTTP fake'));
        $this->assertSame('submitted',$n->fresh()->status);
        $this->assertSame('scheduled',$p->plans()->firstOrFail()->status);
        Http::assertSent(function($request){
            if($request->url()!==LianluGateway::SEND)return false;
            $data=$request->data();
            return $data['Type']==='3'&&$data['Version']==='1.2.0'&&$data['PhoneNumberSet']===['13800000001']
                &&$data['TemplateParamSet']===['2026-12-31','1']&&$data['TemplateId']==='test-template'&&strlen($data['TimeStamp'])===13
                &&$data['Signature']===LianluGateway::sign($data,'test-key')&&!array_key_exists('TaskTime',$data)&&!array_key_exists('SessionContext',$data)&&!array_key_exists('key',$data);
        });
        $this->assertSame('已送达',app(SmsDispatcher::class)->pull($n->id));
        $this->assertSame('delivered',$n->fresh()->status);
        app(SmsDispatcher::class)->dispatch($n->id,true,'不得重复');Http::assertSentCount(2);
    }
    public function test_ambiguous_http_does_not_retry_and_mock_switch_does_not_activate_live(): void
    {
        $this->live();SmsSetting::current()->update(['auto_enabled'=>true,'auto_mode'=>'mock']);
        $c=$this->customer();$this->project($c,'customer');$n=SmsNotice::firstOrFail();
        $this->clock('2026-12-30 09:10:00');
        Http::fake([LianluGateway::SEND=>Http::response([],503)]);
        app(SmsDispatcher::class)->automatic();Http::assertNothingSent();
        $this->assertSame('结果待核实',app(SmsDispatcher::class)->dispatch($n->id,true,'仅HTTP fake'));
        $this->assertSame('unknown',$n->fresh()->status);
        app(SmsDispatcher::class)->dispatch($n->id,true,'不得盲目重试');
        $this->assertDatabaseCount('health_sms_attempts',1);Http::assertSentCount(1);
    }
    public function test_definite_rejection_retry_is_controlled_and_stop_cancels_retry(): void
    {
        $this->live();config(['rui_health_sms.retry_codes'=>'FAKE_RETRY']);
        SmsSetting::current()->update(['auto_enabled'=>true,'auto_mode'=>'lianlu','retry_minutes'=>15]);
        $c=$this->customer();$this->project($c,'customer');$n=SmsNotice::firstOrFail();
        Http::fake([LianluGateway::SEND=>Http::response(['status'=>'FAKE_RETRY','message'=>'test reject'],200)]);
        $this->clock('2026-12-30 09:10:00');
        app(SmsDispatcher::class)->automatic();
        $this->assertSame('failed',$n->fresh()->status);$this->assertNotNull($n->fresh()->next_attempt_at);
        $this->clock('2026-12-30 09:20:00');app(SmsDispatcher::class)->automatic();Http::assertSentCount(1);
        $this->put(route('health.customers.status.update',$c),['service_status'=>'deceased','status_on'=>SmsClock::today(),'reason'=>'虚构停止','confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('canceled',$n->fresh()->status);$this->assertNull($n->fresh()->next_attempt_at);
        $this->clock('2026-12-30 09:30:00');app(SmsDispatcher::class)->automatic();
        app(SmsDispatcher::class)->dispatch($n->id,true,'不得重试');
        Http::assertSentCount(1);$this->assertDatabaseCount('health_sms_attempts',1);
    }
    public function test_added_item_after_same_group_simulated_is_not_resubmitted(): void
    {
        $c=$this->customer();$this->project($c,'customer');$n=SmsNotice::firstOrFail();
        $this->clock('2026-12-30 09:10:00');
        $this->assertSame('模拟发送',app(SmsDispatcher::class)->dispatch($n->id,true,'本地模拟'));
        $this->project($c,'customer');
        $n->refresh();$this->assertSame('simulated',$n->status);$this->assertCount(1,$n->items);$this->assertCount(1,$n->extra_items);
        app(SmsDispatcher::class)->dispatch($n->id,true,'禁止重复');
        $this->assertDatabaseCount('health_sms_notices',1);$this->assertDatabaseCount('health_sms_attempts',1);Http::assertNothingSent();
    }
    public function test_signature_is_case_sensitive_sorted_and_excludes_content(): void
    {
        $data=['Type'=>'3','PhoneNumberSet'=>['13800000001'],'TemplateParamSet'=>['2026-12-31','2'],'TimeStamp'=>'1234567890123',
            'Version'=>'1.2.0','MchId'=>'m','AppId'=>'a','SignType'=>'MD5','TemplateId'=>'t','Signature'=>'ignored','TaskTime'=>'','pageNo'=>0];
        $expected=strtoupper(md5('AppId=a&MchId=m&SignType=MD5&TemplateId=t&TimeStamp=1234567890123&Type=3&Version=1.2.0&pageNo=0&key=k'));
        $this->assertSame('3D1CC5ECE30140F908DD196EDE19BF1E',$expected);
        $this->assertSame($expected,LianluGateway::sign($data,'k'));
    }
}
