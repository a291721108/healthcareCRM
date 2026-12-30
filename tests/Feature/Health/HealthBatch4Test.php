<?php
namespace Tests\Feature\Health;
use App\Health\Models\{Customer,Catalog,CustomerProject,ServiceRecord,Followup,FollowupRule};
use App\Health\Services\{FollowupEngine,FollowupDates};
use Database\Seeders\Health\{HealthFoundationSeeder,HealthBatch2Seeder,HealthBatch4Seeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HealthBatch4Test extends TestCase
{
    use RefreshDatabase;
    public function createApplication()
    {
        $app=parent::createApplication();
        if(!$app->environment('testing'))throw new \RuntimeException('只允许在 testing 环境执行测试');
        $app['config']->set(['database.default'=>'sqlite','database.connections.sqlite.url'=>null,
            'database.connections.sqlite.database'=>':memory:','session.driver'=>'array','cache.default'=>'array','rui_health.office_password'=>'']);
        $app['db']->purge('sqlite');return $app;
    }
    protected function setUp(): void
    {
        parent::setUp();$this->seed([HealthFoundationSeeder::class,HealthBatch2Seeder::class,HealthBatch4Seeder::class]);
    }
    private function day(int $days=0): string{return today()->addDays($days)->toDateString();}
    private function customer(string $deal='converted'): Customer
    {
        return Customer::create(['code'=>'T-'.Str::ulid(),'name'=>'虚构测试客户','source'=>'unknown','deal_status'=>$deal,'service_status'=>'active','sms_opt_in'=>false]);
    }
    private function project(Customer $c): CustomerProject
    {
        $id=Catalog::where('kind','service')->where('category','细胞治疗')->where('enabled',true)->firstOrFail()->id;
        $this->post(route('health.projects.store',$c),['catalog_id'=>$id,'confirmed_on'=>$this->day(-5),'scheme'=>'虚构软件测试方案','confirmed_scheme'=>1,
            'schedule_mode'=>'fixed','interval_days'=>9,'planned_count'=>2,'first_date'=>$this->day(-1),'first_time'=>'10:00'])->assertSessionHasNoErrors()->assertRedirect();
        return CustomerProject::where('customer_id',$c->id)->firstOrFail();
    }
    public function test_outbound_is_not_completion_and_followups_use_actual_date(): void
    {
        $c=$this->customer();$p=$this->project($c);$row=$p->plans()->orderBy('sequence')->firstOrFail();
        $args=[$c,$p,$row];
        $this->put(route('health.executions.outbound',$args),['outbound_status'=>'issued','outbound_on'=>$this->day(),'cell_type'=>'虚构记录','outbound_quantity'=>'1','outbound_unit'=>'袋','reason'=>'软件测试','confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('scheduled',$row->fresh()->status);
        $this->assertDatabaseHas('service_records',['service_plan_id'=>$row->id,'outbound_status'=>'issued']);
        $this->assertDatabaseCount('followups',0);
        $this->put(route('health.executions.complete',$args),['actual_on'=>$this->day(),'actual_service_name'=>'虚构记录','actual_quantity'=>'1','actual_unit'=>'袋','shift_following'=>1,'revision'=>$row->revision_count,'confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('completed',$row->fresh()->status);
        $this->assertSame($this->day(9),$p->plans()->where('sequence',2)->firstOrFail()->planned_on->toDateString());
        $tasks=Followup::operational()->where('customer_id',$c->id)->orderBy('due_on')->get();
        $this->assertSame([$this->day(1),$this->day(5),$this->day(30)],$tasks->map(fn($t)=>$t->due_on->toDateString())->all());
        $this->assertSame(['staff'],$tasks->pluck('target')->unique()->values()->all());
        app(FollowupEngine::class)->syncAll();$this->assertDatabaseCount('followups',3);
        foreach([route('health.executions.index'),route('health.executions.show',$args),route('health.followups.customer',$c),route('health.followups.show',[$c,$tasks->first()])] as $url)$this->get($url)->assertOk();
        $this->put(route('health.customers.status.update',$c),['service_status'=>'deceased','status_on'=>$this->day(),'reason'=>'测试状态','confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($c->fresh()->followup_hold);$this->assertSame(0,Followup::operational()->count());
        $this->assertSame(3,Followup::where('status','canceled')->count());
        $this->put(route('health.customers.status.update',$c),['service_status'=>'active','status_on'=>$this->day(),'reason'=>'测试恢复','confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($c->fresh()->followup_hold);$this->assertSame(0,Followup::operational()->count());
        $this->post(route('health.followups.resume',$c),['reason'=>'核对后测试恢复','confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($c->fresh()->followup_hold);
        $this->assertSame(0,Followup::operational()->count(),'项目仍为停止状态，不能自动恢复');
    }
    public function test_manual_communication_and_next_task_are_separate(): void
    {
        $c=$this->customer();
        $this->post(route('health.followups.store',$c),['title'=>'虚构沟通','due_on'=>$this->day(),'target'=>'both','reason'=>'测试追加'])->assertSessionHasNoErrors()->assertRedirect();
        $task=Followup::firstOrFail();$key=Str::uuid()->toString();
        $payload=['request_key'=>$key,'communicated_on'=>$this->day(),'method'=>'phone','outcome'=>'虚构沟通记录','next_on'=>$this->day(2),'completed'=>1];
        $this->post(route('health.followups.log',[$c,$task]),$payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('health.followups.log',[$c,$task]),$payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('followup_records',1);
        $this->assertDatabaseCount('followups',2);
        $this->assertSame('completed',$task->fresh()->status);
        $this->assertSame($this->day(2),Followup::operational()->firstOrFail()->due_on->toDateString());
    }
    public function test_seed_templates_and_rebuild_preview(): void
    {
        $this->assertSame(20,FollowupRule::count());$this->assertSame(4,FollowupRule::where('enabled',true)->count());
        $c=$this->customer();
        $this->post(route('health.rules.store'),['name'=>'虚构日期规则','trigger'=>'customer_created','deal_condition'=>'any','pattern'=>'offsets','offset_text'=>'0天,2天','target'=>'staff','enabled'=>1,'review_confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $r=FollowupRule::where('name','虚构日期规则')->firstOrFail();
        $this->assertTrue($r->pending_rebuild);
        foreach([route('health.rules.index'),route('health.rules.create'),route('health.rules.edit',$r),route('health.rules.preview',$r)] as $url)$this->get($url)->assertOk();
        $this->assertDatabaseCount('followups',0);
        $this->post(route('health.rules.rebuild',$r),['revision'=>$r->revision,'confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($r->fresh()->pending_rebuild);
        $this->assertSame(2,Followup::operational()->where('customer_id',$c->id)->count());
    }
    public function test_calendar_offsets_and_weekday(): void
    {
        $engine=app(FollowupDates::class);
        $r=new FollowupRule(['pattern'=>'offsets','delay_days'=>0,'offsets'=>[['value'=>1,'unit'=>'month'],['value'=>2,'unit'=>'month']]]);
        $this->assertSame('2026-02-28',$engine->at($r,'2026-01-31',1));
        $this->assertSame('2026-03-31',$engine->at($r,'2026-01-31',2));
        $r=new FollowupRule(['pattern'=>'weekday','weekday'=>5,'delay_days'=>0,'interval_value'=>1,'max_occurrences'=>2]);
        $this->assertSame('2027-01-01',$engine->at($r,'2026-12-30',1));
        $this->assertSame('2027-01-08',$engine->at($r,'2026-12-30',2));
        $this->assertNull($engine->at($r,'2026-12-30',3));
    }
}
