@extends('rui-health.layouts.app')
@section('title','项目疗程详情')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.projects.customer',$customer) }}">← {{ $customer->name }} · 全部项目</a></div>
<div class="pagehead"><div><h1>{{ $project->project_name }}</h1><p>{{ $customer->name }} · {{ $project->business_category }} · {{ $project->confirmed_on->toDateString() }}</p></div><div class="hstack"><a class="btn" href="{{ route('health.projects.edit',[$customer,$project]) }}">修改方案</a><a class="btn" href="{{ route('health.sms.index',['customer_id'=>$customer->id]) }}">短信提醒</a>@if(in_array($project->status,['pending','in_progress','paused','stopped']))<a class="btn" href="{{ route('health.projects.status',[$customer,$project]) }}">变更项目状态</a>@endif @if($project->maySchedule())<a class="btn primary" href="{{ route('health.projects.append',[$customer,$project]) }}">＋ 追加疗程</a>@endif</div></div>
@if(!$project->maySchedule() && in_array($project->status,['paused','stopped']))
<div class="stopalert">当前项目已暂停或停止：{{ $project->status_reason??'待核实' }}。历史预约保留，不进入正常待办及通知；恢复客户后仍需人工核对排期并恢复项目。</div>
@endif
<div class="grid4">
    <div class="metric"><div class="metric-head">项目状态</div><div class="plan-state">{{ \App\Health\Models\CustomerProject::STATUSES[$project->status] }}</div></div>
    <div class="metric"><div class="metric-head">计划总次数</div><div class="value">{{ $project->planned_count }}</div></div>
    <div class="metric"><div class="metric-head">已完成 / 已取消</div><div class="value">{{ $project->plans->where('status','completed')->count() }} / {{ $project->plans->where('status','canceled')->count() }}</div></div>
    <div class="metric"><div class="metric-head">未完成次数</div><div class="value">{{ $project->plans->filter(fn($row)=>$row->isOpen())->count() }}</div></div>
</div>
<section class="panel">
    <div class="phead"><h2>人工确认方案</h2></div>
    <div class="body details-grid">
        @foreach(['方案确认日期'=>$project->confirmed_on->toDateString(),'确认来源'=>$project->confirmed_by,'项目负责人'=>$project->staff?->name,'购买日期'=>$project->purchased_on?->toDateString(),'项目开始日期'=>$project->start_on?->toDateString(),'方案数量'=>($project->quantity===null?'—':\App\Health\Services\HealthDecimal::clean($project->quantity).' '.$project->unit),'排期规则'=>\App\Health\Models\CustomerProject::MODES[$project->schedule_mode].($project->interval_days?' · '.$project->interval_days.' 天':''),'预约提醒对象'=>\App\Health\Services\Sms\SmsPlanner::TARGETS[$project->appointment_target??'staff'],'预约提醒时刻'=>$project->appointment_send_time?substr($project->appointment_send_time,0,5):'使用默认时间','方案内容'=>$project->scheme,'备注'=>$project->note] as $label=>$value)
        <div class="kv {{ in_array($label,['方案内容','备注'])?'full':'' }}"><span class="muted">{{ $label }}</span><div class="v">{{ $value?:'—' }}</div></div>
        @endforeach
        @if($project->healthRecord)<div class="kv full"><span class="muted">关联体检报告</span><div><a class="link" href="{{ route('health.records.show',[$customer,$project->healthRecord]) }}">{{ $project->healthRecord->title }}</a></div></div>@endif
    </div>
</section>
<section class="panel">
    <div class="phead"><div><h2>疗程排期与执行</h2><p>完成只由工作人员确认；预约提醒提前一天生成；实际发送、合并及回执见短信提醒。</p></div></div>
    <div class="tablewrap"><table class="table plan-table"><thead><tr><th>次数</th><th>初始计划</th><th>当前预约</th><th>提醒日期预览</th><th>实际完成</th><th>状态</th><th>操作</th></tr></thead><tbody>
    @foreach($project->plans as $plan)
    <tr>
        <td><strong>第 {{ $plan->sequence }} 次</strong></td>
        <td>{{ $plan->original_planned_on?->toDateString()??'待定' }}<div class="muted">{{ $plan->original_planned_time?substr($plan->original_planned_time,0,5):'' }}</div></td>
        <td>{{ $plan->planned_on?->toDateString()??'待预约' }}<div class="muted">{{ $plan->planned_time?substr($plan->planned_time,0,5):'' }} @if($plan->revision_count)改期 {{ $plan->revision_count }} 次@endif</div></td>
        <td>{{ $plan->previewNoticeDate()??'—' }}</td>
        <td>{{ $plan->actual_on?->toDateString()??'—' }}<div class="muted">{{ $plan->actual_time?substr($plan->actual_time,0,5):'' }}</div>@if($plan->completion_note)<div class="muted">{{ $plan->completion_note }}</div>@endif</td>
        <td><span class="badge {{ $plan->status==='completed'?'green':($project->maySchedule()&&$plan->isOpen()?'':'orange') }}">{{ $plan->effectiveLabel() }}</span>@if($plan->cancel_reason)<div class="muted">{{ $plan->cancel_reason }}</div>@endif</td>
        <td><div class="hstack">
        <a class="link" href="{{ route('health.executions.show',[$customer,$project,$plan]) }}">出库 / 回输</a>
        @if($plan->isOpen() && $project->maySchedule())
            <a class="link" href="{{ route('health.projects.plans.action',[$customer,$project,$plan,'reschedule']) }}">改期</a>
            @if($project->plans->first(fn($row)=>$row->isOpen())?->id===$plan->id)<a class="link" href="{{ route('health.executions.show',[$customer,$project,$plan]) }}">确认完成</a>@endif
            <a class="link" href="{{ route('health.projects.plans.action',[$customer,$project,$plan,'cancel']) }}">取消</a>
        @elseif($plan->status==='completed')
            <a class="link" href="{{ route('health.executions.show',[$customer,$project,$plan]) }}">更正实际记录</a>
        @else <span class="muted">—</span> @endif
        </div></td>
    </tr>
    @endforeach
    </tbody></table></div>
