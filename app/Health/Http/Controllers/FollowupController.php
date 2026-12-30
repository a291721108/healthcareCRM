<?php
namespace App\Health\Http\Controllers;
use App\Health\Models\{Customer,CustomerProject,Followup,FollowupRule,FollowupRecord,Staff,Center};
use App\Health\Services\{FollowupEngine,Audit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule,ValidationException};

class FollowupController
{
    public function index(Request $request){return $this->listing($request,null);}
    public function customerIndex(Request $request,Customer $customer){return $this->listing($request,$customer);}
    private function listing(Request $request,?Customer $customer)
    {
        $filter=$request->validate(['scope'=>['nullable',Rule::in(['today','future','overdue','pending','completed','canceled','all'])],'q'=>['nullable','string','max:100'],'center_id'=>['nullable','integer','exists:centers,id']]);
        $scope=$filter['scope']??($customer?'all':'today');$today=today()->toDateString();
        $base=Followup::operational()->when($customer,fn($q)=>$q->where('customer_id',$customer->id));
        $counts=['today'=>(clone $base)->whereDate('due_on',$today)->count(),'future'=>(clone $base)->whereDate('due_on','>',$today)->count(),'overdue'=>(clone $base)->whereDate('due_on','<',$today)->count()];
        $q=in_array($scope,['today','future','overdue','pending'])?Followup::operational():Followup::query();
        $q->with(['customer.center','project','staff','rule']);
        if($customer)$q->where('customer_id',$customer->id);
        match($scope){'today'=>$q->whereDate('due_on',$today),'future'=>$q->whereDate('due_on','>',$today),'overdue'=>$q->whereDate('due_on','<',$today),'completed'=>$q->where('status','completed'),'canceled'=>$q->where('status','canceled'),default=>null};
        if(filled($filter['q']??null)){$term='%'.$filter['q'].'%';$q->where(fn($s)=>$s->where('title','like',$term)->orWhereHas('customer',fn($c)=>$c->where('name','like',$term))->orWhereHas('project',fn($p)=>$p->where('project_name','like',$term)));}
        if(isset($filter['center_id']))$q->whereHas('customer',fn($c)=>$c->where('center_id',$filter['center_id']));
        $tasks=$q->orderBy('due_on')->orderByDesc('id')->paginate(20)->withQueryString();$centers=Center::orderBy('name')->get();
        return view('rui-health.followups.index',compact('tasks','customer','scope','counts','filter','centers'));
    }
    public function sync(FollowupEngine $engine)
    {
        $n=$engine->syncAll();return redirect()->route('health.followups.index',['scope'=>'pending'])->with('success','同步完成：新增 '.$n['create'].'、更新 '.$n['update'].'、取消 '.$n['cancel'].'；未发送短信。');
    }
    public function create(Customer $customer,FollowupEngine $engine)
    {
        abort_unless($engine->customerAllowed($customer),403,'客户随访已冻结，请核对后恢复。');
        $task=new Followup(['due_on'=>today(),'staff_id'=>$customer->staff_id,'target'=>'staff']);
        return $this->form($customer,$task);
    }
    public function edit(Customer $customer,Followup $task)
    {
        $this->owned($customer,$task);abort_unless(Followup::operational()->whereKey($task->id)->exists(),403,'待办已完成或冻结。');
        return $this->form($customer,$task);
    }
    private function form(Customer $customer,Followup $task)
    {
        $projects=CustomerProject::where('customer_id',$customer->id)->whereIn('status',['pending','in_progress','completed','closed'])->orderByDesc('id')->get();
        $staff=Staff::where(fn($q)=>$q->where('enabled',true)->when($task->staff_id,fn($s)=>$s->orWhere('id',$task->staff_id)))->orderBy('name')->get();
        return view('rui-health.followups.form',compact('customer','task','projects','staff'));
    }
    private function validateTask(Request $request,Customer $c,bool $create): array
    {
        $rules=['title'=>['required','string','max:150'],'due_on'=>['required','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:2099-12-31'],
            'staff_id'=>['nullable','integer','exists:staff,id'],'target'=>['required',Rule::in(array_keys(FollowupRule::TARGETS))],
            'send_time'=>['nullable','date_format:H:i'],'note'=>['nullable','string','max:3000'],'reason'=>['required','string','max:500']];
        if($create)$rules['customer_project_id']=['nullable','integer',Rule::exists('customer_projects','id')->where('customer_id',$c->id)];
        $data=$request->validate($rules);
        foreach(['staff_id','send_time','note'] as $k)$data[$k]=$data[$k]??null;
        return $data;
    }
    private function verifyStaff(?int $id,?int $old=null): void
    {
        if($id&&$id!==$old&&!Staff::whereKey($id)->where('enabled',true)->exists())throw ValidationException::withMessages(['staff_id'=>'工作人员已停用。']);
    }
    public function store(Request $request,Customer $customer,FollowupEngine $engine)
    {
        $data=$this->validateTask($request,$customer,true);
        DB::transaction(function()use($data,$customer,$engine){
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            if(!$engine->customerAllowed($c))throw ValidationException::withMessages(['status'=>'客户随访已冻结。']);
            $p=isset($data['customer_project_id'])?CustomerProject::where('customer_id',$c->id)->lockForUpdate()->findOrFail($data['customer_project_id']):null;
            if(!$engine->projectAllowed($p))throw ValidationException::withMessages(['customer_project_id'=>'项目已停止。']);
            $this->verifyStaff(isset($data['staff_id'])?(int)$data['staff_id']:null);
            $reason=$data['reason'];unset($data['reason']);
            $task=Followup::create($data+['customer_id'=>$c->id,'source_type'=>'manual','status'=>'pending','manual_override'=>true]);
            $engine->event($task,'manual_created',$reason);
            app(\App\Health\Services\Sms\SmsPlanner::class)->syncCustomerLocked($c);
        });
        return redirect()->route('health.followups.customer',$customer)->with('success','人工随访任务已建立。');
    }
    public function update(Request $request,Customer $customer,Followup $task,FollowupEngine $engine)
    {
        $this->owned($customer,$task);$data=$this->validateTask($request,$customer,false);
        DB::transaction(function()use($customer,$task,$data,$engine){
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            $t=Followup::where('customer_id',$customer->id)->lockForUpdate()->findOrFail($task->id);
            $this->assertOperational($t);$this->verifyStaff(isset($data['staff_id'])?(int)$data['staff_id']:null,$t->staff_id);
            $reason=$data['reason'];unset($data['reason']);$before=$t->only(array_keys($data));
            $t->update($data+['manual_override'=>true]);$engine->event($t,'edited',$reason,['before'=>$before,'after'=>$t->only(array_keys($data))]);
            app(\App\Health\Services\Sms\SmsPlanner::class)->syncCustomerLocked($c);
        });
        return redirect()->route('health.followups.show',[$customer,$task])->with('success','随访日期与负责人已更新。');
    }
    public function show(Customer $customer,Followup $task)
    {
        $this->owned($customer,$task);$task->load(['customer','project','plan','report','staff','rule','records.staff','events']);
        $active=Followup::operational()->whereKey($task->id)->exists();
        $staff=Staff::where('enabled',true)->orderBy('name')->get();$requestKey=Str::uuid()->toString();
        return view('rui-health.followups.show',compact('customer','task','active','staff','requestKey'));
    }
    public function log(Request $request,Customer $customer,Followup $task,FollowupEngine $engine)
    {
        $this->owned($customer,$task);
        $data=$request->validate(['request_key'=>['required','uuid'],'communicated_on'=>['required','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:today'],
            'communicated_time'=>['nullable','date_format:H:i'],'staff_id'=>['nullable','integer','exists:staff,id'],
            'method'=>['required',Rule::in(array_keys(FollowupRecord::METHODS))],'feelings'=>['nullable','string','max:5000'],
            'body_response'=>['nullable','string','max:5000'],'outcome'=>['required','string','max:5000'],
            'next_on'=>['nullable','date_format:Y-m-d','after_or_equal:today','before_or_equal:2099-12-31'],'note'=>['nullable','string','max:3000'],'completed'=>['required','boolean']]);
        DB::transaction(function()use($customer,$task,$data,$engine){
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            $t=Followup::where('customer_id',$customer->id)->lockForUpdate()->findOrFail($task->id);
            if(FollowupRecord::where('request_key',$data['request_key'])->where('followup_id',$t->id)->exists())return;
            $this->assertOperational($t);$this->verifyStaff(isset($data['staff_id'])?(int)$data['staff_id']:null);
            if(!empty($data['next_on'])&&!$data['completed'])throw ValidationException::withMessages(['next_on'=>'请先将本次沟通标记完成，再建立下一次人工待办；未完成可通过改期继续跟进。']);
            $t->records()->create($data);
            if($data['completed']){
                $t->update(['status'=>'completed','completed_at'=>now()]);
                $engine->event($t,'completed','工作人员确认完成');
            }else $engine->event($t,'logged','仅记录沟通，仍待处理');
            if(!empty($data['next_on'])){
                $next=Followup::create(['customer_id'=>$customer->id,'customer_project_id'=>$t->customer_project_id,'staff_id'=>$t->staff_id,
                    'title'=>'后续沟通：'.mb_substr($t->title,0,140),'due_on'=>$data['next_on'],'target'=>$t->target,'send_time'=>$t->send_time,'source_type'=>'manual','status'=>'pending','manual_override'=>true]);
                $engine->event($next,'manual_created','由上次沟通人工指定下一日期',['previous_id'=>$t->id]);
            }
            app(\App\Health\Services\Sms\SmsPlanner::class)->syncCustomerLocked($c);
        });
        return redirect()->route('health.followups.show',[$customer,$task])->with('success','沟通记录已保存。');
    }
    public function cancel(Request $request,Customer $customer,Followup $task,FollowupEngine $engine)
    {
        $this->owned($customer,$task);$reason=$request->validate(['reason'=>['required','string','max:500'],'confirm'=>['accepted']])['reason'];
        DB::transaction(function()use($customer,$task,$reason,$engine){
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            $t=Followup::where('customer_id',$customer->id)->lockForUpdate()->findOrFail($task->id);
            if($t->status!=='pending')throw ValidationException::withMessages(['status'=>'待办已处理。']);
            $engine->cancel($t,$reason,false);
            app(\App\Health\Services\Sms\SmsPlanner::class)->syncCustomerLocked($c);
        });
        return redirect()->route('health.followups.show',[$customer,$task])->with('success','待办已人工取消，不会被相同规则自动重建。');
    }
    public function resume(Request $request,Customer $customer,FollowupEngine $engine)
    {
        $reason=$request->validate(['reason'=>['required','string','max:500'],'confirm'=>['accepted']])['reason'];
        DB::transaction(function()use($customer,$reason,$engine){
            $c=Customer::lockForUpdate()->findOrFail($customer->id);
            if(!$c->isActive()||!$c->followup_hold)throw ValidationException::withMessages(['status'=>'仅正常服务且随访冻结的客户允许人工恢复。']);
            $c->followup_hold=false;$c->save();
            Audit::add($c->id,'followup_resumed',['reason'=>$reason]);
            $engine->syncCustomerLocked($c);
        });
        return redirect()->route('health.followups.customer',$customer)->with('success','客户随访已人工恢复，仅计算符合条件的未来待办；项目仍须独立恢复。');
    }
    private function assertOperational(Followup $task): void
    {
        if(!Followup::operational()->whereKey($task->id)->exists())throw ValidationException::withMessages(['status'=>'该待办已结束、冻结或规则待重算，不能继续执行。']);
    }
    private function owned(Customer $c,Followup $t): void{abort_unless((int)$t->customer_id===(int)$c->id,404);}
}
