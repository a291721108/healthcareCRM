<?php
namespace Database\Seeders\Health;
use App\Health\Models\{Catalog,FollowupRule};
use Illuminate\Database\Seeder;
class HealthBatch4Seeder extends Seeder
{
    public function run(): void
    {
        $offset=fn(...$days)=>array_map(fn($d)=>['value'=>$d,'unit'=>'day'],$days);
        $catalog=function(string $name,string $kind='service'){return Catalog::where('kind',$kind)->where('name',$name)->value('id');};
        $base=['deal_condition'=>'converted','pattern'=>'offsets','target'=>'staff','delay_days'=>0,'enabled'=>false,'revision'=>1,'pending_rebuild'=>false];
        $rows=[
            ['code'=>'WORD_LEAD_FRI','name'=>'未成交 · 每周五','trigger'=>'customer_created','deal_condition'=>'lead','pattern'=>'weekday','weekday'=>5,'interval_value'=>1,'interval_unit'=>'week','enabled'=>true,'exclusive_group'=>'lead','note'=>'Word：未成交期间每周五，成交即停止。'],
            ['code'=>'WORD_CELL_1530','name'=>'细胞类 · 实际完成后1/5/30天','trigger'=>'session_completed','category'=>'细胞治疗','offsets'=>$offset(1,5,30),'enabled'=>true,'exclusive_group'=>'cell','note'=>'Word：以单次实际完成为起算；不自动制定治疗周期。'],
            ['code'=>'WORD_GENE_2','name'=>'基因枪 · 服务结束后第2天','trigger'=>'project_completed','catalog_name'=>'基因枪','offsets'=>$offset(2),'enabled'=>true,'exclusive_group'=>null,'note'=>'Word：默认整个已确认项目完成后第2天。'],
            ['code'=>'WORD_NOSE_WEEK','name'=>'鼻炎 · 购买后每周','trigger'=>'project_purchase','catalog_name'=>'鼻炎','pattern'=>'interval','interval_value'=>1,'interval_unit'=>'week','after_interval'=>true,'exclusive_group'=>'nose','note'=>'Word：每周一次；停止条件待确认，暂不启用。'],
            ['code'=>'WORD_EYE_WEEK','name'=>'眼健康 · 购买后每周','trigger'=>'project_purchase','catalog_name'=>'眼健康','pattern'=>'interval','interval_value'=>1,'interval_unit'=>'week','after_interval'=>true,'note'=>'Word：停止条件待确认。'],
            ['code'=>'WORD_LUNG_WEEK','name'=>'肺健康 · 购买后每周','trigger'=>'project_purchase','catalog_name'=>'肺健康','pattern'=>'interval','interval_value'=>1,'interval_unit'=>'week','after_interval'=>true,'note'=>'Word：停止条件待确认。'],
            ['code'=>'WORD_BRAIN_MONTH','name'=>'脑健康 · 购买后每月','trigger'=>'project_purchase','catalog_name'=>'脑健康','pattern'=>'interval','interval_value'=>1,'interval_unit'=>'month','after_interval'=>true,'note'=>'Word：停止条件待确认。'],
            ['code'=>'WORD_METH_LOW','name'=>'甲基化 · 30分以下（待确认）','trigger'=>'report_date','catalog_name'=>'Ct-DNA甲基化基因检测（男8种、女10种）','catalog_kind'=>'test','result_tag'=>'甲基化-30分以下（人工确认）','pattern'=>'interval','interval_value'=>1,'interval_unit'=>'year','after_interval'=>true,'note'=>'Word：每年，起算及边界须确认；仅按人工标签，不计算分值。'],
            ['code'=>'WORD_METH_MID','name'=>'甲基化 · 30至60分（待确认）','trigger'=>'report_date','catalog_name'=>'Ct-DNA甲基化基因检测（男8种、女10种）','catalog_kind'=>'test','result_tag'=>'甲基化-30至60分（人工确认）','pattern'=>'interval','interval_value'=>6,'interval_unit'=>'month','after_interval'=>true,'note'=>'Word：每半年，起算及边界须确认；仅按人工标签。'],
            ['code'=>'WORD_METH_HIGH','name'=>'甲基化 · 60分以上（待确认）','trigger'=>'report_date','catalog_name'=>'Ct-DNA甲基化基因检测（男8种、女10种）','catalog_kind'=>'test','result_tag'=>'甲基化-60分以上（人工确认）','offsets'=>[],'note'=>'Word：“每季度以上”含义不明确，必须先填写实际周期，不预设。'],
            ['code'=>'WORD_GUT_MONTH3','name'=>'肠道菌群移植 · 结束后前三个月','trigger'=>'project_completed','catalog_name'=>'肠道菌群移植','pattern'=>'interval','interval_value'=>1,'interval_unit'=>'month','after_interval'=>true,'max_occurrences'=>3,'enabled'=>true,'note'=>'Word：服务结束后3个月内每月一次。'],
            ['code'=>'PDF_LEAD_37','name'=>'PDF候选 · 未成交3天/1周','trigger'=>'customer_created','deal_condition'=>'lead','offsets'=>$offset(3,7),'exclusive_group'=>'lead','note'=>'与Word每周五冲突，待确认。'],
            ['code'=>'PDF_CELL_137M','name'=>'PDF候选 · 细胞类1/3/7天及1个月','trigger'=>'session_completed','category'=>'细胞治疗','offsets'=>[...$offset(1,3,7),['value'=>1,'unit'=>'month']],'exclusive_group'=>'cell','note'=>'与Word 1/5/30天冲突，待确认。'],
            ['code'=>'PDF_NOSE_7','name'=>'PDF候选 · 鼻炎1周','trigger'=>'session_completed','catalog_name'=>'鼻炎','offsets'=>$offset(7),'exclusive_group'=>'nose','note'=>'起算和是否重复，以及与Word关系待确认。'],
            ['code'=>'PDF_DRYEYE_3','name'=>'PDF候选 · 干眼3天','trigger'=>'session_completed','catalog_name'=>'干眼','offsets'=>$offset(3),'note'=>'项目及起算条件待确认。'],
            ['code'=>'PDF_KNEE_1','name'=>'PDF候选 · 膝盖次日','trigger'=>'session_completed','catalog_name'=>'膝盖','offsets'=>$offset(1),'note'=>'项目及起算条件待确认。'],
            ['code'=>'PDF_STEM_3M','name'=>'PDF候选 · 干细胞输注3个月','trigger'=>'project_completed','catalog_name'=>'干细胞输注','offsets'=>[['value'=>3,'unit'=>'month']],'note'=>'与细胞总类的关系待确认。'],
            ['code'=>'PDF_ALLERGY_5','name'=>'PDF候选 · 过敏性鼻炎5天','trigger'=>'session_completed','catalog_name'=>'过敏性鼻炎','offsets'=>$offset(5),'note'=>'项目及起算条件待确认。'],
            ['code'=>'PDF_PAN_NORMAL','name'=>'PDF候选 · 泛癌报告正常每年','trigger'=>'report_date','catalog_name'=>'泛癌早筛','catalog_kind'=>'test','result_label'=>'normal','pattern'=>'interval','interval_value'=>1,'interval_unit'=>'year','after_interval'=>true,'note'=>'仅按报告人工结果分类，待确认。'],
            ['code'=>'PDF_PAN_ABNORMAL','name'=>'PDF候选 · 泛癌报告异常半年','trigger'=>'report_date','catalog_name'=>'泛癌早筛','catalog_kind'=>'test','result_label'=>'abnormal','pattern'=>'interval','interval_value'=>6,'interval_unit'=>'month','after_interval'=>true,'note'=>'仅按报告人工结果分类，待确认。'],
        ];
        foreach($rows as $row){
            if(isset($row['catalog_name'])){
                $id=$catalog($row['catalog_name'],$row['catalog_kind']??'service');
                if(!$id){$this->command?->warn('未找到项目，暂不导入规则：'.$row['name']);continue;}
                $row['catalog_id']=$id;unset($row['catalog_name'],$row['catalog_kind']);
            }
            $code=$row['code'];unset($row['code']);
            $data=array_replace($base,$row);
            // Do not enable a second mutually exclusive candidate on re-seeding.
            if(!empty($data['enabled'])&&!empty($data['exclusive_group'])&&FollowupRule::where('exclusive_group',$data['exclusive_group'])->where('enabled',true)->exists())$data['enabled']=false;
            FollowupRule::firstOrCreate(['code'=>$code],$data);
        }
    }
}
