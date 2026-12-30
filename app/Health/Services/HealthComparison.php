<?php
namespace App\Health\Services;

use App\Health\Models\{HealthRecord,HealthReportItem};

final class HealthComparison
{
    // Never coerce different units, institutions, report-date bases or reference ranges.
    private function cohort(HealthRecord $r,HealthReportItem $i): ?string
    {
        if(trim((string)$r->institution)==='' || trim($i->unit)==='' || $i->numeric_value===null ||
            ($i->reference_low===null && $i->reference_high===null)) return null;
        return json_encode([$r->institution,$r->dateKind(),$i->reference_low,$i->reference_high,trim((string)$i->reference_text)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    public function build(iterable $records): array
    {
        $rows=[];
        foreach($records as $r){
            foreach($r->items as $i){
                $key=$i->indicator_id.':'.$i->unit_key;
                $rows[$key]??=['indicator'=>$i->indicator,'unit'=>$i->unit,'cells'=>[],'trends'=>[]];
                $rows[$key]['cells'][$r->id]=['item'=>$i,'record'=>$r,'comparison'=>null,'cohort'=>$this->cohort($r,$i)];
            }
        }
        foreach($rows as &$row){
            $previous=null;
            foreach($row['cells'] as &$cell){
                $i=$cell['item'];$r=$cell['record'];
                $cohort=$cell['cohort'];
                $v=HealthDecimal::parse($i->numeric_value);
                if($previous!==null){
                    $prev=$previous['item'];$pr=$previous['record'];
                    if($cohort!==null && $cohort===$previous['cohort'] && $v!==null 
                        && $pr->effectiveDate()!==$r->effectiveDate() && ($pv=HealthDecimal::parse($prev->numeric_value))!==null){
                        $delta=$v-$pv;
                        $cell['comparison']=['text'=>($delta>0?'+':'').HealthDecimal::format($delta),'date'=>$pr->effectiveDate()];
                    }else{$cell['comparison']=['text'=>'不可直接比较','date'=>null];}
                }
                if($cohort!==null && $v!==null){
                    $hash=hash('sha256',$cohort);
                    $row['trends'][$hash]??=['institution'=>$r->institution,'bounds'=>$i->bounds(),'reference_text'=>$i->reference_text,'date_kind'=>$r->dateKind(),'points'=>[]];
                    $row['trends'][$hash]['points'][]=['date'=>$r->effectiveDate(),'label'=>$i->raw_result,'scaled'=>(string)$v];
                }
                $previous=$cell;
            }
            unset($cell);
            // Duplicate dates have ambiguous within-day ordering; suppress their trend.
            $row['trends']=array_values(array_filter($row['trends'],function($trend){
                $dates=array_column($trend['points'],'date');
                return count($dates)>=2 && count(array_unique($dates))===count($dates);
            }));
        }
        unset($row);
        uasort($rows,fn($a,$b)=>[$a['indicator']->code,$a['unit']]<=>[$b['indicator']->code,$b['unit']]);
        return array_values($rows);
    }
}
