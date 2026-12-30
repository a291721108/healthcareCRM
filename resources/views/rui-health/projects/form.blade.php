@extends('rui-health.layouts.app')
@section('title',$project->exists?'修改项目方案':'新增项目方案')
@section('content')
<div class="breadcrumb"><a href="{{ $project->exists?route('health.projects.show',[$customer,$project]):route('health.projects.customer',$customer) }}">← 返回疗程管理</a></div>
<div class="pagehead"><div><h1>{{ $project->exists?'修改项目方案':'新增项目方案' }}</h1><p>{{ $customer->name }} · {{ $customer->center?->name??'未分配中心' }}；登记已由专业人员确认的服务方案。</p></div></div>
<form method="post" id="project-form" action="{{ $project->exists?route('health.projects.update',[$customer,$project]):route('health.projects.store',$customer) }}">
    @csrf
    @if($project->exists) @method('PUT') @endif
    <section class="panel">
        <div class="phead"><h2>项目与方案资料</h2></div>
        <div class="body formgrid">
            @if($project->exists)
            <div class="field full"><label>项目名称（历史归档）</label><div><strong>{{ $project->project_name }}</strong> · {{ $project->business_category }}</div><p class="help">项目身份不替换，如登记错误需取消原项目后新建。</p></div>
            @else
            <div class="field full"><label>检测 / 服务项目 *</label><select name="catalog_id" required><option value="">请选择已启用的项目</option>@foreach($catalogs->groupBy('category') as $category=>$group)<optgroup label="{{ $category??'其他' }}">@foreach($group as $c)<option value="{{ $c->id }}" @selected((string)old('catalog_id')===(string)$c->id)>{{ $c->name }} · {{ $c->kind==='test'?'检测':'服务' }}</option>@endforeach</optgroup>@endforeach</select></div>
            @endif
            <div class="field"><label>方案确认日期 *</label><input type="date" name="confirmed_on" max="{{ today()->toDateString() }}" required value="{{ old('confirmed_on',$project->confirmed_on?->toDateString()) }}"></div>
            <div class="field"><label>方案确认人员（可选）</label><input name="confirmed_by" maxlength="100" value="{{ old('confirmed_by',$project->confirmed_by) }}" placeholder="专业人员姓名或确认来源"></div>
            <div class="field"><label>购买日期</label><input type="date" name="purchased_on" max="{{ today()->toDateString() }}" value="{{ old('purchased_on',$project->purchased_on?->toDateString()) }}"></div>
            <div class="field"><label>项目开始日期（如已确认）</label><input type="date" name="start_on" value="{{ old('start_on',$project->start_on?->toDateString()) }}"></div>
            <div class="field"><label>项目负责人</label><select name="staff_id"><option value="">未分配</option>@foreach($staff as $person)<option value="{{ $person->id }}" @selected((string)old('staff_id',$project->staff_id)===(string)$person->id)>{{ $person->name }} · {{ $person->center?->name??'总部' }}{{ $person->enabled?'':'（已停用）' }}</option>@endforeach</select></div>
            <div class="field"><label>预约短信提醒对象</label><select name="appointment_target">@foreach(\App\Health\Services\Sms\SmsPlanner::TARGETS as $key=>$label)<option value="{{ $key }}" @selected(old('appointment_target',$project->appointment_target??'staff')===$key)>{{ $label }}</option>@endforeach</select><p class="help">默认工作人员；客户短信须已授权且手机号有效。</p></div>
            <div class="field"><label>预约短信发送时间（提前一天）</label><input type="time" name="appointment_send_time" value="{{ old('appointment_send_time',substr($project->appointment_send_time??'',0,5)) }}"><p class="help">留空使用短信配置中的默认时间。</p></div>
            <div class="field"><label>关联体检报告</label><select name="health_record_id"><option value="">暂不关联</option>@foreach($reports as $r)<option value="{{ $r->id }}" @selected((string)old('health_record_id',$project->health_record_id)===(string)$r->id)>{{ $r->report_date->toDateString() }} · {{ $r->title }}</option>@endforeach</select></div>
            <div class="field"><label>方案数量（可选）</label><input name="quantity" inputmode="decimal" maxlength="30" value="{{ old('quantity',\App\Health\Services\HealthDecimal::clean($project->quantity)) }}"><p class="help">按人工确认的方案原值填写，不自动计算医疗剂量。</p></div>
            <div class="field"><label>数量单位</label><input name="unit" maxlength="50" value="{{ old('unit',$project->unit) }}" placeholder="如亿、万、袋（依方案录入）"></div>
            <div class="field full"><label>已确认的方案内容 *</label><textarea name="scheme" required rows="4" maxlength="10000">{{ old('scheme',$project->scheme) }}</textarea></div>
            <div class="field full"><label>备注</label><textarea name="note" rows="2" maxlength="5000">{{ old('note',$project->note) }}</textarea></div>
            <div class="field full"><label class="checkrow"><input type="checkbox" name="confirmed_scheme" value="1" required @checked(old('confirmed_scheme'))> 我已核对专业人员确认的方案，系统仅作登记和日期计算。</label></div>
        </div>
    </section>
    <section class="panel">
        <div class="phead"><h2>{{ $project->exists?'后续排期规则':'独立疗程排期' }}</h2></div>
        <div class="body formgrid" id="schedule-form" data-existing="{{ $project->exists?'1':'0' }}" data-sessions="{{ json_encode(array_values(old('sessions',[])),JSON_UNESCAPED_UNICODE) }}">
            <div class="field"><label>排期方式 *</label><select name="schedule_mode" id="schedule-mode">@foreach(\App\Health\Models\CustomerProject::MODES as $key=>$name)<option value="{{ $key }}" @selected(old('schedule_mode',$project->schedule_mode)===$key)>{{ $name }}</option>@endforeach</select></div>
            @if(!$project->exists)
            <div class="field"><label>计划疗程次数 *</label><input type="number" id="planned-count" name="planned_count" min="1" max="100" required value="{{ old('planned_count',$project->planned_count) }}"></div>
            @else
            <div class="field"><label>当前总疗程次数</label><div>{{ $project->planned_count }} 次（通过追加/取消维护）</div></div>
            @endif
            <div class="field" data-mode="fixed"><label>人工确认的间隔天数 *</label><input id="interval-days" name="interval_days" type="number" min="1" max="3650" value="{{ old('interval_days',$project->interval_days) }}"></div>
            @if(!$project->exists)
            <div class="field" data-mode="fixed"><label>首次预约日期 *</label><input type="date" name="first_date" id="first-date" value="{{ old('first_date') }}"></div>
            <div class="field" data-mode="fixed"><label>统一预约时间（可选）</label><input type="time" name="first_time" id="first-time" value="{{ old('first_time') }}"></div>
            <div class="field full" data-mode="fixed"><div class="schedule-preview" id="fixed-preview">填写首次日期、次数及间隔后预览。</div></div>
            <div class="field full" data-mode="custom"><label>逐次指定预约日期（未确认可留空）</label><div id="custom-sessions"></div><noscript>逐次排期需要启用浏览器 JavaScript。</noscript></div>
            @else
            <div class="field full"><p class="help">修改间隔或排期方式只影响以后根据实际完成日期进行的推算，不会直接覆盖既有预约。已完成历史不改变。</p></div>
            <div class="field full"><label>修改原因 *</label><textarea name="reason" required maxlength="500" rows="2">{{ old('reason') }}</textarea></div>
            @endif
        </div>
        <div class="submitbar"><a class="btn" href="{{ route('health.projects.customer',$customer) }}">取消</a><button class="btn primary">{{ $project->exists?'保存更正':'保存方案并生成疗程' }}</button></div>
    </section>
</form>
@endsection
@push('scripts')
<script src="{{ asset('rui-health/js/project-schedule.js') }}" defer></script>
@endpush
