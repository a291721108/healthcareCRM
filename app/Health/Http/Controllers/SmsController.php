<?php
namespace App\Health\Http\Controllers;
use App\Health\Models\{Customer,Center,SmsNotice,SmsSetting};
use App\Health\Services\{Audit,FollowupEngine};
use App\Health\Services\Sms\{SmsPlanner,SmsDispatcher,SmsClock};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule,ValidationException};

class SmsController
{
    public function index(Request $request)
    {
        $filter=$request->validate(['q'=>['nullable','string','max:100'],'mode'=>['nullable',Rule::in(['mock','lianlu','all'])],
            'status'=>['nullable',Rule::in([...array_keys(SmsNotice::STATUSES),'attention'])],'kind'=>['nullable',Rule::in(array_keys(SmsNotice::KINDS))],
            'recipient'=>['nullable',Rule::in(array_keys(SmsNotice::RECIPIENTS))],'date'=>['nullable','date_format:Y-m-d'],
            'customer_id'=>['nullable','integer','exists:customers,id'],'center_id'=>['nullable','integer','exists:centers,id']]);
        $mode=$filter['mode']??SmsClock::mode();$query=SmsNotice::with('customer.center');
        if($mode!=='all')$query->where('mode',$mode);
        foreach(['kind','recipient','customer_id'] as $k)if(isset($filter[$k]))$query->where($k,$filter[$k]);
        if(isset($filter['status'])){if($filter['status']==='attention')$query->whereIn('status',['review','blocked','unknown']);else $query->where('status',$filter['status']);}
        if(isset($filter['date']))$query->whereDate('notice_on',$filter['date']);
        if(isset($filter['center_id']))$query->whereHas('customer',fn($c)=>$c->where('center_id',$filter['center_id']));
        if(filled($filter['q']??null))$query->whereHas('customer',fn($c)=>$c->where(fn($q)=>$q->where('name','like','%'.$filter['q'].'%')->orWhere('code','like','%'.$filter['q'].'%')));
        $notices=$query->orderByRaw('CASE WHEN notice_on = ? THEN 0 WHEN notice_on > ? THEN 1 ELSE 2 END',[SmsClock::today(),SmsClock::today()])->orderBy('notice_on')->orderBy('send_time')->orderByDesc('id')->paginate(20)->withQueryString();
        $today=SmsClock::today();
        $base=SmsNotice::where('mode',SmsClock::mode());
        $stats=['pending'=>(clone $base)->whereDate('notice_on',$today)->whereIn('status',['pending','failed'])->count(),
            'review'=>(clone $base)->whereIn('status',['review','blocked','unknown'])->count(),
            'submitted'=>(clone $base)->where('status','submitted')->count(),'delivered'=>(clone $base)->where('status','delivered')->count()];
        $centers=Center::orderBy('name')->get();$settings=SmsSetting::current();
        return view('rui-health.sms.index',compact('notices','filter','mode','stats','centers','settings','today'));
    }
    public function show(SmsNotice $notice)
    {
        $notice->load(['customer.center','attempts','events']);
        $settings=SmsSetting::current();$today=SmsClock::today();
        return view('rui-health.sms.show',compact('notice','settings','today'));
    }
    public function sync(FollowupEngine $followups,SmsPlanner $planner)
    {
        $followups->syncAll(false);$r=$planner->syncAll();
        return back()->with('success','已同步提醒；本次新增 '.$r['created'].'、调整 '.$r['updated'].'、取消 '.$r['canceled'].'。未调用短信发送接口。');
    }
    public function send(Request $request,SmsNotice $notice,SmsDispatcher $dispatcher)
    {
        $data=$request->validate(['confirm'=>['accepted'],'reason'=>['required','string','max:500']]);
        $result=$dispatcher->dispatch($notice->id,true,$data['reason']);
        $redirect=redirect()->route('health.sms.show',$notice);
        if(!in_array($result,array_values(SmsNotice::STATUSES),true))return $redirect->withErrors(['sms'=>$result]);
        return $redirect->with('success','操作结果：'.$result.'。请以实际记录状态为准。');
    }
    public function cancel(Request $request,SmsNotice $notice,SmsPlanner $planner)
    {
        $data=$request->validate(['confirm'=>['accepted'],'reason'=>['required','string','max:500']]);
        DB::transaction(function()use($notice,$planner,$data){
            Customer::lockForUpdate()->findOrFail($notice->customer_id);$n=SmsNotice::lockForUpdate()->findOrFail($notice->id);
            if(!in_array($n->status,SmsNotice::MUTABLE,true))throw ValidationException::withMessages(['status'=>'已提交或已结束，不可撤回。']);
            $planner->cancel($n,$data['reason'],true);
        });
        return back()->with('success','已人工取消该组短信；原预约和沟通待办不变。');
    }
    public function report(SmsNotice $notice,SmsDispatcher $dispatcher){return back()->with('success',$dispatcher->pull($notice->id));}
    public function bindTask(Request $request,SmsNotice $notice,SmsPlanner $planner)
    {
        $data=$request->validate(['task_id'=>['required','string','max:100','regex:/^[a-zA-Z0-9_-]+$/'],'reason'=>['required','string','max:500'],'confirm'=>['accepted']]);
        DB::transaction(function()use($notice,$data,$planner){
            Customer::lockForUpdate()->findOrFail($notice->customer_id);$n=SmsNotice::lockForUpdate()->findOrFail($notice->id);
            if($n->status!=='unknown'||$n->mode!=='lianlu')throw ValidationException::withMessages(['task_id'=>'仅正式模式结果不明的记录可人工关联平台任务。']);
            if(SmsNotice::where('provider_task_id',$data['task_id'])->where('id','!=',$n->id)->exists())throw ValidationException::withMessages(['task_id'=>'该任务ID已关联其他记录。']);
            $n->update(['provider_task_id'=>$data['task_id'],'reason'=>'工作人员核实平台任务，等待回执']);
            $n->attempts()->where('attempt_no',$n->attempt_count)->update(['provider_task_id'=>$data['task_id']]);
            $planner->event($n,'task_bound',$data['reason']);
        });
        return back()->with('success','已记录人工核对的平台任务ID，可拉取回执；未重新发送。');
    }
    public function settings()
    {
        $settings=SmsSetting::current();$currentMode=SmsClock::mode();$credentialsReady=filled(config('rui_health_sms.mch_id'))&&filled(config('rui_health_sms.app_id'))&&filled(config('rui_health_sms.app_key'));
        $liveAllowed=(bool)config('rui_health_sms.allow_live');$allowlistConfigured=filled(config('rui_health_sms.test_phones'));
        return view('rui-health.sms.settings',compact('settings','currentMode','credentialsReady','liveAllowed','allowlistConfigured'));
    }
    public function saveSettings(Request $request,SmsPlanner $planner)
    {
        $rules=['revision'=>['required','integer'],'auto_enabled'=>['required','boolean'],'appointment_time'=>['required','date_format:H:i'],
            'followup_time'=>['required','date_format:H:i'],'signature_name'=>['nullable','string','max:80'],
            'max_attempts'=>['required','integer','between:1,5'],'retry_minutes'=>['required','integer','between:5,240']];
        foreach(['appointment_customer','appointment_staff','followup_customer','followup_staff'] as $key)$rules[$key.'_template']=['nullable','string','max:80','regex:/^[a-zA-Z0-9_-]+$/'];
        $data=$request->validate($rules);
        if($data['auto_enabled'])$request->validate(['confirm'=>['accepted']]);
        if($data['auto_enabled']&&SmsClock::mode()==='lianlu'){
            if(!config('rui_health_sms.allow_live')||!filled(config('rui_health_sms.mch_id'))||!filled(config('rui_health_sms.app_id'))||!filled(config('rui_health_sms.app_key')))
                throw ValidationException::withMessages(['auto_enabled'=>'正式发送环境开关及接口参数尚未配置完整。']);
            if(!filled($data['signature_name']??null)||!collect(['appointment_customer','appointment_staff','followup_customer','followup_staff'])->every(fn($x)=>filled($data[$x.'_template']??null)))
                throw ValidationException::withMessages(['auto_enabled'=>'打开自动正式发送前请配置四类已审核模板及签名。']);
        }
        $rev=(int)$data['revision'];unset($data['revision']);
        DB::transaction(function()use($rev,$data){
            $s=SmsSetting::lockForUpdate()->findOrFail(1);
            if($s->revision!==$rev)throw ValidationException::withMessages(['revision'=>'配置已更新，请刷新页面。']);
            $s->update($data+['revision'=>$rev+1,'auto_mode'=>$data['auto_enabled']?SmsClock::mode():null]);
            Audit::add(null,'sms_settings_updated',['revision'=>$rev+1,'auto_enabled'=>(bool)$data['auto_enabled']]);
        });
        $planner->syncAll();
        return back()->with('success','短信配置已保存并同步待办；未调用短信发送接口。');
    }
}
