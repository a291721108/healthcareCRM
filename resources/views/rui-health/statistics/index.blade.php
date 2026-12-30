@extends('rui-health.layouts.app')
@section('title','统计报表')
@section('content')
<div class="pagehead">
    <div><h1>统计报表</h1><p>按实际出库日期或实际执行日期汇总 · {{ $range[0] }} 至 {{ $range[1] }}</p></div>
    <div class="hstack"><a class="btn" href="{{ route('health.reports.export',array_merge($f,['format'=>'csv'])) }}">导出 CSV</a><a class="btn primary" href="{{ route('health.reports.export',array_merge($f,['format'=>'xlsx'])) }}">导出 Excel</a></div>
</div>
<div class="grid4">
    @foreach([[$f['view']==='completed'?'实际完成次数':'实际出库次数',$totals->total,'次'],['涉及客户',$totals->customers,'人'],['涉及已记录中心',$totals->centers,'个'],['数量 / 单位待核对',$totals->missing??0,'条']] as $metric)
    <div class="metric"><div class="metric-head">{{ $metric[0] }}<span class="symbol">{{ $metric[2] }}</span></div><div class="value">{{ number_format((int)$metric[1]) }}</div></div>
    @endforeach
</div>
<section class="panel" style="margin-top:18px">
    <div class="tabs">@foreach($views as $key=>$label)
        <a class="{{ $f['view']===$key?'active':'' }}" href="{{ route('health.reports.index',array_merge(\Illuminate\Support\Arr::except($f,['type','unit']),['view'=>$key])) }}">{{ $label }}</a>
    @endforeach</div>
    <form class="filters stats-filters" method="GET" action="{{ route('health.reports.index') }}">
        <input type="hidden" name="view" value="{{ $f['view'] }}">
        <label>年份<input type="number" name="year" min="1900" max="2099" required value="{{ $f['year'] }}"></label>
        <label>月份<select name="month"><option value="">全年</option>@foreach(range(1,12) as $m)<option value="{{ $m }}" @selected($f['month']===$m)>{{ $m }}月</option>@endforeach</select></label>
        <label>记录中心<select name="center_id"><option value="">全部中心</option><option value="unrecorded" @selected(($f['center_id']??'')==='unrecorded')>未记录中心</option>@foreach($centers as $c)<option value="{{ $c->id }}" @selected((string)($f['center_id']??'')===(string)$c->id)>{{ $c->name }}{{ $c->enabled?'':'（停用）' }}</option>@endforeach</select></label>
        <label>项目<select name="catalog_id"><option value="">全部项目</option>@foreach($catalogs as $c)<option value="{{ $c->id }}" @selected((string)($f['catalog_id']??'')===(string)$c->id)>{{ $c->name }}</option>@endforeach</select></label>
        <label class="wide">客户<input name="q" placeholder="姓名 / 编号 / 手机号" value="{{ $f['q']??'' }}"></label>
        <label>{{ $f['view']==='completed'?'实际服务项目':'细胞类型' }}<input name="type" placeholder="精确名称（可空）" value="{{ $f['type']??'' }}"></label>
        <label>单位<input name="unit" placeholder="精确单位（可空）" value="{{ $f['unit']??'' }}"></label>
        <div class="hstack"><button class="btn primary">查询</button><a class="btn" href="{{ route('health.reports.index',['view'=>$f['view']]) }}">重置</a></div>
    </form>
    <div class="phead"><div><h2>{{ $views[$f['view']] }}</h2><p>
    @if($f['view']==='annual')每位客户一行，按月显示细胞类型 × 出库次数，包含已故或已终止客户的真实历史。
    @elseif(in_array($f['view'],['matrix','center'],true))按记录中心、项目、细胞类型和实际数量单位分别统计，次数和数量独立计算。横向滚动查看各月。
    @elseif($f['view']==='completed')仅已明确确认完成、具有实际日期的记录，不要求已出库。
    @else仅已确认出库且具有出库日期的记录，不把出库等同于回输完成。
    @endif</p></div><span class="muted">{{ $rows->total() }} {{ in_array($f['view'],['annual','matrix','center'],true)?'组':'条' }}</span></div>

    <div class="tablewrap stats-scroll">
        @if($f['view']==='annual')
        <table class="table stats-matrix stats-annual">
            <thead><tr><th class="sticky-col">客户 / 编号</th>@foreach($months as $m)<th>{{ $m }}月</th>@endforeach<th>合计次数</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
            <tr><td class="sticky-col"><a class="name" href="{{ route('health.customers.show',$r->customer_id) }}">{{ $r->customer_name }}</a><span class="code">{{ $r->customer_code }}</span></td>
                @foreach($months as $m)<td>@forelse($r->months[$m]??[] as $item)<div class="month-type">{{ $item }}</div>@empty<span class="muted">—</span>@endforelse</td>@endforeach
                <td class="sum-cell">{{ $r->total_count }}</td>
            </tr>
            @empty<tr><td colspan="{{ count($months)+2 }}" class="empty">此查询范围内暂无实际出库记录。</td></tr>@endforelse
            </tbody>
        </table>
        @elseif(in_array($f['view'],['matrix','center'],true))
        <table class="table stats-matrix">
            <thead><tr>@if($f['view']==='matrix')<th class="sticky-col">客户 / 编号</th>@endif<th>记录中心</th><th>项目 / 细胞类型</th><th>单位</th>@foreach($months as $m)<th>{{ $m }}月</th>@endforeach<th>合计</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
            <tr>@if($f['view']==='matrix')<td class="sticky-col"><a class="name" href="{{ route('health.customers.show',$r->customer_id) }}">{{ $r->customer_name }}</a><span class="code">{{ $r->customer_code }}</span></td>@endif
                <td>{{ $r->center_name??'未记录' }}</td><td><b>{{ $r->project_name }}</b><div class="muted">{{ $r->cell_type?:'类型未记录' }}</div></td><td>{{ $r->outbound_unit?:'未记录' }}</td>
                @foreach($months as $m)
                    @php($prefix='m'.sprintf('%02d',$m))
                    @php($count=(int)$r->{$prefix.'_count'})
                    <td>@if($count)<strong>{{ $count }}次</strong><div class="muted">{{ $stats->quantity($r->{$prefix.'_quantity'})??'—' }}</div>@if($r->{$prefix.'_missing'})<small class="stats-warning">{{ $r->{$prefix.'_missing'} }}条待核对</small>@endif @else<span class="muted">—</span>@endif</td>
                @endforeach
                <td class="sum-cell">{{ $r->total_count }}次<div>{{ $stats->quantity($r->total_quantity)??'—' }}</div>@if($r->missing)<small class="stats-warning">{{ $r->missing }}条待核对</small>@endif</td>
            </tr>
            @empty<tr><td colspan="{{ count($months)+($f['view']==='matrix'?5:4) }}" class="empty">此查询范围内暂无实际出库数据。</td></tr>@endforelse
            </tbody>
        </table>
        @else
        <table class="table stats-detail">
            <thead><tr><th>客户 / 编号</th><th>记录中心</th><th>项目 / 疗程</th>@if($f['view']==='completed')<th>实际日期 / 时间</th><th>实际服务</th><th>实际数量 / 单位</th><th>回输方式 / 地点</th><th>出库状态</th>@else<th>出库日期 / 取细胞时间</th><th>细胞类型</th><th>出库数量 / 单位</th><th>标本来源</th><th>实际执行状态</th>@endif<th>操作</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
            <tr><td><a class="name" href="{{ route('health.customers.show',$r->customer_id) }}">{{ $r->customer_name }}</a><span class="code">{{ $r->customer_code }}</span></td>
            <td>{{ $r->center_name??'未记录' }}</td><td>{{ $r->project_name }}<div class="muted">第{{ $r->sequence }}次</div></td>
            @if($f['view']==='completed')
                <td>{{ $r->actual_on }}<div class="muted">{{ $r->actual_time??'—' }}</div></td><td>{{ $r->actual_service_name??'—' }}</td><td>{{ $stats->quantity($r->actual_quantity)??'—' }} {{ $r->actual_unit }}</td><td>{{ $r->infusion_method??'—' }}<div class="muted">{{ $r->location??'—' }}</div></td><td>{{ \App\Health\Models\ServiceRecord::OUTBOUND[$r->outbound_status]??$r->outbound_status }}</td>
            @else
                <td>{{ $r->outbound_on }}<div class="muted">{{ $r->pickup_time??'待定' }}</div></td><td>{{ $r->cell_type??'—' }}</td><td>{{ $stats->quantity($r->outbound_quantity)??'—' }} {{ $r->outbound_unit }}</td><td>{{ $r->sample_source??'—' }}</td><td>{{ \App\Health\Models\ServicePlan::STATUSES[$r->plan_status]??$r->plan_status }}<div class="muted">{{ $r->actual_on }}</div></td>
            @endif
            <td><a class="link" href="{{ route('health.executions.show',[$r->customer_id,$r->customer_project_id,$r->service_plan_id]) }}">查看记录</a></td></tr>
            @empty<tr><td colspan="9" class="empty">暂无符合条件的记录。</td></tr>@endforelse
            </tbody>
        </table>
        @endif
    </div>
    {{ $rows->links('rui-health.partials.pagination') }}
</section>
<div class="alert">统计使用出库/执行记录首次保存时的中心归属，未记录中心单列；客户后来更换中心不改写旧记录。取消或尚未出库的不计入出库；不混加不同单位。导出包含当前筛选的全部行（上限20000行，不只当前页）。</div>
@endsection
