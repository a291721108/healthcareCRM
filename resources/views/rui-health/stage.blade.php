@extends('rui-health.layouts.app')
@section('title',$content[0])
@section('content')
<div class="pagehead"><div><h1>{{ $content[0] }}</h1><p>{{ $content[1] }}实施</p></div><a class="btn" href="{{ route('health.dashboard') }}">返回工作台</a></div>
<section class="panel"><div class="body"><span class="badge orange">尚未开发</span><h2>{{ $content[0] }}</h2><p>{{ $content[2] }}</p><p class="muted">第一批仅交付系统基础及客户档案。此页面是后续功能入口，不包含模拟数据或虚假的业务操作。</p><a class="btn primary" href="{{ route('health.customers.index') }}">进入已完成的客户管理</a></div></section>
@endsection
