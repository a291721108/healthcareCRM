@extends('rui-health.layouts.app')
@section('title','短信提醒详情')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.sms.index',['customer_id'=>$notice->customer_id,'mode'=>$notice->mode]) }}">← 返回客户短信记录</a></div>
<div class="pagehead"><div><h1>{{ \App\Health\Models\SmsNotice::KINDS[$notice->kind] }}</h1><p>{{ $notice->customer->name }} · {{ \App\Health\Models\SmsNotice::RECIPIENTS[$notice->recipient] }} · {{ $notice->mode==='mock'?'模拟记录':'联麓正式记录' }}</p></div><span class="badge">{{ \App\Health\Models\SmsNotice::STATUSES[$notice->status] }}</span></div>
@if(!$notice->customer->isActive())<div class="stopalert">客户已停止服务，禁止继续提交或重试。已受理的短信无法保证撤回，仅保留历史与查询回执。</div>@endif
<section class="panel"><div class="phead"><h2>发送信息</h2></div><div class="body details-grid">
@foreach(['提醒日期'=>$notice->notice_on->toDateString(),'计划时刻'=>substr($notice->send_time,0,5),'接收号码'=>$notice->maskedPhone(),'合并事项数'=>count($notice->items),'平台任务ID'=>$notice->provider_task_id,'返回码'=>$notice->provider_code,'平台受理时间'=>$notice->submitted_at?->format('Y-m-d H:i:s'),'收到送达回执时间'=>$notice->delivered_at?->format('Y-m-d H:i:s'),'处理说明'=>$notice->reason] as $label=>$value)
<div class="kv"><span class="muted">{{ $label }}</span><div class="v">{{ $value??'—' }}</div></div>
@endforeach
</div></section>
<section class="panel"><div class="phead"><div><h2>本条短信关联事项</h2><p>内部业务明细不传给联麓。短信模板仅使用日期和事项数。</p></div></div><div class="tablewrap"><table class="table"><thead><tr><th>事项</th><th>业务日期 / 时间</th><th>关联记录</th></tr></thead><tbody>
@foreach($notice->items as $item)<tr><td>{{ $item['title'] }}</td><td>{{ $item['business_on'] }} {{ $item['business_time']??'' }}</td><td>@if($item['kind']==='appointment')<a class="link" href="{{ route('health.projects.show',[$notice->customer_id,$item['project_id']]) }}">查看项目</a>@else<a class="link" href="{{ route('health.followups.show',[$notice->customer_id,$item['source_id']]) }}">查看随访</a>@endif</td></tr>@endforeach
</tbody></table></div>
@if(count($notice->extra_items??[]))<div class="body"><div class="alert orange">该时段已有提交或模拟记录，新出现的 {{ count($notice->extra_items) }} 项未包含在原短信中，{{ $notice->customer->isActive()?'请工作人员联系确认，不自动发送第二条。':'客户已停止服务，不再联系。' }}</div>
@foreach($notice->extra_items as $item)<div class="schedrow"><strong>{{ $item['title'] }}</strong><span>{{ $item['business_on'] }}</span></div>@endforeach</div>@endif
</section>
@if($notice->customer->isActive()&&$notice->mode===\App\Health\Services\Sms\SmsClock::mode()&&in_array($notice->status,['pending','review','failed','delivery_failed'])&&$notice->notice_on->toDateString()<=$today)
<section class="panel"><div class="phead"><div><h2>人工{{ in_array($notice->status,['failed','delivery_failed'])?'重试':'发送' }}</h2><p>{{ $notice->mode==='mock'?'仅模拟，不发送真实短信。':'正式模式会提交真实短信，可能发生费用。' }} 提交前重新核对状态、对象、手机号、授权、业务日期和尝试上限。</p></div></div>
<form method="post" class="body formgrid" action="{{ route('health.sms.send',$notice) }}">@csrf
<div class="field full"><label>人工处理原因 *</label><input name="reason" required maxlength="500" placeholder="填写已核对日期、对象及操作原因"></div>
<div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 已核对收件对象，确认{{ $notice->mode==='mock'?'模拟':'正式' }}{{ in_array($notice->status,['failed','delivery_failed'])?'重试':'提交' }}</label></div><div class="field"><button class="btn primary">确认{{ $notice->mode==='mock'?'模拟发送':'提交联麓' }}</button></div></form>
</section>
@endif
@if(in_array($notice->status,['submitted','unknown'])&&$notice->mode==='lianlu'&&$notice->provider_task_id)
<section class="panel"><div class="body"><form method="post" action="{{ route('health.sms.report',$notice) }}">@csrf<button class="btn primary">查询联麓送达回执（不补发）</button></form></div></section>
@endif
@if($notice->status==='unknown'&&$notice->mode==='lianlu')
<section class="panel"><div class="phead"><h2>结果不明 · 人工核实</h2></div><div class="body"><p>请先到联麓控制台核对原请求。若已找到相应任务 ID，可关联后查询；未知结果不得直接重发。</p>
<form method="post" action="{{ route('health.sms.bind',$notice) }}" class="formgrid">@csrf @method('PUT')
<div class="field"><label>准确的平台任务 ID</label><input name="task_id" maxlength="100" required></div><div class="field"><label>核对原因和依据</label><input name="reason" required maxlength="500"></div><div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 已在平台核对同一请求及接收号码</label></div><div class="field"><button class="btn">关联任务ID</button></div></form>
</div></section>
@endif
@if(in_array($notice->status,\App\Health\Models\SmsNotice::MUTABLE))
<section class="panel"><div class="phead"><h2>取消此条提醒</h2></div><form method="post" action="{{ route('health.sms.cancel',$notice) }}" class="body hstack">@csrf @method('PUT')<input name="reason" required maxlength="500" placeholder="取消原因"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 明确取消本组短信</label><button class="btn danger">取消</button></form></section>
@endif
<section class="panel"><div class="phead"><h2>提交尝试记录</h2></div><div class="tablewrap"><table class="table"><thead><tr><th>尝试</th><th>提交记录时间</th><th>模板ID / 参数</th><th>状态</th><th>平台任务ID / 代码</th><th>说明</th></tr></thead><tbody>
@forelse($notice->attempts->sortByDesc('id') as $a)<tr><td>{{ $a->attempt_no }}<div class="muted">{{ $a->phone_masked }}</div></td><td>{{ $a->created_at->format('Y-m-d H:i:s') }}</td><td>{{ $a->template_id }}<div class="muted">{{ implode(' / ',$a->params??[]) }}</div></td><td>{{ \App\Health\Models\SmsNotice::STATUSES[$a->status]??$a->status }}</td><td>{{ $a->provider_task_id??'—' }}<div>{{ $a->provider_code }}</div></td><td>{{ $a->reason }}</td></tr>@empty<tr><td colspan="6" class="empty">暂未尝试发送</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel"><div class="phead"><h2>任务历史</h2></div><div class="body">
@forelse($notice->events->sortByDesc('id') as $e)<div class="plan-event"><strong>{{ ['generated'=>'生成任务','recalculated'=>'重新计算','canceled'=>'取消','reserved'=>'发送预约','submitted'=>'联麓已受理','delivered'=>'已送达','failed'=>'提交失败','delivery_failed'=>'送达失败','unknown'=>'结果不明','simulated'=>'模拟发送','extra_items'=>'合并组新增事项','task_bound'=>'关联平台任务'][$e->type]??$e->type }}</strong> <span class="muted">{{ $e->created_at->format('Y-m-d H:i:s') }}</span><p>{{ $e->reason }}</p>
@if(isset($e->changes['before']))<details><summary>查看重算前后事项</summary><p>原 {{ count($e->changes['before']['items']??[]) }} 项；新 {{ count($e->changes['after']['items']??[]) }} 项</p>@foreach(($e->changes['before']['items']??[]) as $i)<div>原：{{ $i['title'] }} · {{ $i['business_on'] }}</div>@endforeach @foreach(($e->changes['after']['items']??[]) as $i)<div>新：{{ $i['title'] }} · {{ $i['business_on'] }}</div>@endforeach</details>@endif</div>@empty<p class="muted">暂无历史。</p>@endforelse
</div></section>
@endsection
