<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title','工作台') - 睿尊健康</title>
    <link rel="stylesheet" href="{{ asset('rui-health/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('rui-health/css/reports.css') }}">
    <link rel="stylesheet" href="{{ asset('rui-health/css/projects.css') }}">
    <link rel="stylesheet" href="{{ asset('rui-health/css/statistics.css') }}">
</head>
<body>
<aside class="side">
    <a href="{{ route('health.dashboard') }}" class="brand" style="color:inherit">
        <div class="brandmark">睿</div>
        <div><strong>睿尊健康</strong><small>客户管理系统 · V1.0</small></div>
    </a>
    <div class="navlabel">业务管理</div>
    <nav class="nav" aria-label="后台导航">
        <a class="{{ request()->routeIs('health.dashboard')?'active':'' }}" href="{{ route('health.dashboard') }}"><span class="ico">⌂</span> 工作台</a>
        <a class="{{ request()->routeIs('health.customers.*','health.imports.*')?'active':'' }}" href="{{ route('health.customers.index') }}"><span class="ico">人</span> 客户管理</a>
        <a class="{{ request()->routeIs('health.records.*')?'active':'' }}" href="{{ route('health.records.index') }}"><span class="ico">＋</span> 健康档案</a>
        <a class="{{ request()->routeIs('health.projects.*')?'active':'' }}" href="{{ route('health.projects.index') }}"><span class="ico">▤</span> 疗程管理</a>
        <a class="{{ request()->routeIs('health.appointments.*')?'active':'' }}" href="{{ route('health.appointments.index') }}"><span class="ico">▦</span> 预约待办</a>
        <a class="{{ request()->routeIs('health.executions.*')?'active':'' }}" href="{{ route('health.executions.index') }}"><span class="ico">▤</span> 出库 / 回输</a>
        <a class="{{ request()->routeIs('health.followups.*')?'active':'' }}" href="{{ route('health.followups.index') }}"><span class="ico">◎</span> 沟通随访</a>
        <a class="{{ request()->routeIs('health.sms.*')?'active':'' }}" href="{{ route('health.sms.index') }}"><span class="ico">✉</span> 短信提醒</a>
        <a class="{{ request()->routeIs('health.rules.*')?'active':'' }}" href="{{ route('health.rules.index') }}"><span class="ico">⚙</span> 随访规则</a>
        <a class="{{ request()->routeIs('health.reports.*')?'active':'' }}" href="{{ route('health.reports.index') }}"><span class="ico">▥</span> 统计报表</a>
        <a class="{{ request()->routeIs('health.base.*','health.indicators.*','health.logs.*')?'active':'' }}" href="{{ route('health.base.home') }}"><span class="ico">⚙</span> 基础设置</a>
    </nav>
    <div class="sidebottom"><strong>一期 · 第六批</strong><p>年度出库汇总、客户导入导出。</p></div>
</aside>
<main class="main">
    <header class="top">
        <div class="crumb">睿尊健康　/　<span>@yield('title','工作台')</span></div>
        <div class="topright"><span class="demo">第六批开发版</span><div class="user"><div class="avatar">管</div><span>管理员</span></div></div>
    </header>
    <div class="content">
        @if(session('success'))
            <div class="flash" role="status">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="flash error" role="alert"><strong>请修改以下内容后重新提交</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </div>
</main>
@stack('scripts')
</body>
</html>
