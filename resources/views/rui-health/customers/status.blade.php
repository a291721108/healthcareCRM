@extends('rui-health.layouts.app')
@section('title','变更服务状态')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.customers.show',$customer) }}">← 返回客户详情</a></div>
<div class="pagehead"><div><h1>变更服务状态</h1><p>{{ $customer->name }} · {{ $customer->code }}</p></div></div>
<section class="panel form-limit" style="max-width:780px">
    <div class="phead"><h2>状态确认</h2><div>当前：@include('rui-health.partials.service-badge',['status'=>$customer->service_status])</div></div>
    <form method="POST" action="{{ route('health.customers.status.update',$customer) }}">
        @csrf @method('PUT')
        <div class="body">
            <div class="stopalert">暂停、终止服务或标记已故后，该客户的全部后续服务通知应停发。未提交的短信和重试将在同事务中取消；已提交平台的短信无法保证撤回。恢复须人工核对日期。历史客户档案继续保留。</div>
            @php($preselected=old('service_status',request('next','')))
            <div class="formgrid">
                <div class="field"><label for="service_status">新服务状态 *</label><select id="service_status" name="service_status" required><option value="">请选择新状态</option>@foreach(\App\Health\Models\Customer::SERVICES as $key=>$label)@if($key!==$customer->service_status)<option value="{{ $key }}" @selected($preselected===$key)>{{ $label }}</option>@endif @endforeach</select></div>
                <div class="field"><label for="status_on">人工确认日期 *</label><input id="status_on" type="date" name="status_on" required max="{{ today()->toDateString() }}" value="{{ old('status_on',today()->toDateString()) }}"></div>
                <div class="field full" id="deceased-block"><label for="deceased_on">去世日期（如已知，可选）</label><input id="deceased_on" type="date" name="deceased_on" max="{{ today()->toDateString() }}" value="{{ old('deceased_on') }}"></div>
                <div class="field full"><label for="reason">变更原因 *</label><textarea id="reason" name="reason" required maxlength="500" rows="4" placeholder="例如：暂时失联、本人暂停服务、已人工核实情况或误标更正">{{ old('reason') }}</textarea></div>
                <div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 我已人工确认状态变更，并知悉其将影响后续所有项目与通知。恢复服务时，须重新确认提醒和未完成安排，不补发历史过期通知。</label></div>
            </div>
        </div>
        <div class="submitbar"><a class="btn" href="{{ route('health.customers.show',$customer) }}">取消</a><button class="btn danger" type="submit">确认状态变更</button></div>
    </form>
</section>
@endsection
@push('scripts')
<script>
(() => {
  const select=document.querySelector('#service_status'),block=document.querySelector('#deceased-block'),date=document.querySelector('#deceased_on');
  function refresh(){const show=select.value==='deceased';block.hidden=!show;date.disabled=!show;}
  select.addEventListener('change',refresh);refresh();
})();
</script>
@endpush
