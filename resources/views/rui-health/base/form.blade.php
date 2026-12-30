@extends('rui-health.layouts.app')
@php($label=\App\Health\Http\Controllers\DirectoryController::TABS[$kind])
@section('title',($record->exists?'编辑':'新增').$label)
@section('content')
<div class="breadcrumb"><a href="{{ route('health.base.index',$kind) }}">← 返回{{ $label }}列表</a></div>
<div class="pagehead"><div><h1>{{ $record->exists?'编辑':'新增' }}{{ $label }}</h1><p>停用仅限制新选择，保留已有客户和历史归属。</p></div></div>
<section class="panel form-limit" style="max-width:850px">
    <div class="phead"><h2>{{ $label }}资料</h2></div>
    <form method="POST" action="{{ $record->exists?route('health.base.update',['kind'=>$kind,'id'=>$record->id]):route('health.base.store',$kind) }}">
        @csrf
        @if($record->exists) @method('PUT') @endif
        <div class="body formgrid">
            <div class="field full"><label for="name">{{ $label }}名称 *</label><input id="name" name="name" maxlength="{{ in_array($kind,['services','tests'])?150:100 }}" value="{{ old('name',$record->name) }}" required placeholder="请输入名称"></div>
            @if($kind==='centers')
                <div class="field"><label for="contact">联系人</label><input id="contact" name="contact" maxlength="100" value="{{ old('contact',$record->contact) }}"></div>
                <div class="field"><label for="phone">联系电话</label><input id="phone" type="tel" name="phone" maxlength="32" value="{{ old('phone',$record->phone) }}"></div>
            @elseif($kind==='staff')
                <div class="field"><label for="center_id">所属组织</label><select id="center_id" name="center_id"><option value="">总部</option>@foreach($centers as $center)<option value="{{ $center->id }}" @selected((string)old('center_id',$record->center_id)===(string)$center->id)>{{ $center->name }}{{ $center->enabled?'':'（停用）' }}</option>@endforeach</select></div>
                <div class="field"><label for="phone">联系电话</label><input id="phone" type="tel" name="phone" maxlength="32" value="{{ old('phone',$record->phone) }}"></div>
            @else
                @if($kind==='services')
                    <div class="field"><label for="category">业务板块 *</label><select id="category" name="category" required>@foreach(\App\Health\Models\Catalog::CATEGORIES as $category)<option value="{{ $category }}" @selected(old('category',$record->category??'待确认分类')===$category)>{{ $category }}</option>@endforeach</select></div>
                @else
                    <div class="field"><label>业务板块</label><div style="padding:8px 0">检测</div></div>
                @endif
                <div class="field"><label for="sub_category">细分类型（选填）</label><input id="sub_category" name="sub_category" maxlength="100" value="{{ old('sub_category',$record->sub_category) }}"></div>
                <div class="field"><label for="sample">样本要求</label><input id="sample" name="sample" maxlength="150" value="{{ old('sample',$record->sample) }}"></div>
                <div class="field"><label for="period_label">报告/服务周期（文本说明）</label><input id="period_label" name="period_label" maxlength="100" value="{{ old('period_label',$record->period_label) }}" placeholder="例如 7–10 个工作日"></div>
                <div class="field"><label for="unit">建议单位</label><input id="unit" name="unit" maxlength="32" value="{{ old('unit',$record->unit) }}" placeholder="例如 亿、万、袋"></div>
            @endif
            <div class="field full"><label for="enabled">启用状态 *</label><select id="enabled" name="enabled"><option value="1" @selected((string)(int)old('enabled',$record->enabled??true)==='1')>已启用</option><option value="0" @selected((string)(int)old('enabled',$record->enabled??true)==='0')>已停用</option></select></div>
            @if(in_array($kind,['centers','staff']))
                <div class="field full"><label for="note">备注</label><textarea id="note" name="note" maxlength="1000" rows="3">{{ old('note',$record->note) }}</textarea></div>
            @endif
        </div>
        <div class="submitbar"><a class="btn" href="{{ route('health.base.index',$kind) }}">取消</a><button type="submit" class="btn primary">保存</button></div>
    </form>
</section>
@endsection
