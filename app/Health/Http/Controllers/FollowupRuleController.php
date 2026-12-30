<?php
namespace App\Health\Http\Controllers;
use App\Health\Models\{FollowupRule,Customer,Catalog,HealthRecord};
use App\Health\Services\{FollowupEngine,Audit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule,ValidationException};
class FollowupRuleController
{
    public function index(Request $request)
    {
        $filter=$request->validate(['q'=>['nullable','string','max:100'],'enabled'=>['nullable',Rule::in(['0','1'])]]);
        $query=FollowupRule::with('catalog')->withCount(['tasks as pending_count'=>fn($q)=>$q->where('status','pending')]);
        if(filled($filter['q']??null))$query->where('name','like','%'.$filter['q'].'%');
        if(isset($filter['enabled']))$query->where('enabled',(int)$filter['enabled']);
        $rules=$query->orderByDesc('enabled')->orderBy('id')->paginate(20)->withQueryString();
        return view('rui-health.rules.index',compact('rules','filter'));
    }
    public function create(){return $this->form(new FollowupRule(['trigger'=>'customer_created','pattern'=>'offsets','deal_condition'=>'converted','target'=>'staff','enabled'=>false]));}
    public function edit(FollowupRule $rule){return $this->form($rule);}
    private function form(FollowupRule $rule)
    {
        $catalogs=Catalog::orderBy('category')->orderBy('name')->get();
        return view('rui-health.rules.form',compact('rule','catalogs'));
    }
    public function store(Request $request)
    {
        $data=$this->validated($request);
        $rule=DB::transaction(function()use($data){
            $r=FollowupRule::create($data+['code'=>'RULE-'.Str::ulid(),'revision'=>1,'pending_rebuild'=>(bool)$data['enabled']]);
            Audit::add(null,'followup_rule_created',['rule_id'=>$r->id]);return $r;
        });
        return redirect()->route('health.rules.preview',$rule)->with('success','规则已保存；请预览并确认重算。');
    }
    public function update(Request $request,FollowupRule $rule)
    {
        $data=$this->validated($request,$rule);
        DB::transaction(function()use($request,$rule,$data){
            $r=FollowupRule::lockForUpdate()->findOrFail($rule->id);
            if((int)$request->input('revision')!==$r->revision)throw ValidationException::withMessages(['revision'=>'规则已变化，请刷新。']);
            $r->update($data+['revision'=>$r->revision+1,'pending_rebuild'=>true]);
            Audit::add(null,'followup_rule_updated',['rule_id'=>$r->id,'revision'=>$r->revision]);
        });
        app(\App\Health\Services\Sms\SmsPlanner::class)->syncAll();
        return redirect()->route('health.rules.preview',$rule)->with('success','已保存新规则，相关旧待办已冻结，需人工确认重算。');
    }
    public function preview(FollowupRule $rule,FollowupEngine $engine)
    {
        $preview=$engine->preview($rule);
        return view('rui-health.rules.preview',compact('rule','preview'));
    }
    public function rebuild(Request $request,FollowupRule $rule,FollowupEngine $engine)
    {
        $data=$request->validate(['revision'=>['required','integer'],'confirm'=>['accepted']]);
        if((int)$data['revision']!==$rule->revision)throw ValidationException::withMessages(['revision'=>'规则已更新，请重新预览。']);
        $counts=$engine->rebuild($rule,(int)$data['revision']);
        return redirect()->route('health.rules.index')->with('success','重算完成：新增 '.$counts['create'].'、更新 '.$counts['update'].'、取消 '.$counts['cancel'].'；仅重算待办，未发送短信。');
    }
    private function validated(Request $request,?FollowupRule $rule=null): array
    {
        $data=$request->validate([
            'name'=>['required','string','max:150'],'trigger'=>['required',Rule::in(array_keys(FollowupRule::TRIGGERS))],
            'category'=>['nullable',Rule::in(Catalog::CATEGORIES)],'catalog_id'=>['nullable','integer','exists:catalogs,id'],
            'customer_source'=>['nullable',Rule::in(array_keys(Customer::SOURCES))],'deal_condition'=>['required',Rule::in(array_keys(FollowupRule::DEALS))],
            'result_label'=>['nullable',Rule::in(array_keys(HealthRecord::LABELS))],'result_tag'=>['nullable','string','max:100'],
            'pattern'=>['required',Rule::in(array_keys(FollowupRule::PATTERNS))],'offset_text'=>['nullable','string','max:500'],
            'delay_days'=>['nullable','integer','between:0,3650'],'interval_value'=>['nullable','integer','between:1,3650'],
            'interval_unit'=>['nullable',Rule::in(array_keys(FollowupRule::UNITS))],'after_interval'=>['nullable','boolean'],
            'weekday'=>['nullable','integer','between:1,7'],'max_occurrences'=>['nullable','integer','between:1,10000'],
            'stop_on'=>['nullable','date_format:Y-m-d','before_or_equal:2099-12-31'],'stop_on_project_end'=>['nullable','boolean'],
            'target'=>['required',Rule::in(array_keys(FollowupRule::TARGETS))],'send_time'=>['nullable','date_format:H:i'],
            'note'=>['nullable','string','max:5000'],'enabled'=>['required','boolean'],
        ]);
        foreach(['category','catalog_id','customer_source','result_label','result_tag','max_occurrences','stop_on','send_time','note'] as $key)$data[$key]=$data[$key]??null;
        $data['delay_days']=(int)($data['delay_days']??0);$data['after_interval']=(bool)($data['after_interval']??false);
        $data['stop_on_project_end']=(bool)($data['stop_on_project_end']??false);
        if($data['trigger']==='customer_created'){
            $data['category']=$data['catalog_id']=null;$data['stop_on_project_end']=false;
        }
        if($data['trigger']!=='report_date')$data['result_label']=$data['result_tag']=null;
        if($data['trigger']==='report_date'){
            $data['stop_on_project_end']=false;
            if($data['catalog_id']&&!Catalog::whereKey($data['catalog_id'])->where('kind','test')->exists())throw ValidationException::withMessages(['catalog_id'=>'检测报告规则只能关联检测项目。']);
        }
        if($data['enabled']){
            $request->validate(['review_confirm'=>['accepted']],['review_confirm.accepted'=>'请人工确认适用范围、触发条件、日期和停止条件。']);
            if($rule?->exclusive_group&&FollowupRule::where('exclusive_group',$rule->exclusive_group)->where('enabled',true)->where('id','!=',$rule->id)->exists())
                throw ValidationException::withMessages(['enabled'=>'同组已存在启用的互斥规则，请先停用旧规则。']);
        }
        $data['offsets']=null;
        if($data['pattern']==='offsets'){
            $text=trim((string)($data['offset_text']??''));$rows=[];
            foreach(preg_split('/[，,、;；\s]+/u',$text,-1,PREG_SPLIT_NO_EMPTY) as $entry){
                if(!preg_match('/^(\d{1,4})(天|周|月|年)?$/u',$entry,$m))throw ValidationException::withMessages(['offset_text'=>'按 1天,5天,1月 的格式输入。']);
                $unit=['天'=>'day','周'=>'week','月'=>'month','年'=>'year'][$m[2]??'天'];$value=(int)$m[1];
                if($value>['day'=>3650,'week'=>520,'month'=>120,'year'=>10][$unit])throw ValidationException::withMessages(['offset_text'=>'单个偏移最多十年。']);
                $rows[$unit.':'.$value]=['value'=>$value,'unit'=>$unit];
            }
            if(count($rows)>32||($data['enabled']&&!$rows))throw ValidationException::withMessages(['offset_text'=>'启用时至少录入一个有效偏移，最多32个。']);
            $data['offsets']=array_values($rows);$data['interval_value']=$data['interval_unit']=$data['weekday']=null;$data['after_interval']=false;
        }else{
            if(empty($data['interval_value']))throw ValidationException::withMessages(['interval_value'=>'请填写重复间隔。']);
            if($data['pattern']==='weekday'){
                if(empty($data['weekday']))throw ValidationException::withMessages(['weekday'=>'请选择星期。']);
                $data['interval_unit']='week';$data['after_interval']=false;
            }else{
                if(empty($data['interval_unit']))throw ValidationException::withMessages(['interval_unit'=>'请填写间隔单位。']);
                $data['weekday']=null;
            }
            if($data['interval_value']>['day'=>3650,'week'=>520,'month'=>120,'year'=>10][$data['interval_unit']])throw ValidationException::withMessages(['interval_value'=>'单次间隔最多十年。']);
        }
        unset($data['offset_text']);
        return $data;
    }
}
