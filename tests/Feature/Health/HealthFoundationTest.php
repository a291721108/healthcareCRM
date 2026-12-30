<?php
namespace Tests\Feature\Health;

use App\Health\Models\{Customer,Center,Staff,Catalog};
use Database\Seeders\Health\HealthFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = parent::createApplication();
        $app['config']->set([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'rui_health.office_password' => '',
        ]);
        $app['db']->purge('sqlite');
        if (!$app->environment('testing')) {
            throw new \RuntimeException('仅允许在 testing 环境执行该测试。');
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(HealthFoundationSeeder::class);
    }

    private function payload(array $overrides=[]): array
    {
        return array_replace([
            'name'=>'纯虚构测试客户','sex'=>'female','age'=>70,'source'=>'family','deal_status'=>'lead',
            'phone'=>null,'birthday'=>null,'center_id'=>null,'staff_id'=>null,'sms_opt_in'=>0,'note'=>'测试档案',
        ],$overrides);
    }

    private function newCustomer(array $overrides=[]): Customer
    {
        $this->post(route('health.customers.store'),$this->payload($overrides))->assertSessionHasNoErrors()->assertRedirect();
        return Customer::latest('id')->firstOrFail();
    }

    public function test_seeding_is_idempotent_and_uses_the_confirmed_dictionaries(): void
    {
        $this->assertDatabaseCount('centers',37);
        $this->assertSame(23,Catalog::where('kind','test')->count());
        $this->assertDatabaseHas('centers',['name'=>'北京睿尊']);
        $this->assertDatabaseHas('catalogs',['kind'=>'test','name'=>'个体精准免疫功能评估','category'=>'检测']);
        $services=Catalog::where('kind','service')->count();
        $this->seed(HealthFoundationSeeder::class);
        $this->assertDatabaseCount('centers',37);
        $this->assertSame(23,Catalog::where('kind','test')->count());
        $this->assertSame($services,Catalog::where('kind','service')->count());
        $this->assertDatabaseCount('customers',0);
    }

    public function test_create_without_center_then_assign_and_filter(): void
    {
        $customer=$this->newCustomer();
        $this->assertNull($customer->center_id);
        $this->assertNull($customer->staff_id);
        $this->assertSame('active',$customer->service_status);
        $this->assertStringStartsWith('RZ',$customer->code);
        $this->post(route('health.base.store','staff'),['name'=>'虚构顾问','center_id'=>null,'phone'=>null,'enabled'=>1])->assertSessionHasNoErrors()->assertRedirect();
        $staff=Staff::where('name','虚构顾问')->firstOrFail();
        $center=Center::where('name','北京睿尊')->firstOrFail();
        $this->put(route('health.customers.update',$customer),$this->payload([
            'center_id'=>$center->id,'staff_id'=>$staff->id,'deal_status'=>'converted',
            // Malicious extra field must not change service status.
            'service_status'=>'deceased',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $customer->refresh();
        $this->assertSame($center->id,$customer->center_id);
        $this->assertSame($staff->id,$customer->staff_id);
        $this->assertSame('converted',$customer->deal_status);
        $this->assertSame('active',$customer->service_status);
        $this->get(route('health.customers.index',['source'=>'family','center_id'=>$center->id,'staff_id'=>$staff->id]))->assertOk()->assertSee('纯虚构测试客户');
        $this->get(route('health.customers.index',['source'=>'gift']))->assertOk()->assertDontSee('纯虚构测试客户');
        $this->get(route('health.customers.show',$customer))->assertOk()->assertSee('北京睿尊')->assertSee('虚构顾问');
        $this->assertDatabaseHas('operation_logs',['customer_id'=>$customer->id,'action'=>'customer_updated']);
    }

    public function test_confirmed_stop_and_restore_do_not_change_deal_status_or_delete_history(): void
    {
        $customer=$this->newCustomer(['deal_status'=>'converted','phone'=>'10000000001','sms_opt_in'=>1]);
        $this->assertTrue($customer->mayReceiveCustomerSms());
        $this->put(route('health.customers.status.update',$customer),[
            'service_status'=>'deceased','status_on'=>today()->toDateString(),'reason'=>'虚构确认记录',
        ])->assertSessionHasErrors('confirm');
        $this->assertSame('active',$customer->fresh()->service_status);
        $this->put(route('health.customers.status.update',$customer),[
            'service_status'=>'deceased','status_on'=>today()->toDateString(),'deceased_on'=>today()->subDay()->toDateString(),
            'reason'=>'虚构确认记录','confirm'=>1,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $customer->refresh();
        $this->assertSame('deceased',$customer->service_status);
        $this->assertSame('converted',$customer->deal_status);
        $this->assertFalse($customer->mayReceiveCustomerSms());
        $this->assertFalse($customer->sms_opt_in);
        $this->assertDatabaseHas('operation_logs',['customer_id'=>$customer->id,'action'=>'service_status_changed']);
        $this->put(route('health.customers.status.update',$customer),[
            'service_status'=>'active','status_on'=>today()->toDateString(),'reason'=>'人工核实更正虚构状态','confirm'=>1,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $customer->refresh();
        $this->assertSame('active',$customer->service_status);
        $this->assertFalse($customer->mayReceiveCustomerSms());
        $this->assertSame(2,$customer->logs()->where('action','service_status_changed')->count());
    }

    public function test_disabled_center_remains_historical_but_cannot_receive_new_customers(): void
    {
        $center=Center::firstOrFail();
        $c=$this->newCustomer(['center_id'=>$center->id]);
        $this->put(route('health.base.update',['kind'=>'centers','id'=>$center->id]),[
            'name'=>$center->name,'enabled'=>0,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($center->id,$c->fresh()->center_id);
        $this->post(route('health.customers.store'),$this->payload(['center_id'=>$center->id]))->assertSessionHasErrors('center_id');
        $this->put(route('health.customers.update',$c),$this->payload(['center_id'=>$center->id]))->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_sms_consent_requires_contact_and_source_is_validated(): void
    {
        $this->post(route('health.customers.store'),$this->payload(['sms_opt_in'=>1]))->assertSessionHasErrors('phone');
        $this->post(route('health.customers.store'),$this->payload(['source'=>'not-a-source']))->assertSessionHasErrors('source');
        $this->assertDatabaseCount('customers',0);
    }

    public function test_all_first_batch_pages_compile(): void
    {
        $c=$this->newCustomer();
        $this->get(route('health.dashboard'))->assertOk();
        $this->get(route('health.customers.index'))->assertOk();
        $this->get(route('health.customers.create'))->assertOk();
        $this->get(route('health.customers.show',$c))->assertOk();
        $this->get(route('health.customers.edit',$c))->assertOk();
        $this->get(route('health.customers.status.edit',$c))->assertOk();
        foreach(['centers','staff','tests','services'] as $kind){
            $this->get(route('health.base.index',$kind))->assertOk();
            $this->get(route('health.base.create',$kind))->assertOk();
        }
        $this->get(route('health.base.edit',['kind'=>'centers','id'=>Center::firstOrFail()->id]))->assertOk();
        $this->get(route('health.stage','health'))->assertRedirect(route('health.records.index'));
        $this->get(route('health.records.index'))->assertOk();
        $this->get(route('health.stage','plans'))->assertRedirect(route('health.projects.index'));
        $this->get(route('health.projects.index'))->assertOk();
        $this->get(route('health.stage','followups'))->assertRedirect(route('health.followups.index'));
        $this->get(route('health.followups.index'))->assertOk();
        $this->get(route('health.stage','reports'))->assertRedirect(route('health.reports.index'));
        $this->get(route('health.reports.index'))->assertOk();
    }
}
