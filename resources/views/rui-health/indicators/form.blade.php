@extends('rui-health.layouts.app')
@section('title',$indicator->exists?'编辑检测指标':'新增检测指标')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.indicators.index') }}">← 返回检测指标字典</a></div>
<div class="pagehead"><div><h1>{{ $indicator->exists?'编辑':'新增' }}检测指标</h1><p>指标含义应由工作人员核实，尤其是缩写相同的不同检测指标。</p></div></div>
<section class="panel form-limit"><div class="phead"><h2>指标资料</h2></div>
    <form method="post" action="{{ $indicator->exists?route('health.indicators.update',$indicator):route('health.indicators.store') }}">
        @csrf
        @if($indicator->exists) @method('PUT') @endif
        <div class="body formgrid">
            <div class="field"><label>标准编码 *</label><input name="code" required maxlength="64" value="{{ old('code',$indicator->code) }}" placeholder="如 CREA"><p class="help">已有报告引用的编码不能修改。</p></div>
            <div class="field"><label>标准名称 *</label><input name="name" required maxlength="150" value="{{ old('name',$indicator->name) }}"></div>
            <div class="field"><label>分类</label><input name="category" maxlength="100" value="{{ old('category',$indicator->category) }}" placeholder="如肾功能"></div>
            <div class="field"><label>建议单位</label><input name="suggested_unit" maxlength="50" value="{{ old('suggested_unit',$indicator->suggested_unit) }}"></div>
            <div class="field full"><label>别名/原报告用名</label><textarea name="aliases" maxlength="500" rows="3">{{ old('aliases',$indicator->aliases) }}</textarea></div>
            <div class="field"><label>启用状态</label><select name="enabled"><option value="1" @selected((int)old('enabled',$indicator->enabled??true)===1)>启用</option><option value="0" @selected((int)old('enabled',$indicator->enabled??true)===0)>停用</option></select></div>
        </div>
        <div class="submitbar"><a class="btn" href="{{ route('health.indicators.index') }}">取消</a><button class="btn primary">保存</button></div>
    </form>
</section>
@endsection
