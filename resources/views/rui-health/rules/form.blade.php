@extends('rui-health.layouts.app')
@section('title',$rule->exists?'编辑随访规则':'新增随访规则')
@section('content')
@php
$offsetText=collect($rule->offsets??[])->map(fn($o)=>$o['value'].\App\Health\Models\FollowupRule::UNITS[$o['unit']])->implode(',');
@endphp
<div class="breadcrumb"><a href="{{ route('health.rules.index') }}">← 返回随访规则</a></div>
<div class="pagehead"><div><h1>{{ $rule->exists?'编辑随访规则':'新增随访规则' }}</h1><p>设置的是业务沟通日期，不是医疗处方或自动治疗建议。</p></div></div>
<form method="post" action="{{ $rule->exists?route('health.rules.update',$rule):route('health.rules.store') }}">@csrf
@if($rule->exists)@method('PUT')<input type="hidden" name="revision" value="{{ $rule->revision }}">@endif
<section class="panel"><div class="phead"><h2>触发与适用范围</h2></div><div class="body formgrid">
<div class="field full"><label>规则名称 *</label><input name="name" required maxlength="150" value="{{ old('name',$rule->name) }}"></div>
<div class="field"><label>起算条件 *</label><select name="trigger">@foreach(\App\Health\Models\FollowupRule::TRIGGERS as $key=>$label)<option value="{{ $key }}" @selected(old('trigger',$rule->trigger)===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label>成交状态 *</label><select name="deal_condition">@foreach(\App\Health\Models\FollowupRule::DEALS as $key=>$label)<option value="{{ $key }}" @selected(old('deal_condition',$rule->deal_condition)===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label>客户来源</label><select name="customer_source"><option value="">不限</option>@foreach(\App\Health\Models\Customer::SOURCES as $key=>$label)<option value="{{ $key }}" @selected(old('customer_source',$rule->customer_source)===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label>业务分类</label><select name="category"><option value="">不限</option>@foreach(\App\Health\Models\Catalog::CATEGORIES as $label)<option value="{{ $label }}" @selected(old('category',$rule->category)===$label)>{{ $label }}</option>@endforeach</select></div>
<div class="field full"><label>限定项目</label><select name="catalog_id"><option value="">不限</option>@foreach($catalogs as $catalog)<option value="{{ $catalog->id }}" @selected((string)old('catalog_id',$rule->catalog_id)===(string)$catalog->id)>{{ $catalog->kind==='test'?'检测':'服务' }} · {{ $catalog->name }}{{ $catalog->enabled?'':'（停用字典）' }}</option>@endforeach</select><p class="help">建档规则不筛选项目；报告日期规则只关联检测项目；留空代表不限。</p></div>
<div class="field"><label>报告人工分类（仅报告规则）</label><select name="result_label"><option value="">不限</option>@foreach(\App\Health\Models\HealthRecord::LABELS as $key=>$label)<option value="{{ $key }}" @selected(old('result_label',$rule->result_label)===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label>报告人工标签（精确匹配）</label><input name="result_tag" maxlength="100" value="{{ old('result_tag',$rule->result_tag) }}"><p class="help">与报告上工作人员确认的标签完全一致，不自动按检测数值归类。</p></div>
</div></section>
<section class="panel"><div class="phead"><h2>周期与停止条件</h2></div><div class="body formgrid">
<div class="field"><label>周期类型 *</label><select name="pattern" id="rule-pattern">@foreach(\App\Health\Models\FollowupRule::PATTERNS as $key=>$label)<option value="{{ $key }}" @selected(old('pattern',$rule->pattern)===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label>起算日期额外延后（天）</label><input name="delay_days" type="number" min="0" max="3650" value="{{ old('delay_days',$rule->delay_days??0) }}"></div>
<div class="field full" data-pattern="offsets"><label>指定偏移（逗号分隔）</label><input name="offset_text" maxlength="500" placeholder="1天,5天,30天 或 1月,2月,3月" value="{{ old('offset_text',$offsetText) }}"><p class="help">0天是起算当日；月和年按日历计算，月底不足则取当月最后一天。</p></div>
<div class="field" data-pattern="interval weekday"><label>重复间隔数</label><input name="interval_value" type="number" min="1" max="3650" value="{{ old('interval_value',$rule->interval_value??1) }}"></div>
<div class="field" data-pattern="interval"><label>间隔单位</label><select name="interval_unit">@foreach(\App\Health\Models\FollowupRule::UNITS as $key=>$label)<option value="{{ $key }}" @selected(old('interval_unit',$rule->interval_unit??'day')===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field" data-pattern="weekday"><label>每隔指定周的星期</label><select name="weekday">@foreach([1=>'一',2=>'二',3=>'三',4=>'四',5=>'五',6=>'六',7=>'日'] as $key=>$label)<option value="{{ $key }}" @selected((int)old('weekday',$rule->weekday??5)===$key)>星期{{ $label }}</option>@endforeach</select></div>
<div class="field" data-pattern="interval"><label>首次日期</label><select name="after_interval"><option value="0" @selected(!old('after_interval',$rule->after_interval))>起算当日</option><option value="1" @selected(old('after_interval',$rule->after_interval))>经过一个间隔后</option></select></div>
<div class="field"><label>最多执行次数（可空）</label><input type="number" min="1" max="10000" name="max_occurrences" value="{{ old('max_occurrences',$rule->max_occurrences) }}"></div>
<div class="field"><label>截止日期（可空）</label><input type="date" name="stop_on" value="{{ old('stop_on',$rule->stop_on?->toDateString()) }}"></div>
<div class="field full"><input type="hidden" name="stop_on_project_end" value="0"><label class="checkrow"><input type="checkbox" name="stop_on_project_end" value="1" @checked(old('stop_on_project_end',$rule->stop_on_project_end))> 项目结束后停止（不适用于需要项目结束后沟通的规则）</label><p class="help">客户停用、去世或项目暂停/取消会停止有效待办，不依赖此配置。</p></div>
</div></section>
<section class="panel"><div class="phead"><h2>提醒对象与启用</h2></div><div class="body formgrid">
<div class="field"><label>提醒对象 *</label><select name="target">@foreach(\App\Health\Models\FollowupRule::TARGETS as $key=>$label)<option value="{{ $key }}" @selected(old('target',$rule->target)===$key)>{{ $label }}</option>@endforeach</select></div><div class="field"><label>预设提醒时刻（不填使用默认）</label><input type="time" name="send_time" value="{{ old('send_time',substr($rule->send_time??'',0,5)) }}"></div>
<div class="field full"><label>规则来源 / 业务说明</label><textarea name="note" rows="4" maxlength="5000">{{ old('note',$rule->note) }}</textarea></div>
<div class="field"><label>状态 *</label><select name="enabled"><option value="0" @selected(!old('enabled',$rule->enabled))>不启用</option><option value="1" @selected(old('enabled',$rule->enabled))>启用</option></select></div>
<div class="field full"><label class="checkrow"><input type="checkbox" name="review_confirm" value="1" @checked(old('review_confirm'))> 启用前，确认范围、周期、起算、停止条件及是否与其他规则重复</label></div>
</div><div class="body hstack"><button class="btn primary" type="submit">保存并预览重算</button><a class="btn" href="{{ route('health.rules.index') }}">返回</a></div></section>
</form>
@endsection
@push('scripts')
<script>
const pattern=document.getElementById('rule-pattern');
function toggleRulePattern(){document.querySelectorAll('[data-pattern]').forEach(el=>{el.hidden=!el.dataset.pattern.split(' ').includes(pattern.value);el.querySelectorAll('input,select').forEach(input=>input.disabled=el.hidden);});}
pattern.addEventListener('change',toggleRulePattern);toggleRulePattern();
</script>
@endpush
