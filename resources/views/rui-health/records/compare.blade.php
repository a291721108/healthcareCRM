@extends('rui-health.layouts.app')
@section('title','历次指标对比')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.records.customer',$customer) }}">← {{ $customer->name }} · 健康档案</a></div>
<div class="pagehead"><div><h1>历次指标对比</h1><p>{{ $customer->name }} · 选择最多 10 份报告，可按指标查看原文、参考范围、数值变化。</p></div></div>
<section class="panel">
    <div class="phead"><h2>选择报告（默认最近 3 份）</h2></div>
    <form method="get" action="{{ route('health.records.compare',$customer) }}">
        <div class="body comparison-select">
            @forelse($all as $r)
            <label class="comparison-option"><input type="checkbox" name="report_ids[]" value="{{ $r->id }}" @checked(in_array($r->id,$ids))><div><strong>{{ $r->report_date->toDateString() }} · {{ $r->title }}</strong><div class="muted">{{ $r->institution??'未填机构' }}　{{ $r->dateKind() }}：{{ $r->effectiveDate() }}</div></div></label>
            @empty
            <p class="muted">暂无报告，先录入报告和指标。</p>
            @endforelse
        </div>
        <div class="submitbar"><button class="btn primary" @disabled($all->isEmpty())>生成对比</button></div>
    </form>
</section>
<div class="alert">仅同一标准指标、同一实际单位、同一机构、相同参考界限及日期类型的数值才计算差值。无界限、未知单位、不等式或定性结果只展示原始信息。数值升降不代表病情改善或恶化。</div>
@if($selected->isNotEmpty())
<section class="panel">
    <div class="phead"><h2>指标对比表</h2><span class="muted">已选 {{ $selected->count() }} 份报告</span></div>
    <div class="tablewrap"><table class="table comparison-table">
        <thead><tr><th class="compare-sticky">标准指标 / 单位</th>@foreach($selected as $r)<th><div>{{ $r->effectiveDate() }}</div><div class="muted">{{ $r->dateKind() }} · {{ $r->institution??'未知机构' }}</div><a class="link" href="{{ route('health.records.show',[$customer,$r]) }}">{{ $r->title }}</a></th>@endforeach</tr></thead>
        <tbody>
        @forelse($rows as $row)
        <tr>
            <td class="compare-sticky"><b>{{ $row['indicator']->name }}</b><div class="muted">{{ $row['indicator']->code }} · {{ $row['unit']?:'未知单位' }}</div></td>
            @foreach($selected as $r)
            <td>
                @if(isset($row['cells'][$r->id]))
                @php($cell=$row['cells'][$r->id])
                @php($item=$cell['item'])
                <div class="result-text flag-{{ $item->flag() }}">{{ $item->raw_result }}</div>
                <span class="result-tag flag-{{ $item->flag() }}">{{ $item->flagLabel() }}</span>
                <div class="muted">参考：{{ $item->reference_text?:$item->bounds() }}</div>
                @if($item->reference_text)<div class="muted">界限：{{ $item->bounds() }}</div>@endif
                @if($cell['comparison'])
                    <div class="compare-diff">{{ $cell['comparison']['date']?'较 '.$cell['comparison']['date'].'：':'' }}{{ $cell['comparison']['text'] }}</div>
                @endif
                @else
                <span class="muted">未录入</span>
                @endif
            </td>
            @endforeach
        </tr>
        @empty
        <tr><td class="empty" colspan="{{ $selected->count()+1 }}">所选报告还没有指标明细。</td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
<section class="panel">
    <div class="phead"><div><h2>指标变化趋势</h2><p>按相同条件分别绘制，原始值不补零。</p></div></div>
    <div class="body trend-grid">
    @php($hasTrend=false)
    @foreach($rows as $row)
      @foreach($row['trends'] as $trend)
        @php($hasTrend=true)
        <article class="trend-card">
            <h3>{{ $row['indicator']->name }}（{{ $row['unit'] }}）</h3>
            <p class="muted">{{ $trend['institution'] }} · {{ $trend['date_kind'] }} · {{ $trend['bounds'] }} {{ $trend['reference_text'] }}</p>
            <canvas class="health-trend" width="580" height="200" data-points="{{ json_encode($trend['points'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) }}" aria-label="数值趋势图"></canvas>
            <div class="trend-values">@foreach($trend['points'] as $point)<span>{{ $point['date'] }}：<b>{{ $point['label'] }}</b></span>@endforeach</div>
        </article>
      @endforeach
    @endforeach
    @if(!$hasTrend)<p class="muted">当前没有至少两个不同日期且满足可比条件的数值；请查看上面的原始报告数据。</p>@endif
    </div>
</section>
@endif
@endsection
@push('scripts')
<script src="{{ asset('rui-health/js/report-charts.js') }}" defer></script>
@endpush
