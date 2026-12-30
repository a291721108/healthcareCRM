@extends('rui-health.layouts.app')
@section('title','短信提醒')
@section('content')
<div class="pagehead"><div><h1>短信提醒</h1><p>预约提前一天，随访按到期日；同一客户、同类型、同接收人和发送时段合并。</p></div><div class="hstack"><a class="btn" href="{{ route('health.sms.settings') }}">短信配置</a><form method="post" action="{{ route('health.sms.sync') }}">@csrf<button class="btn primary">同步待发送任务</button></form></div></div>
<div class="alert {{ \App\Health\Services\Sms\SmsClock::mode()==='lianlu'?'orange':'' }}"><strong>{{ \App\Health\Services\Sms\SmsClock::mode()==='mock'?'模拟模式（不请求联麓）':'联麓正式模式' }}</strong> · 自动发送 {{ $settings->automaticEnabled()?'已打开（还需调度器运行）':'已关闭或模式已切换' }}。同一事项已受理或结果不明时不会自动重发。短信发送不改变预约或沟通完成状态。</div>
<div class="grid4">
@foreach([['今日待发送',$stats['pending'],['date'=>$today]],['待人工核对',$stats['review'],['status'=>'attention']],['已受理待回执',$stats['submitted'],['status'=>'submitted']],['实际已送达',$stats['delivered'],['status'=>'delivered']]] as $item)
<a class="metric plan-metric" href="{{ route('health.sms.index',$item[2]) }}"><div class="metric-head">{{ $item[0] }}</div><div class="value">{{ $item[1] }}</div></a>
@endforeach
</div>
<section class="panel">
<form method="get" class="filters" action="{{ route('health.sms.index') }}">
@if(isset($filter['customer_id']))<input type="hidden" name="customer_id" value="{{ $filter['customer_id'] }}">@endif
<input name="q" class="grow" placeholder="客户姓名 / 编号" value="{{ $filter['q']??'' }}">
<select name="mode">@foreach(['mock'=>'模拟','lianlu'=>'联麓正式','all'=>'全部模式'] as $k=>$v)<option value="{{ $k }}" @selected($mode===$k)>{{ $v }}</option>@endforeach</select>
<select name="kind"><option value="">所有类型</option>@foreach(\App\Health\Models\SmsNotice::KINDS as $k=>$v)<option value="{{ $k }}" @selected(($filter['kind']??'')===$k)>{{ $v }}</option>@endforeach</select>
<select name="recipient"><option value="">所有对象</option>@foreach(\App\Health\Models\SmsNotice::RECIPIENTS as $k=>$v)<option value="{{ $k }}" @selected(($filter['recipient']??'')===$k)>{{ $v }}</option>@endforeach</select>
<select name="status"><option value="">所有状态</option><option value="attention" @selected(($filter['status']??'')==='attention')>待人工核对（全部）</option>@foreach(\App\Health\Models\SmsNotice::STATUSES as $k=>$v)<option value="{{ $k }}" @selected(($filter['status']??'')===$k)>{{ $v }}</option>@endforeach</select>
<select name="center_id"><option value="">全部中心</option>@foreach($centers as $center)<option value="{{ $center->id }}" @selected((string)($filter['center_id']??'')===(string)$center->id)>{{ $center->name }}</option>@endforeach</select>
<input type="date" name="date" value="{{ $filter['date']??'' }}" aria-label="提醒日期"><button class="btn primary">查询</button><a class="btn" href="{{ route('health.sms.index') }}">重置</a>
</form>
<div class="tablewrap"><table class="table"><thead><tr><th>客户 / 中心</th><th>类型 / 对象</th><th>接收号码</th><th>计划发送</th><th>合并项数</th><th>发送状态</th><th>尝试次数</th><th>操作</th></tr></thead><tbody>
@forelse($notices as $n)
<tr><td><a class="name" href="{{ route('health.customers.show',$n->customer) }}">{{ $n->customer->name }}</a><div class="muted">{{ $n->customer->center?->name??'未分配' }}</div></td><td>{{ \App\Health\Models\SmsNotice::KINDS[$n->kind] }} · {{ \App\Health\Models\SmsNotice::RECIPIENTS[$n->recipient] }}<div class="muted">{{ $n->mode==='mock'?'模拟':'联麓' }}</div></td><td>{{ $n->maskedPhone() }}</td><td>{{ $n->notice_on->toDateString() }} {{ substr($n->send_time,0,5) }}</td><td>{{ count($n->items) }} 项@if(count($n->extra_items??[]))<div class="muted">另有 {{ count($n->extra_items) }} 项需人工联系</div>@endif</td><td><span class="badge {{ in_array($n->status,['delivered','simulated'])?'green':(in_array($n->status,['failed','review','blocked','unknown','delivery_failed'])?'orange':'') }}">{{ \App\Health\Models\SmsNotice::STATUSES[$n->status] }}</span><div class="muted">{{ $n->reason }}</div></td><td>{{ $n->attempt_count }}</td><td><a class="link" href="{{ route('health.sms.show',$n) }}">详情 / 处理</a></td></tr>
@empty<tr><td colspan="8" class="empty">暂无符合条件的短信任务。请先建立预约或沟通待办，再同步任务。</td></tr>@endforelse
</tbody></table></div>{{ $notices->links('rui-health.partials.pagination') }}
</section>
@endsection
