@extends('rui-health.layouts.app')
@section('title',$record->exists?'更正报告':'新增报告')
@section('content')
<div class="breadcrumb"><a href="{{ $record->exists?route('health.records.show',[$customer,$record]):route('health.records.customer',$customer) }}">← 返回健康档案</a></div>
<div class="pagehead"><div><h1>{{ $record->exists?'更正报告':'新增报告' }}</h1><p>{{ $customer->name }} · {{ $customer->center?->name??'未分配中心' }}。保存后上传附件及录入具体指标。</p></div></div>
<section class="panel form-limit">
    <div class="phead"><h2>报告信息</h2></div>
    <form method="post" action="{{ $record->exists?route('health.records.update',[$customer,$record]):route('health.records.store',$customer) }}">
        @csrf
        @if($record->exists) @method('PUT') @endif
        <div class="body formgrid">
            <div class="field"><label>报告名称 *</label><input required maxlength="150" name="title" value="{{ old('title',$record->title) }}" placeholder="如综合体检报告"></div>
            <div class="field"><label>报告日期 *</label><input type="date" required name="report_date" max="{{ today()->toDateString() }}" value="{{ old('report_date',$record->report_date?->toDateString()) }}"></div>
            <div class="field"><label>检测日期</label><input type="date" name="test_date" max="{{ today()->toDateString() }}" value="{{ old('test_date',$record->test_date?->toDateString()) }}"><p class="help">同一系列报告对比请尽量填写实际检测日。</p></div>
            <div class="field"><label>检测机构</label><input name="institution" maxlength="180" value="{{ old('institution',$record->institution) }}" placeholder="请输入报告机构全称"></div>
            <div class="field"><label>报告来源 *</label><select name="source">@foreach(\App\Health\Models\HealthRecord::SOURCES as $key=>$label)<option value="{{ $key }}" @selected(old('source',$record->source)===$key)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label>检测项目（选填）</label><select name="catalog_id"><option value="">不关联 / 综合体检</option>@foreach($catalogs as $catalog)<option value="{{ $catalog->id }}" @selected((string)old('catalog_id',$record->catalog_id)===(string)$catalog->id)>{{ $catalog->name }}{{ $catalog->enabled?'':'（已停用）' }}</option>@endforeach</select></div>
            <div class="field full"><label>报告结果分类（人工确认）</label><select name="result_label">@foreach(\App\Health\Models\HealthRecord::LABELS as $key=>$label)<option value="{{ $key }}" @selected(old('result_label',$record->result_label)===$key)>{{ $label }}</option>@endforeach</select><p class="help">不根据分值或单项指标自动判定报告结论。</p></div>
            <div class="field full"><label>随访规则人工标签（可选）</label><input name="result_tag" maxlength="100" value="{{ old('result_tag',$record->result_tag) }}" placeholder="与随访规则的人工标签完全一致"><p class="help">由工作人员核实后录入，系统不计算诊断类别。</p></div>
            @foreach(['history'=>'病史','physical_condition'=>'身体情况 / 体检情况','abnormal_summary'=>'异常指标及报告原文','note'=>'备注'] as $key=>$label)
              <div class="field full"><label>{{ $label }}</label><textarea name="{{ $key }}" rows="3" maxlength="10000" placeholder="可直接录入原报告相关文字">{{ old($key,$record->$key) }}</textarea></div>
            @endforeach
            @if($record->exists)
            <div class="field full"><label>更正原因 *</label><textarea name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea><p class="help">原始信息保留于更正历史。</p></div>
            @endif
        </div>
        <div class="submitbar"><a class="btn" href="{{ route('health.records.customer',$customer) }}">取消</a><button class="btn primary">保存{{ $record->exists?'更正':'报告' }}</button></div>
    </form>
</section>
@endsection
