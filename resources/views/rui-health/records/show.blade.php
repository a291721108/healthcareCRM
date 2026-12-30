@extends('rui-health.layouts.app')
@section('title','报告详情')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.records.customer',$customer) }}">← {{ $customer->name }} · 历次健康档案</a></div>
<div class="pagehead"><div><h1>{{ $record->title }}</h1><p>{{ $customer->name }}　·　{{ $record->report_date->toDateString() }}</p></div><div class="hstack"><a class="btn" href="{{ route('health.records.compare',$customer) }}">历次指标对比</a><a class="btn" href="{{ route('health.records.edit',[$customer,$record]) }}">更正报告</a><a class="btn primary" href="{{ route('health.records.items.create',[$customer,$record]) }}">＋ 录入指标</a></div></div>
<section class="panel">
    <div class="phead"><h2>报告资料</h2><span class="badge">{{ \App\Health\Models\HealthRecord::LABELS[$record->result_label] }}</span></div>
    <div class="body details-grid">
        @foreach(['报告日期'=>$record->report_date->toDateString(),'检测日期'=>$record->test_date?->toDateString()??'未填写','检测机构'=>$record->institution??'未填写','来源'=>\App\Health\Models\HealthRecord::SOURCES[$record->source],'检测项目'=>$record->catalog?->name??'无','随访规则标签'=>$record->result_tag,'病史'=>$record->history,'身体情况'=>$record->physical_condition,'异常指标及原文'=>$record->abnormal_summary,'备注'=>$record->note] as $label=>$value)
        <div class="kv {{ in_array($label,['病史','身体情况','异常指标及原文','备注'])?'full':'' }}"><span class="muted">{{ $label }}</span><div class="v">{{ $value?:'—' }}</div></div>
        @endforeach
    </div>
</section>
<section class="panel">
    <div class="phead"><h2>体检报告附件（{{ $record->attachments->count() }} 份）</h2></div>
    <div class="body">
        @forelse($record->attachments as $attachment)
        <div class="schedrow"><div class="info"><strong>{{ $attachment->original_name }}</strong><div class="muted">{{ number_format($attachment->size/1024,1) }} KB　{{ $attachment->created_at->format('Y-m-d H:i') }}</div></div><a class="btn" href="{{ route('health.records.attachments.download',[$customer,$record,$attachment]) }}">下载原件</a></div>
        @empty
        <p class="muted">暂无附件。</p>
        @endforelse
        <form class="upload-box" method="post" enctype="multipart/form-data" action="{{ route('health.records.attachments.store',[$customer,$record]) }}">
            @csrf
            <label>上传 PDF、JPG、PNG、WEBP（每份 ≤ 20MB，本次最多 8 份）</label>
            <div class="hstack"><input type="file" required multiple name="attachments[]" accept=".pdf,.jpg,.jpeg,.png,.webp"><button class="btn primary">上传附件</button></div>
            <p class="help">追加保存，不覆盖已有报告附件。文件不对外公开。</p>
        </form>
    </div>
</section>
<section class="panel">
    <div class="phead"><div><h2>检测指标明细（{{ $record->items->count() }} 项）</h2><p>根据本次人工录入的参考界限标记，非诊断结论。</p></div><a class="btn primary" href="{{ route('health.records.items.create',[$customer,$record]) }}">＋ 录入指标</a></div>
    <div class="tablewrap"><table class="table">
        <thead><tr><th>标准指标</th><th>报告原名 / 结果</th><th>实际单位</th><th>本次参考范围</th><th>标记</th><th>备注</th><th>操作</th></tr></thead>
        <tbody>
        @forelse($record->items as $item)
        <tr>
            <td><strong>{{ $item->indicator->name }}</strong><div class="muted">{{ $item->indicator->code }}</div></td>
            <td><span class="muted">{{ $item->raw_name?:'—' }}</span><div class="result-text flag-{{ $item->flag() }}">{{ $item->raw_result }}</div></td>
            <td>{{ $item->unit?:'未填写' }}</td><td>{{ $item->reference_text?:'—' }}<div class="muted">{{ $item->bounds() }}</div></td>
            <td><span class="result-tag flag-{{ $item->flag() }}">{{ $item->flagLabel() }}</span></td><td>{{ $item->note?:'—' }}</td>
            <td><a class="link" href="{{ route('health.records.items.edit',[$customer,$record,$item]) }}">更正</a>
                @if($item->revisions->isNotEmpty())
                <details class="record-history"><summary>历史 {{ $item->revisions->count() }}</summary>
                    @foreach($item->revisions->sortByDesc('id') as $rev)
                    <div><strong>{{ $rev->created_at->format('Y-m-d H:i') }}</strong><div>旧指标：{{ $rev->previous_data['indicator_name']??'—' }}（{{ $rev->previous_data['indicator_code']??'—' }}）</div><div>原名：{{ $rev->previous_data['raw_name']??'—' }}</div><div>旧结果：{{ $rev->previous_data['raw_result']??'—' }} {{ $rev->previous_data['unit']??'' }}</div><div>参考原文：{{ $rev->previous_data['reference_text']??'—' }}</div><div>界限：{{ $rev->previous_data['reference_low']??'—' }} ~ {{ $rev->previous_data['reference_high']??'—' }}</div><div>备注：{{ $rev->previous_data['note']??'—' }}</div><div>原因：{{ $rev->reason }}</div></div>
                    @endforeach
                </details>
                @endif
            </td>
        </tr>
        @empty
        <tr><td colspan="7" class="empty">尚未录入结构化指标，可点击「录入指标」。</td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
@if($revisions->isNotEmpty())
<section class="panel"><div class="phead"><h2>报告信息更正历史</h2></div>
    <div class="body">
    @foreach($revisions as $revision)
      <details class="record-history"><summary>{{ $revision->created_at->format('Y-m-d H:i') }} · {{ $revision->reason }}</summary>
      <div class="details-grid">
      @foreach(['title'=>'报告名称','report_date'=>'报告日期','test_date'=>'检测日期','source'=>'来源','institution'=>'机构','catalog_id'=>'检测项目ID','result_label'=>'结果分类键','result_tag'=>'随访规则标签','history'=>'病史','physical_condition'=>'身体情况','abnormal_summary'=>'异常指标','note'=>'备注'] as $key=>$label)
      <div class="kv"><span class="muted">{{ $label }}</span><div class="v">{{ $revision->previous_data[$key]??'—' }}</div></div>
      @endforeach
      </div></details>
    @endforeach
    </div>
</section>
@endif
@endsection
