<?php
namespace App\Health\Services;
use App\Health\Models\FollowupRule;
use Carbon\CarbonImmutable;

/** Calendar arithmetic only; every interval is provided by an administrator. */
final class FollowupDates
{
    private function date(string $day): CarbonImmutable{return CarbonImmutable::parse($day,config('app.timezone'))->startOfDay();}
    private function add(CarbonImmutable $date,int $n,string $unit): CarbonImmutable
    {
        return match($unit){'week'=>$date->addWeeks($n),'month'=>$date->addMonthsNoOverflow($n),'year'=>$date->addYearsNoOverflow($n),default=>$date->addDays($n)};
    }
    private function base(FollowupRule $rule,string $anchor): CarbonImmutable
    {
        $base=$this->date($anchor)->addDays((int)$rule->delay_days);
        if($rule->pattern==='weekday')$base=$base->addDays(((int)$rule->weekday-$base->dayOfWeekIso+7)%7);
        return $base;
    }
    public function at(FollowupRule $rule,string $anchor,int $occurrence): ?string
    {
        if($occurrence<1||($rule->max_occurrences!==null&&$occurrence>$rule->max_occurrences))return null;
        $base=$this->base($rule,$anchor);
        if($rule->pattern==='offsets'){
            $offset=($rule->offsets??[])[$occurrence-1]??null;
            if(!$offset)return null;
            $date=$this->add($base,(int)$offset['value'],$offset['unit']);
        }else{
            $value=max(1,(int)$rule->interval_value);
            $unit=$rule->pattern==='weekday'?'week':(string)$rule->interval_unit;
            $n=$occurrence-1+($rule->pattern==='interval'&&$rule->after_interval?1:0);
            if($n>100000)return null;
            $date=$this->add($base,$n*$value,$unit);
        }
        $formatted=$date->toDateString();
        if($date->year>2099||($rule->stop_on&&$formatted>$rule->stop_on->toDateString()))return null;
        return $formatted;
    }
    /** Rolling 90-day horizon, plus the nearest future occurrence beyond it if needed. */
    public function future(FollowupRule $rule,string $anchor,string $today): array
    {
        $limit=$this->date($today)->addDays(90)->toDateString();$out=[];
        if($rule->pattern==='offsets'){
            foreach(($rule->offsets??[]) as $index=>$ignored){
                $due=$this->at($rule,$anchor,$index+1);
                // Explicit offsets are finite; retain even those farther than 90 days.
                if($due!==null && $due>=$today)$out[$index+1]=$due;
            }
            return $out;
        }
        $base=$this->base($rule,$anchor);$now=$this->date($today);
        $step=max(1,(int)$rule->interval_value);
        $diffDays=max(0,(int)$base->diffInDays($now,false));
        $diffMonths=max(0,($now->year-$base->year)*12+$now->month-$base->month);
        $unit=$rule->pattern==='weekday'?'week':$rule->interval_unit;
        $offset=match($unit){'year'=>intdiv($diffMonths,12*$step),'month'=>intdiv($diffMonths,$step),'week'=>intdiv($diffDays,7*$step),default=>intdiv($diffDays,$step)};
        $start=max(1,$offset-2);
        for($i=$start;$i<$start+110;$i++){
            $due=$this->at($rule,$anchor,$i);
            if($due===null)break;
            if($due<$today)continue;
            if($due>$limit){if(!$out)$out[$i]=$due;break;}
            $out[$i]=$due;
        }
        return $out;
    }
}
