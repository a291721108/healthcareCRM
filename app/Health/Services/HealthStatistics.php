<?php
namespace App\Health\Services;

use App\Health\Models\{Customer,ServiceRecord,ServicePlan};
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class HealthStatistics
{
    public const VIEWS=['annual'=>'客户年度总览','matrix'=>'客户分项目汇总','center'=>'按中心汇总','detail'=>'出库明细','completed'=>'实际执行明细'];
    public function filters(Request $request): array
    {
        $f=$request->validate([
            'view'=>['nullable',Rule::in(array_keys(self::VIEWS))],
            'year'=>['nullable','integer','between:1900,2099'],'month'=>['nullable','integer','between:1,12'],
            'center_id'=>['nullable','regex:/^(unrecorded|[0-9]+)$/D'],
            'q'=>['nullable','string','max:100'],'catalog_id'=>['nullable','integer','min:1'],
            'type'=>['nullable','string','max:150'],'unit'=>['nullable','string','max:50'],
        ]);
        $f['year']=(int)($f['year']??now('Asia/Shanghai')->year);$f['view']=$f['view']??'annual';
        $f['month']=isset($f['month'])?(int)$f['month']:null;
        return $f;
    }

    public function range(array $f): array
    {
        $s=CarbonImmutable::create($f['year'],$f['month']??1,1,0,0,0,'Asia/Shanghai');
        return [$s->toDateString(),($f['month']?$s->endOfMonth():$s->endOfYear())->toDateString()];
    }

    private function base(array $f,bool $completed=false): Builder
    {
        [$start,$end]=$this->range($f);
        $q=DB::table('service_records as r')->join('customers as c','c.id','=','r.customer_id')
            ->join('customer_projects as p','p.id','=','r.customer_project_id')->join('service_plans as s','s.id','=','r.service_plan_id')
            ->leftJoin('centers as ce','ce.id','=','r.center_id');
        if($completed)$q->where('s.status','completed')->whereBetween('s.actual_on',[$start,$end]);
        else $q->where('r.outbound_status','issued')->whereBetween('r.outbound_on',[$start,$end]);
        if(filled($f['q']??null)){
            $term='%'.trim($f['q']).'%';
            $q->where(fn($q)=>$q->where('c.name','like',$term)->orWhere('c.code','like',$term)->orWhere('c.phone','like',$term));
        }
        if(($f['center_id']??null)==='unrecorded')$q->whereNull('r.center_id');
        elseif(filled($f['center_id']??null))$q->where('r.center_id',$f['center_id']);
        if(filled($f['catalog_id']??null))$q->where('p.catalog_id',$f['catalog_id']);
        // Compare the UTF-8 bytes of type and unit; don't merge unit case or auto-convert.
        if(filled($f['type']??null))$q->whereRaw('HEX('.($completed?'r.actual_service_name':'r.cell_type').') = HEX(?)',[$f['type']]);
        if(filled($f['unit']??null))$q->whereRaw('HEX('.($completed?'r.actual_unit':'r.outbound_unit').') = HEX(?)',[$f['unit']]);
        return $q;
    }

    private function validQuantity(bool $completed=false): string
    {
        $q=$completed?'r.actual_quantity':'r.outbound_quantity';$u=$completed?'r.actual_unit':'r.outbound_unit';
        return "({$q} IS NOT NULL AND {$q} > 0 AND {$u} IS NOT NULL AND TRIM({$u}) <> '')";
    }

    public function totals(array $f): object
    {
        $completed=$f['view']==='completed';$q=$this->base($f,$completed);$valid=$this->validQuantity($completed);
        return $q->selectRaw("COUNT(*) AS total, COUNT(DISTINCT r.customer_id) AS customers, COUNT(DISTINCT r.center_id) AS centers, SUM(CASE WHEN {$valid} THEN 0 ELSE 1 END) AS missing")->first();
    }

    public function annual(array $f): Builder
    {
        return $this->base($f)->select('c.id as customer_id','c.name as customer_name','c.code as customer_code')
            ->selectRaw('COUNT(*) AS total_count')->groupBy('c.id','c.name','c.code')->orderBy('c.id');
    }

    // Page-sized groups only; each customer's months show type-specific counts, never mixed quantities.
    public function decorateAnnual(array $f,iterable $rows): void
    {
        $map=[];foreach($rows as $r){$r->months=[];$map[$r->customer_id]=$r;}
        if(!$map)return;
        $q=$this->base($f)->whereIn('c.id',array_keys($map))
            ->select('c.id as customer_id','r.cell_type')->selectRaw('SUBSTR(r.outbound_on,6,2) AS month, COUNT(*) AS times')
            ->groupBy('c.id','r.cell_type')->groupByRaw('SUBSTR(r.outbound_on,6,2), HEX(r.cell_type)')
            ->orderBy('c.id')->orderByRaw('SUBSTR(r.outbound_on,6,2), HEX(r.cell_type)');
        foreach($q->cursor() as $r)$map[$r->customer_id]->months[(int)$r->month][]=($r->cell_type?:'类型未记录').'×'.$r->times;
    }

    public function annualExport(array $f): \Generator
    {
        $last=0;
        do{
            $rows=$this->annual($f)->where('c.id','>',$last)->limit(200)->get();
            $this->decorateAnnual($f,$rows);
            foreach($rows as $r){$last=$r->customer_id;yield $this->exportRow($f,$r);}
        }while($rows->count()===200);
    }

    public function matrix(array $f): Builder
    {
        $q=$this->base($f);
        $group=['r.center_id','ce.name','p.catalog_id','p.project_name','r.cell_type','r.outbound_unit'];
        $q->select('r.center_id','ce.name as center_name','p.catalog_id','p.project_name','r.cell_type','r.outbound_unit');
        if($f['view']==='matrix'){
            $q->addSelect('c.id as customer_id','c.name as customer_name','c.code as customer_code');
            array_push($group,'c.id','c.name','c.code');
        }
        $valid=$this->validQuantity();
        $q->selectRaw("COUNT(*) AS total_count, SUM(CASE WHEN {$valid} THEN r.outbound_quantity ELSE NULL END) AS total_quantity, SUM(CASE WHEN {$valid} THEN 0 ELSE 1 END) AS missing");
        for($m=1;$m<=12;$m++){
            $month=sprintf('%02d',$m);$test="SUBSTR(r.outbound_on,6,2) = '{$month}'";
            $q->selectRaw("SUM(CASE WHEN {$test} THEN 1 ELSE 0 END) AS m{$month}_count, SUM(CASE WHEN {$test} AND {$valid} THEN r.outbound_quantity ELSE NULL END) AS m{$month}_quantity, SUM(CASE WHEN {$test} AND NOT {$valid} THEN 1 ELSE 0 END) AS m{$month}_missing");
        }
        $q->groupBy(...$group)->groupByRaw('HEX(r.cell_type), HEX(r.outbound_unit), HEX(p.project_name)');
        if($f['view']==='matrix')$q->orderBy('c.name')->orderBy('c.id');
        return $q->orderBy('ce.name')->orderBy('r.center_id')->orderBy('p.project_name')->orderBy('p.catalog_id')
            ->orderByRaw('HEX(p.project_name), HEX(r.cell_type), HEX(r.outbound_unit)');
    }

    public function detail(array $f): Builder
    {
        $completed=$f['view']==='completed';
        return $this->base($f,$completed)->select('r.*','ce.name as center_name','c.name as customer_name','c.code as customer_code',
            'c.sex as customer_sex','c.service_status as customer_status','p.project_name','p.catalog_id','s.sequence','s.actual_on','s.actual_time','s.status as plan_status')
            ->orderByDesc($completed?'s.actual_on':'r.outbound_on')->orderByDesc('r.id');
    }

    public function query(array $f): Builder
    {
        return match($f['view']){'annual'=>$this->annual($f),'matrix','center'=>$this->matrix($f),default=>$this->detail($f)};
    }

    public function months(array $f): array{return $f['month']?[$f['month']]:range(1,12);}
    /** Keep exact MySQL decimal strings, display no fabricated zero for missing quantities. */
    public function quantity(mixed $n): ?string
    {
        if($n===null)return null;
        $s=is_float($n)?number_format($n,8,'.',''):(string)$n;
        return str_contains($s,'.')?rtrim(rtrim($s,'0'),'.'):$s;
    }
    private function exportQuantity(mixed $n): ?WorkbookDecimal
    {
        $value=$this->quantity($n);return $value===null?null:new WorkbookDecimal($value);
    }
    public function headers(array $f): array
    {
        if($f['view']==='annual')return ['客户编号','客户姓名',...array_map(fn($m)=>$m.'月（类型×次数）',$this->months($f)),'合计出库次数'];
        if(in_array($f['view'],['matrix','center'],true)){
            $h=$f['view']==='matrix'?['客户编号','客户姓名']:[];
            array_push($h,'记录中心','项目','细胞类型','数量单位');
            foreach($this->months($f) as $m)array_push($h,$m.'月出库次数',$m.'月已知数量',$m.'月数量待核对次数');
            array_push($h,'合计出库次数','合计已知数量','数量待核对次数');return $h;
        }
        if($f['view']==='completed')return ['客户编号','客户姓名','性别','记录中心','当前服务状态','项目','疗程序号','实际服务日期','实际服务时间','实际服务项目','实际数量','实际单位','回输方式','回输地址','出库状态','实际备注'];
        return ['客户编号','客户姓名','性别','记录中心','当前服务状态','项目','疗程序号','出库日期','取细胞时间','细胞类型','出库数量','数量单位','标本来源','细胞方案','出库备注','回输/执行状态','实际日期','实际时间','回输方式','回输地址'];
    }
    public function exportRow(array $f,object $r): array
    {
        if($f['view']==='annual')return [$r->customer_code,$r->customer_name,...array_map(fn($m)=>implode('；',$r->months[$m]??[]),$this->months($f)),(int)$r->total_count];
        if(in_array($f['view'],['matrix','center'],true)){
            $row=$f['view']==='matrix'?[$r->customer_code,$r->customer_name]:[];
            array_push($row,$r->center_name??'未记录',$r->project_name,$r->cell_type??'未记录',$r->outbound_unit??'未记录');
            foreach($this->months($f) as $month){
                $m='m'.sprintf('%02d',$month);
                array_push($row,(int)$r->{$m.'_count'},$this->exportQuantity($r->{$m.'_quantity'}),(int)$r->{$m.'_missing'});
            }
            array_push($row,(int)$r->total_count,$this->exportQuantity($r->total_quantity),(int)$r->missing);return $row;
        }
        $row=[$r->customer_code,$r->customer_name,Customer::SEXES[$r->customer_sex]??'未填写',$r->center_name??'未记录',
            Customer::SERVICES[$r->customer_status]??$r->customer_status,$r->project_name,(int)$r->sequence];
        if($f['view']==='completed')return [...$row,$r->actual_on,$r->actual_time,$r->actual_service_name,$this->exportQuantity($r->actual_quantity),$r->actual_unit,
            $r->infusion_method,$r->location,ServiceRecord::OUTBOUND[$r->outbound_status]??$r->outbound_status,$r->actual_note];
        return [...$row,$r->outbound_on,$r->pickup_time,$r->cell_type,$this->exportQuantity($r->outbound_quantity),$r->outbound_unit,$r->sample_source,$r->cell_scheme,$r->outbound_note,
            ServicePlan::STATUSES[$r->plan_status]??$r->plan_status,$r->actual_on,$r->actual_time,$r->infusion_method,$r->location];
    }
}
