@extends('rui-health.layouts.app')
@section('title','出库与实际服务录入')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.projects.show',[$customer,$project]) }}">← 返回项目疗程</a></div>
<div class="pagehead"><div><h1>出库与实际服务录入</h1><p>{{ $customer->name }} · {{ \App\Health\Models\Customer::SEXES[$customer->sex]??'未填写' }} · {{ $customer->center?->name??'未分配' }} · {{ $project->project_name }} 第 {{ $plan->sequence }} 次</p></div><a class="btn" href="{{ route('health.followups.customer',$customer) }}">客户随访</a></div>
<div class="grid4">
<div class="metric"><div class="metric-head">计划日期</div><div class="plan-state">{{ $plan->planned_on?->toDateString()??'待确认' }}</div></div>
<div class="metric"><div class="metric-head">当前出库状态</div><div class="plan-state">{{ \App\Health\Models\ServiceRecord::OUTBOUND[$record->outbound_status] }}</div></div>
<div class="metric"><div class="metric-head">实际完成</div><div class="plan-state">{{ $plan->actual_on?->toDateString()??'未完成' }}</div></div>
<div class="metric"><div class="metric-head">项目状态</div><div class="plan-state">{{ \App\Health\Models\CustomerProject::STATUSES[$project->status] }}</div></div>
</div>
@if($record->outbound_status==='scheduled'&&$record->outbound_on?->toDateString()!==$plan->planned_on?->toDateString())
<div class="alert orange">预约日期与出库安排不一致，请核对实际业务后修改出库安排；系统不会自动改写出库日期。</div>
@endif
<section class="panel">
<div class="phead"><div><h2>第一阶段 · 细胞出库</h2><p>仅登记真实业务，取细胞时间允许待确定；非细胞项目可跳过。</p></div></div>
@if(($project->maySchedule()&&$plan->isOpen())||$plan->status==='completed'||$record->outbound_status==='issued')
<form method="post" action="{{ route('health.executions.outbound',[$customer,$project,$plan]) }}">@csrf @method('PUT')
<div class="body formgrid">
<div class="field"><label>出库状态 *</label><select name="outbound_status">@foreach(['scheduled'=>'待出库','issued'=>'已出库','canceled'=>'取消出库'] as $key=>$label)<option value="{{ $key }}" @selected(old('outbound_status',$record->outbound_status)===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label>出库日期</label><input type="date" name="outbound_on" value="{{ old('outbound_on',$record->outbound_on?->toDateString()??$plan->planned_on?->toDateString()) }}"></div>
<div class="field"><label>取细胞时间（可待定）</label><input type="time" name="pickup_time" value="{{ old('pickup_time',$record->pickup_time?substr($record->pickup_time,0,5):null) }}"></div>
<div class="field"><label>细胞类型 / 项目</label><input name="cell_type" maxlength="150" value="{{ old('cell_type',$record->cell_type) }}" placeholder="如原登记表中的细胞类型"></div>
<div class="field"><label>出库数量</label><input name="outbound_quantity" inputmode="decimal" value="{{ old('outbound_quantity',\App\Health\Services\HealthDecimal::clean($record->outbound_quantity)) }}"></div>
<div class="field"><label>出库单位</label><input name="outbound_unit" maxlength="50" value="{{ old('outbound_unit',$record->outbound_unit) }}" placeholder="亿 / 万 / 袋等原单位"></div>
<div class="field"><label>标本来源</label><input name="sample_source" maxlength="200" value="{{ old('sample_source',$record->sample_source) }}"></div>
<div class="field full"><label>细胞方案</label><textarea name="cell_scheme" rows="2" maxlength="10000">{{ old('cell_scheme',$record->cell_scheme) }}</textarea></div>
<div class="field full"><label>出库备注</label><textarea name="outbound_note" rows="2" maxlength="5000">{{ old('outbound_note',$record->outbound_note) }}</textarea></div>
<div class="field full"><label>登记 / 更正原因 *</label><input name="reason" maxlength="500" required value="{{ old('reason') }}" placeholder="如工作人员核对登记"></div>
<div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 已人工核实出库信息；出库不代表已经回输。</label></div>
</div><div class="submitbar"><button class="btn primary">保存出库记录</button></div></form>
@else
<div class="body stopalert">本疗程已停止，不能新增出库安排。</div>
@endif
</section>
<section class="panel">
<div class="phead"><div><h2>第二阶段 · 实际回输 / 服务完成</h2><p>只有人工确认为实际完成才更新进度、推算后续日期及生成符合规则的随访。</p></div></div>
@if($plan->status==='completed'||($project->maySchedule()&&$plan->isOpen()&&$first?->id===$plan->id))
<form method="post" action="{{ route('health.executions.complete',[$customer,$project,$plan]) }}">@csrf @method('PUT')
<input type="hidden" name="revision" value="{{ $plan->revision_count }}"><input type="hidden" name="shift_following" value="0">
<div class="body formgrid">
<div class="field"><label>实际完成日期 *</label><input type="date" name="actual_on" required max="{{ today()->toDateString() }}" value="{{ old('actual_on',$plan->actual_on?->toDateString()??today()->toDateString()) }}"></div>
<div class="field"><label>实际完成时间</label><input type="time" name="actual_time" value="{{ old('actual_time',$plan->actual_time?substr($plan->actual_time,0,5):null) }}"></div>
<div class="field"><label>实际执行项目 *</label><input name="actual_service_name" required maxlength="150" value="{{ old('actual_service_name',$record->actual_service_name??$project->project_name) }}"></div>
<div class="field"><label>回输方式 / 服务方式</label><input name="infusion_method" maxlength="100" value="{{ old('infusion_method',$record->infusion_method) }}" placeholder="按实际记录填写"></div>
<div class="field"><label>实际数量</label><input name="actual_quantity" inputmode="decimal" value="{{ old('actual_quantity',\App\Health\Services\HealthDecimal::clean($record->actual_quantity)) }}"></div>
<div class="field"><label>实际单位</label><input name="actual_unit" maxlength="50" value="{{ old('actual_unit',$record->actual_unit) }}"></div>
<div class="field full"><label>回输地址 / 服务地点</label><input name="location" maxlength="200" value="{{ old('location',$record->location) }}"></div>
<div class="field full"><label>实际记录备注</label><textarea name="actual_note" rows="3" maxlength="5000">{{ old('actual_note',$record->actual_note) }}</textarea></div>
<div class="field full"><label>疗程完成备注</label><textarea name="completion_note" rows="2" maxlength="2000">{{ old('completion_note',$plan->completion_note) }}</textarea></div>
@if($project->maySchedule()&&$following->isNotEmpty())<div class="field full"><label class="checkrow"><input type="checkbox" name="shift_following" value="1" @checked(old('shift_following',$plan->status!=='completed'))> 根据实际日期联动本项目后续未完成疗程</label></div>@endif
@if($plan->status==='completed')<div class="field full"><label>历史补录 / 更正原因 *</label><input name="reason" required maxlength="500" value="{{ old('reason') }}"></div>@endif
<div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 已核实实际服务完成及录入内容。</label></div>
</div><div class="submitbar"><button class="btn primary">{{ $plan->status==='completed'?'保存历史补录 / 更正':'确认实际完成' }}</button></div></form>
@else
<div class="body"><p class="muted">该疗程当前不允许确认完成。请先处理前序疗程，或核对客户及项目状态。</p></div>
@endif
</section>
<section class="panel"><div class="phead"><h2>执行记录历史</h2></div><div class="body">
@forelse($events as $event)<div class="plan-event"><strong>{{ ['outbound'=>'出库登记 / 更正','completed'=>'确认完成','corrected'=>'实际记录更正'][$event->type]??$event->type }}</strong> <span class="muted">{{ $event->created_at->format('Y-m-d H:i') }}</span><p>{{ $event->reason }}</p><details class="record-history"><summary>查看原始值与新值</summary><div class="event-diff">@foreach(($event->changes['before']??[]) as $key=>$val)@if($val!==($event->changes['after'][$key]??null))<div><strong>{{ $key }}</strong><div>原：{{ is_scalar($val)?$val:json_encode($val,JSON_UNESCAPED_UNICODE) }}</div><div>新：{{ is_scalar($event->changes['after'][$key]??null)?$event->changes['after'][$key]:json_encode($event->changes['after'][$key]??null,JSON_UNESCAPED_UNICODE) }}</div></div>@endif @endforeach</div></details></div>
@empty<p class="muted">暂无执行变更历史。</p>@endforelse
</div></section>
@endsection
