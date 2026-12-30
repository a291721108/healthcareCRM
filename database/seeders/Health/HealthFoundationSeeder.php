<?php
namespace Database\Seeders\Health;
use Illuminate\Database\Seeder;
use App\Health\Models\{Center,Catalog};

class HealthFoundationSeeder extends Seeder
{
    public function run(): void
    {
        $data=json_decode(file_get_contents(__DIR__.'/dictionaries.json'),true,512,JSON_THROW_ON_ERROR);
        foreach ($data['centers'] as $name) {
            Center::firstOrCreate(['name'=>$name],['enabled'=>true]);
        }
        foreach ($data['tests'] as [$category,$name,$sample,$period]) {
            Catalog::firstOrCreate(['kind'=>'test','name'=>$name],[
                'category'=>'检测','sub_category'=>$category,'sample'=>$sample,'period_label'=>$period,'enabled'=>true,
            ]);
        }
        foreach ($data['services'] as $s) {
            Catalog::firstOrCreate(['kind'=>'service','name'=>$s['name']],[
                'category'=>$s['category'],'followup_key'=>$s['followup_key'],'enabled'=>true,
            ]);
        }
    }
}
