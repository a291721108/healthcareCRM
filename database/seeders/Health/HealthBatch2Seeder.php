<?php
namespace Database\Seeders\Health;

use App\Health\Models\{Catalog,HealthIndicator};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HealthBatch2Seeder extends Seeder
{
    public function run(): void
    {
        $d=json_decode(file_get_contents(__DIR__.'/batch2_catalogs.json'),true,512,JSON_THROW_ON_ERROR);
        DB::transaction(function()use($d){
            foreach($d['tests'] as [$category,$name,$sample,$period]){
                Catalog::firstOrCreate(['kind'=>'test','name'=>$name],['category'=>'检测','sub_category'=>$category,'sample'=>$sample,'period_label'=>$period,'enabled'=>true]);
            }
            foreach($d['services'] as $s){
                Catalog::firstOrCreate(['kind'=>'service','name'=>$s['name']],[
                    'category'=>$s['category'],'sub_category'=>$s['sub_category']??null,
                    'followup_key'=>$s['followup_key']??null,'enabled'=>$s['enabled']??true,
                ]);
            }
            foreach($d['indicators'] as [$code,$name,$category,$aliases,$unit]){
                HealthIndicator::firstOrCreate(['code'=>$code],[
                    'name'=>$name,'category'=>$category,'aliases'=>$aliases,'suggested_unit'=>$unit,'enabled'=>true,
                ]);
            }
        });
    }
}
