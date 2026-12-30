@extends('rui-health.layouts.app')
@section('title',$item->exists?'更正检测指标':'录入检测指标')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.records.show',[$customer,$record]) }}">← 返回报告</a></div>
<div class="pagehead"><div><h1>{{ $item->exists?'更正指标':'录入指标' }}</h1><p>{{ $customer->name }}　·　{{ $record->title }}　·　{{ $record->report_date->toDateString() }}</p></div><a class="btn" target="_blank" rel="noopener" href="{{ route('health.indicators.create') }}">新增指标字典</a></div>
<section class="panel form-limit">
    <div class="phead"><h2>检测结果</h2></div>
    <form method="post" action="{{ $item->exists?route('health.records.items.update',[$customer,$record,$item]):route('health.records.items.store',[$customer,$record]) }}">
        @csrf
        @if($item->exists) @method('PUT') @endif
        <div class="body formgrid">
            <div class="field full"><label>标准指标 *</label><input id="indicator-filter" placeholder="输入指标名称、编码或别名筛选下拉列表"><select name="indicator_id" id="indicator-select" required><option value="">请选择标准指标</option>@foreach($indicators as $indicator)<option value="{{ $indicator->id }}" data-search="{{ $indicator->name.' '.$indicator->code.' '.$indicator->aliases }}" data-unit="{{ $indicator->suggested_unit }}" @selected((string)old('indicator_id',$item->indicator_id)===(string)$indicator->id)>{{ $indicator->name }}（{{ $indicator->code }}）{{ $indicator->enabled?'':' · 已停用' }}</option>@endforeach</select><p class="help">同一指标请统一映射到同一个编码。新增字典后刷新本页面。</p></div>
            <div class="field"><label>报告指标原名（选填）</label><input name="raw_name" maxlength="150" value="{{ old('raw_name',$item->raw_name) }}"></div>
            <div class="field"><label>检测结果原文 *</label><input name="raw_result" required maxlength="255" value="{{ old('raw_result',$item->raw_result) }}" placeholder="数值、阴性、阳性或不等式"></div>
            <div class="field"><label>实际单位</label><input name="unit" id="actual-unit" maxlength="50" value="{{ old('unit',$item->unit) }}" placeholder="按报告原文填写"><p id="unit-hint" class="help">建议单位仅作字典提示，不自动填充。没有单位时可手填“无单位”；未知留空。</p></div>
            <div class="field"><label>参考范围原文</label><input name="reference_text" maxlength="255" value="{{ old('reference_text',$item->reference_text) }}" placeholder="按报告原文填写"></div>
            <div class="field"><label>本次参考下限</label><input name="reference_low" inputmode="decimal" value="{{ old('reference_low',\App\Health\Services\HealthDecimal::clean($item->reference_low)) }}" placeholder="普通数值，未知留空"></div>
            <div class="field"><label>本次参考上限</label><input name="reference_high" inputmode="decimal" value="{{ old('reference_high',\App\Health\Services\HealthDecimal::clean($item->reference_high)) }}" placeholder="普通数值，未知留空"></div>
            <div class="field full"><p class="help">数值界限按包含端点处理。复杂范围、分类阈值或不等式不拆成数值界限，只保存原文。数值计算支持最多10位整数、8位小数。</p></div>
            <div class="field full"><label>备注</label><textarea name="note" rows="3" maxlength="2000">{{ old('note',$item->note) }}</textarea></div>
            @if($item->exists)
            <div class="field full"><label>更正原因 *</label><textarea name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea></div>
            @endif
        </div>
        <div class="submitbar"><a class="btn" href="{{ route('health.records.show',[$customer,$record]) }}">取消</a>@if(!$item->exists)<button class="btn" name="continue" value="1">保存并继续录入</button>@endif<button class="btn primary">保存</button></div>
    </form>
</section>
@endsection
@push('scripts')
<script src="{{ asset('rui-health/js/report-entry.js') }}" defer></script>
@endpush
