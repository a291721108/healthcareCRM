@extends('rui-health.layouts.app')
@section('title','导入预览')
@section('content')
<div class="pagehead"><div><h1>导入预览</h1><p>请核对预览后勾选需要新增的客户，有效期至 {{ $batch->expires_at->format('H:i') }}。</p></div><a class="btn" href="{{ route('health.imports.index') }}">重新上传</a></div>
<div class="grid4">
    @foreach([['总行数',count($analysis['rows'])],['可直接新增',$analysis['counts']['ready']],['疑似重复（需确认）',$analysis['counts']['review']],['不可导入',$analysis['counts']['blocked']]] as $item)
        <div class="metric"><div class="metric-head">{{ $item[0] }}</div><div class="value">{{ $item[1] }}</div></div>
    @endforeach
</div>
<section class="panel" style="margin-top:18px">
    <div class="phead"><div><h2>字段映射</h2><p>按表头名称自动映射；未映射字段不会保存。</p></div></div>
    <div class="body hstack">
        @foreach($analysis['mapped'] as $m)<span class="badge green">{{ $m['label'] }} → {{ \App\Health\Services\CustomerImportService::COLUMNS[$m['field']][0] }}</span>@endforeach
        @foreach($analysis['unknown'] as $m)<span class="badge orange">忽略第{{ $m['column'] }}列：{{ $m['label'] }}</span>@endforeach
    </div>
</section>
@php($defaultSelected=array_column(array_filter($analysis['rows'],fn($r)=>$r['status']==='ready'),'line'))
@php($selectedLines=array_map('strval',array_filter((array)old('selected',$defaultSelected),'is_scalar')))
<form method="POST" action="{{ route('health.imports.commit',$batch->token) }}">@csrf
    <section class="panel">
        <div class="phead"><div><h2>逐行核对</h2><p>默认只勾选可直接新增的行；疑似重复请核实身份后单独勾选。</p></div><button type="button" id="toggle-ready" class="btn small">全选 / 取消可新增行</button></div>
        <div class="tablewrap"><table class="table import-table"><thead><tr><th>选择</th><th>源行号</th><th>姓名 / 联系电话</th><th>性别 / 年龄 / 生日</th><th>中心 / 负责人</th><th>来源 / 成交状态</th><th>校验结果</th></tr></thead><tbody>
        @foreach($analysis['rows'] as $r)
        <tr><td>@if($r['status']!=='blocked')<input type="checkbox" data-status="{{ $r['status'] }}" name="selected[]" value="{{ $r['line'] }}" @checked(in_array((string)$r['line'],$selectedLines,true)) aria-label="选择第{{ $r['line'] }}行">@else — @endif</td>
        <td>{{ $r['line'] }}</td><td><strong>{{ $r['data']['name']?:'未填写' }}</strong><div class="muted">{{ $r['data']['phone']??'无联系方式' }}</div></td><td>{{ \App\Health\Models\Customer::SEXES[$r['data']['sex']] }} / {{ $r['data']['age']??'—' }}<div class="muted">{{ $r['data']['birthday']??'—' }}</div></td>
        <td>{{ $r['center']?:'未分配' }}<div class="muted">{{ $r['staff']?:'未分配' }}</div></td><td>{{ \App\Health\Models\Customer::SOURCES[$r['data']['source']] }}<div class="muted">{{ \App\Health\Models\Customer::DEALS[$r['data']['deal_status']] }}</div></td>
        <td><span class="badge {{ $r['status']==='ready'?'green':($r['status']==='review'?'orange':'red') }}">{{ ['ready'=>'可新增','review'=>'人工核对','blocked'=>'不可导入'][$r['status']] }}</span>
        @foreach($r['errors'] as $msg)<div class="stats-warning">{{ $msg }}</div>@endforeach
        @foreach($r['warnings'] as $msg)<div class="muted">{{ $msg }}</div>@endforeach</td></tr>
        @endforeach
        </tbody></table></div>
        <div class="body">
            @if($analysis['counts']['review'])<label class="checkrow"><input type="checkbox" name="accept_review" value="1" @checked(old('accept_review'))> 我已逐条核对所勾选的疑似重复行，确认确实为不同客户。</label>@endif
            @if($analysis['unknown'])<label class="checkrow"><input type="checkbox" name="accept_unknown" value="1" @checked(old('accept_unknown')) required> 我确认忽略上方未映射字段。</label>@endif
            <label class="checkrow"><input type="checkbox" name="confirm" value="1" required> 确认仅新增所选档案，自动随访冻结，短信授权关闭。</label>
            <div class="hstack" style="margin-top:16px"><button class="btn primary" @disabled($analysis['counts']['ready']+$analysis['counts']['review']===0)>确认新增所选客户</button><a class="btn" href="{{ route('health.imports.index') }}">取消 / 重新上传</a></div>
        </div>
    </section>
</form>
@endsection
@push('scripts')
<script>
document.getElementById('toggle-ready').addEventListener('click',function(){
    const inputs=Array.from(document.querySelectorAll('input[data-status="ready"]'));
    const next=inputs.some(x=>!x.checked); inputs.forEach(x=>x.checked=next);
});
</script>
@endpush
