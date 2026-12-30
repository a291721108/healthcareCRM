<?php
namespace Tests\Feature\Health;

use App\Health\Models\{Customer,Catalog,CustomerProject,ServicePlan,HealthRecord};
use Database\Seeders\Health\{HealthFoundationSeeder,HealthBatch2Seeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HealthBatch3Test extends TestCase
{
    use RefreshDatabase;
    public function createApplication()
    {
        $app=parent::createApplication();
        if(!$app->environment('testing'))throw new \RuntimeException('只允许在 testing 环境执行测试');
        $app['config']->set(['database.default'=>'sqlite','database.connections.sqlite.url'=>null,
            'database.connections.sqlite.database'=>':memory:','session.driver'=>'array','cache.default'=>'array','rui_health.office_password'=>'']);
        $app['db']->purge('sqlite');
        return $app;
    }
    protected function setUp(): void
    {
        parent::setUp();$this->seed([HealthFoundationSeeder::class,HealthBatch2Seeder::class]);
    }
    private function day(int $delta=0): string {return today()->addDays($delta)->toDateString();}
    private function customer(): Customer
    {
        return Customer::create(['code'=>'T-'.Str::ulid(),'name'=>'虚构客户','source'=>'unknown','deal_status'=>'converted','service_status'=>'active','sms_opt_in'=>false]);
    }
    private function project(Customer $c,array $overrides=[]): CustomerProject
    {
        $payload=array_replace([
            'catalog_id'=>Catalog::where('kind','service')->where('enabled',true)->firstOrFail()->id,
            'confirmed_on'=>$this->day(-60),'scheme'=>'虚构测试方案（仅用于软件日期测试）','confirmed_scheme'=>1,
            'schedule_mode'=>'fixed','interval_days'=>9,'planned_count'=>3,'first_date'=>$this->day(-30),'first_time'=>'09:00',
        ],$overrides);
        $this->post(route('health.projects.store',$c),$payload)->assertSessionHasNoErrors()->assertRedirect();
        return CustomerProject::where('customer_id',$c->id)->latest('id')->firstOrFail();
    }
    private function dates(CustomerProject $p): array
    {
        return $p->plans()->orderBy('sequence')->get()->map(fn($row)=>$row->planned_on?->toDateString())->all();
    }
    private function updatePlan(Customer $c,CustomerProject $p,ServicePlan $row,string $action,array $data)
    {
        return $this->put(route('health.projects.plans.action.update',[$c,$p,$row,$action]),$data+['revision'=>$row->revision_count,'shift_following'=>0,'confirm'=>1]);
    }
    public function test_parallel_fixed_delay_and_actual_completion(): void
    {
        $c=$this->customer();$a=$this->project($c);$b=$this->project($c,[
            'schedule_mode'=>'custom','interval_days'=>null,'planned_count'=>2,'first_date'=>null,'first_time'=>null,
            'sessions'=>[['date'=>$this->day(-29),'time'=>null],['date'=>$this->day(-11),'time'=>null]],
        ]);
        $this->assertSame([$this->day(-30),$this->day(-21),$this->day(-12)],$this->dates($a));
        $first=$a->plans()->firstOrFail();
        $this->updatePlan($c,$a,$first,'reschedule',['planned_on'=>$this->day(-28),'planned_time'=>'10:00','reason'=>'虚构改期','shift_following'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([$this->day(-28),$this->day(-19),$this->day(-10)],$this->dates($a));
        $this->assertSame([$this->day(-29),$this->day(-11)],$this->dates($b));
        $first->refresh();
        $this->assertSame($this->day(-30),$first->original_planned_on->toDateString());
        $this->updatePlan($c,$a,$first,'complete',['actual_on'=>$this->day(-27),'actual_time'=>'11:00','shift_following'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([$this->day(-28),$this->day(-18),$this->day(-9)],$this->dates($a));
        $this->assertSame($this->day(-27),$first->fresh()->actual_on->toDateString());
        $this->assertSame('completed',$first->fresh()->status);
        $this->assertSame('in_progress',$a->fresh()->status);
        $this->assertSame([$this->day(-29),$this->day(-11)],$this->dates($b));
        $this->updatePlan($c,$a,$first->fresh(),'reschedule',['planned_on'=>$this->day(-26),'reason'=>'已完成不可改预约'])->assertSessionHasErrors('status');
        $this->assertDatabaseHas('health_project_events',['customer_project_id'=>$a->id,'type'=>'rescheduled']);
        $this->assertDatabaseHas('health_project_events',['customer_project_id'=>$a->id,'type'=>'completed_session']);
    }
    public function test_custom_shift_keeps_spacing_and_pending_dates(): void
    {
        $c=$this->customer();
        $p=$this->project($c,['schedule_mode'=>'custom','interval_days'=>null,'planned_count'=>4,'sessions'=>[
            ['date'=>$this->day(-15),'time'=>null],['date'=>$this->day(-8),'time'=>null],['date'=>null,'time'=>null],['date'=>$this->day(2),'time'=>null],
        ]]);
        $first=$p->plans()->firstOrFail();
        $this->updatePlan($c,$p,$first,'complete',['actual_on'=>$this->day(-12),'shift_following'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([$this->day(-15),$this->day(-5),null,$this->day(5)],$this->dates($p));
        $second=$p->plans()->where('sequence',2)->firstOrFail();
        $this->updatePlan($c,$p,$second,'reschedule',['planned_on'=>$this->day(-4),'reason'=>'只改本次','shift_following'=>0])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([$this->day(-15),$this->day(-4),null,$this->day(5)],$this->dates($p));
        $fourth=$p->plans()->where('sequence',4)->firstOrFail();
        $this->updatePlan($c,$p,$fourth,'complete',['actual_on'=>$this->day(),'shift_following'=>0])->assertSessionHasErrors('actual_on');
    }
    public function test_stop_customer_then_explicit_resume_and_no_automatic_reactivation(): void
    {
        $c=$this->customer();$p=$this->project($c,['first_date'=>$this->day(2)]);
        $other=$this->project($c,['first_date'=>$this->day(5)]);
        $this->assertSame(6,ServicePlan::operational()->count());
        $this->put(route('health.customers.status.update',$c),['service_status'=>'deceased','status_on'=>$this->day(),'reason'=>'虚构状态确认','confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('stopped',$p->fresh()->status);
        $this->assertSame('stopped',$other->fresh()->status);
        $this->assertSame(0,ServicePlan::operational()->count());
        $this->assertSame([$this->day(2),$this->day(11),$this->day(20)],$this->dates($p));
        $first=$p->plans()->firstOrFail();
        $this->updatePlan($c,$p,$first,'reschedule',['planned_on'=>$this->day(3),'reason'=>'不应绕过停止'])->assertSessionHasErrors('status');
        $this->put(route('health.customers.status.update',$c),['service_status'=>'active','status_on'=>$this->day(),'reason'=>'虚构纠正','confirm'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0,ServicePlan::operational()->count());
        $slots=[];foreach($p->plans()->orderBy('sequence')->get() as $row)$slots[$row->id]=['date'=>$this->day(3+$row->sequence*9),'time'=>null,'revision'=>$row->revision_count];
        $this->put(route('health.projects.status.update',[$c,$p]),['action'=>'resume','reason'=>'人工核对全部剩余日期','confirm'=>1,'resume_slots'=>$slots])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('pending',$p->fresh()->status);
        $this->assertSame('stopped',$other->fresh()->status);
        $this->assertSame(3,ServicePlan::operational()->count());
    }
    public function test_cancel_and_completed_counts_and_ownership(): void
    {
        $c=$this->customer();$other=$this->customer();$p=$this->project($c,['planned_count'=>2]);
        $first=$p->plans()->firstOrFail();$last=$p->plans()->latest('id')->firstOrFail();
        $this->updatePlan($c,$p,$first,'complete',['actual_on'=>$this->day(-30)])->assertSessionHasNoErrors()->assertRedirect();
        $this->updatePlan($c,$p,$last,'cancel',['reason'=>'虚构取消'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('closed',$p->fresh()->status);
        $this->assertSame(1,$p->plans()->where('status','completed')->count());
        $this->assertSame(1,$p->plans()->where('status','canceled')->count());
        $this->get(route('health.projects.show',[$other,$p]))->assertNotFound();
        $this->updatePlan($other,$p,$first,'correct',['actual_on'=>$this->day(-29),'reason'=>'错误归属'])->assertNotFound();
        $this->updatePlan($c,$p,$first->fresh(),'correct',['actual_on'=>$this->day(-29),'reason'=>'人工核对实际日期'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($this->day(-30),$first->fresh()->planned_on->toDateString());
        $this->assertSame($this->day(-29),$first->fresh()->actual_on->toDateString());
    }
    public function test_pages_render_and_append_pending(): void
    {
        $c=$this->customer();$p=$this->project($c);$row=$p->plans()->firstOrFail();
        foreach([route('health.projects.index'),route('health.projects.customer',$c),route('health.projects.create',$c),
            route('health.projects.show',[$c,$p]),route('health.projects.edit',[$c,$p]),route('health.projects.append',[$c,$p]),
            route('health.projects.status',[$c,$p]),route('health.projects.plans.action',[$c,$p,$row,'reschedule']),
            route('health.projects.plans.action',[$c,$p,$row,'complete']),route('health.appointments.index'),route('health.dashboard')] as $url)
            $this->get($url)->assertOk();
        $this->post(route('health.projects.append.store',[$c,$p]),['reason'=>'人工确认追加','confirm'=>1,'planned_on'=>null])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(4,$p->fresh()->planned_count);
        $this->assertNull($p->plans()->where('sequence',4)->firstOrFail()->planned_on);
    }
}
