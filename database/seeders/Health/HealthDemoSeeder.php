<?php
namespace Database\Seeders\Health;
use Illuminate\Database\Seeder;
use App\Health\Models\{Customer,Center,Staff};

class HealthDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local','testing'])) {
            throw new \RuntimeException('演示数据仅允许 local/testing 环境。');
        }
        $center=Center::where('name','北京睿尊')->firstOrFail();
        $staff=Staff::firstOrCreate(['name'=>'虚构演示顾问'],['phone'=>null,'center_id'=>null,'note'=>'演示工作人员，未填写真实手机号']);
        $rows=[
            ['DEMO-001','虚构示例客户A','male',68,'self_paid','converted','active',$center->id,$staff->id],
            ['DEMO-002','虚构示例客户B','female',72,'gift','lead','active',null,null],
            ['DEMO-003','虚构示例客户C','female',61,'family','converted','paused',$center->id,$staff->id],
            ['DEMO-004','虚构示例客户D','male',70,'unknown','converted','deceased',$center->id,$staff->id],
        ];
        foreach($rows as [$code,$name,$sex,$age,$source,$deal,$service,$centerId,$staffId]){
            Customer::firstOrCreate(['code'=>$code],[
                'name'=>$name,'sex'=>$sex,'age'=>$age,'source'=>$source,
                'deal_status'=>$deal,'service_status'=>$service,
                'center_id'=>$centerId,'staff_id'=>$staffId,'sms_opt_in'=>false,'phone'=>null,
                'status_on'=>$service==='active'?null:today(),
                'status_reason'=>$service==='active'?null:'仅限虚构状态演示',
                'note'=>'虚构演示资料，不含真实客户数据。',
            ]);
        }
    }
}
