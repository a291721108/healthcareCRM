@extends('rui-health.layouts.app')
@section('title',$customer->exists?'编辑客户':'新增客户')
@section('content')
<div class="breadcrumb"><a href="{{ $customer->exists?route('health.customers.show',$customer):route('health.customers.index') }}">← 返回{{ $customer->exists?'客户详情':'客户列表' }}</a></div>
<div class="pagehead"><div><h1>{{ $customer->exists?'编辑客户':'新增客户' }}</h1><p>基本信息、客户来源、归属中心及负责人。中心和负责人可以稍后分配。</p></div></div>
<section class="panel form-limit">
    <div class="phead"><h2>客户基本信息</h2>@if($customer->exists)<span class="muted">{{ $customer->code }}</span>@endif</div>
    <form action="{{ $customer->exists?route('health.customers.update',$customer):route('health.customers.store') }}" method="POST">
        @csrf
        @if($customer->exists) @method('PUT') @endif
        <div class="body formgrid">
            <div class="field"><label for="name">客户姓名 *</label><input id="name" name="name" maxlength="100" required value="{{ old('name',$customer->name) }}" placeholder="请输入姓名"></div>
            <div class="field"><label for="sex">性别 *</label><select id="sex" name="sex">@foreach(\App\Health\Models\Customer::SEXES as $key=>$label)<option value="{{ $key }}" @selected(old('sex',$customer->sex??'unknown')===$key)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="age">年龄</label><input id="age" type="number" min="0" max="130" name="age" value="{{ old('age',$customer->age) }}" placeholder="选填"></div>
            <div class="field"><label for="birthday">出生日期</label><input id="birthday" name="birthday" type="date" max="{{ today()->toDateString() }}" min="1900-01-01" value="{{ old('birthday',$customer->birthday?->toDateString()) }}"><p class="help">填写出生日期时，详情自动显示周岁；否则显示人工录入年龄。</p></div>
            <div class="field"><label for="phone">手机号 / 联系电话</label><input id="phone" type="tel" name="phone" maxlength="32" value="{{ old('phone',$customer->phone) }}" placeholder="可后续补充"></div>
            <div class="field"><label for="source">客户来源</label><select id="source" name="source">@foreach(\App\Health\Models\Customer::SOURCES as $key=>$label)<option value="{{ $key }}" @selected(old('source',$customer->source??'unknown')===$key)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="center_id">所属中心</label><select id="center_id" name="center_id"><option value="">未分配</option>@foreach($centers as $center)<option value="{{ $center->id }}" @selected((string)old('center_id',$customer->center_id)===(string)$center->id)>{{ $center->name }}{{ $center->enabled?'':'（已停用，历史归属）' }}</option>@endforeach</select></div>
            <div class="field"><label for="staff_id">负责人</label><select id="staff_id" name="staff_id"><option value="">未分配</option>@foreach($staff as $person)<option value="{{ $person->id }}" @selected((string)old('staff_id',$customer->staff_id)===(string)$person->id)>{{ $person->name }} · {{ $person->center?->name??'总部' }}{{ $person->enabled?'':'（已停用）' }}</option>@endforeach</select></div>
            <div class="field"><label for="deal_status">成交状态 *</label><select id="deal_status" name="deal_status">@foreach(\App\Health\Models\Customer::DEALS as $key=>$label)<option value="{{ $key }}" @selected(old('deal_status',$customer->deal_status??'lead')===$key)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label>服务状态</label><div style="padding:8px 0">@include('rui-health.partials.service-badge',['status'=>$customer->service_status??'active'])</div><p class="help">服务状态单独管理，编辑基本信息不会改变服务状态。</p></div>
            <div class="field full">
                <input type="hidden" name="sms_opt_in" value="0">
                <label class="checkrow"><input type="checkbox" name="sms_opt_in" value="1" @checked(old('sms_opt_in',$customer->sms_opt_in)) @disabled(in_array($customer->service_status,['terminated','deceased'],true))> 已取得客户或授权联系人的短信服务提醒授权</label>
                <p class="help">默认不勾选；仅已明确取得授权且手机号有效时，系统才可发送客户提醒；撤销勾选即关闭客户短信。客户已故或终止服务时不能重新授权。</p>
            </div>
            <div class="field full"><label for="note">备注</label><textarea id="note" name="note" maxlength="2000" rows="4" placeholder="录入必要的客户服务备注">{{ old('note',$customer->note) }}</textarea></div>
        </div>
        <div class="submitbar"><a class="btn" href="{{ $customer->exists?route('health.customers.show',$customer):route('health.customers.index') }}">取消</a><button class="btn primary" type="submit">{{ $customer->exists?'保存档案':'保存并建档' }}</button></div>
    </form>
</section>
@endsection