</section>
<section class="panel">
    <div class="phead"><h2>方案附件（{{ $project->attachments->count() }} 份）</h2></div>
    <div class="body">
        @forelse($project->attachments as $attachment)
        <div class="schedrow"><div class="info"><strong>{{ $attachment->original_name }}</strong><div class="muted">{{ number_format($attachment->size/1024,1) }} KB</div></div><a class="btn" href="{{ route('health.projects.attachments.download',[$customer,$project,$attachment]) }}">下载原件</a></div>
        @empty <p class="muted">暂无方案附件。</p> @endforelse
        <form class="upload-box" method="post" enctype="multipart/form-data" action="{{ route('health.projects.attachments.store',[$customer,$project]) }}">@csrf
        <label>追加方案 PDF 或图片（每份 ≤20MB，最多8份）</label><div class="hstack"><input type="file" required multiple name="attachments[]" accept=".pdf,.jpg,.jpeg,.png,.webp"><button class="btn primary">上传</button></div></form>
    </div>
</section>
<section class="panel">
    <div class="phead"><h2>项目及排期历史</h2></div>
    <div class="body">
    @forelse($events as $event)
        <div class="plan-event"><div><strong>{{ \App\Health\Models\HealthProjectEvent::LABELS[$event->type]??$event->type }}</strong> <span class="muted">{{ $event->created_at->format('Y-m-d H:i:s') }}</span></div>
        @if($event->reason)<p>{{ $event->reason }}</p>@endif
        @if(isset($event->changes['from'],$event->changes['to']))<div class="muted">{{ \App\Health\Models\CustomerProject::STATUSES[$event->changes['from']]??$event->changes['from'] }} → {{ \App\Health\Models\CustomerProject::STATUSES[$event->changes['to']]??$event->changes['to'] }}</div>@endif
        @foreach(($event->changes['changes']??[]) as $change)
          <div class="schedule-change">第 {{ $change['sequence'] }} 次：{{ $change['before']['date']??'待定' }} {{ $change['before']['time']??'' }} → {{ $change['after']['date']??'待定' }} {{ $change['after']['time']??'' }} @if(($change['after']['status']??null)==='canceled')（已取消）@endif</div>
        @endforeach
        @if(isset($event->changes['actual']))<div class="muted">实际日期：{{ $event->changes['actual']['date']??'—' }} {{ $event->changes['actual']['time']??'' }}</div>@endif
        @if(isset($event->changes['before'],$event->changes['after']))
          <details class="record-history"><summary>查看更正前后记录</summary>
            <div class="event-diff">@foreach($event->changes['before'] as $key=>$value)
              @if(($event->changes['after'][$key]??null)!==$value)
              <div><b>{{ ['staff_id'=>'负责人ID','health_record_id'=>'关联报告ID','confirmed_on'=>'确认日期','purchased_on'=>'购买日期','start_on'=>'开始日期','confirmed_by'=>'确认人','scheme'=>'方案','quantity'=>'数量','unit'=>'单位','schedule_mode'=>'排期方式','interval_days'=>'间隔天数','note'=>'备注','date'=>'实际日期','time'=>'实际时间'][$key]??$key }}</b><div>原：{{ is_scalar($value)?$value:($value===null?'—':json_encode($value,JSON_UNESCAPED_UNICODE)) }}</div><div>新：{{ is_scalar($event->changes['after'][$key]??null)?$event->changes['after'][$key]:(isset($event->changes['after'][$key])?json_encode($event->changes['after'][$key],JSON_UNESCAPED_UNICODE):'—') }}</div></div>
              @endif
            @endforeach</div>
          </details>
        @endif
        </div>
    @empty <p class="muted">暂无历史。</p> @endforelse
    </div>
    {{ $events->links('rui-health.partials.pagination') }}
</section>
@endsection
