@extends('rui-health.layouts.app')
@section('title','客户批量导入')
@section('content')
<div class="pagehead"><div><h1>客户批量导入</h1><p>上传文件、预览校验、确认新增；不覆盖已有客户。</p></div><a class="btn" href="{{ route('health.customers.index') }}">返回客户管理</a></div>
<div class="layout2">
    <section class="panel"><div class="phead"><h2>上传客户资料</h2></div><div class="body">
        <form action="{{ route('health.imports.preview') }}" method="POST" enctype="multipart/form-data">@csrf
            <div class="hstack" style="margin-bottom:16px"><a class="btn primary" href="{{ route('health.imports.template',['format'=>'xlsx']) }}">下载 Excel 模板</a><a class="btn" href="{{ route('health.imports.template',['format'=>'csv']) }}">下载 CSV 模板</a></div>
            <label class="import-drop"><strong>选择 Excel / CSV 文件</strong><span class="muted">.xlsx 或 UTF-8 .csv；最多500条 / 5MB；首个工作表</span><input required type="file" name="file" accept=".xlsx,.csv"></label>
            <p class="muted">仅上传模板字段或可识别列。公式需先粘贴为值；生日建议为 YYYY-MM-DD，联系电话建议设为文本格式。</p>
            <button class="btn primary">上传并预览</button>
        </form>
    </div></section>
    <section class="panel"><div class="phead"><h2>填写说明</h2></div><div class="body">
        <dl class="import-guide"><dt>客户姓名</dt><dd>必填，其他资料可后补。</dd><dt>性别 / 来源 / 成交状态</dt><dd>男、女、其他、未填写；自付、赠送、家人、待补充；未成交、已成交。</dd><dt>中心和负责人</dt><dd>填写已启用的准确名称，可留空。重名负责人无法确认时需人工处理。</dd><dt>重复客户</dt><dd>相同姓名和手机号不允许重复导入；同名或共用电话需人工核对。</dd><dt>服务状态及通知</dt><dd>不导入已故、终止或暂停状态，不修改已有档案。新增客户自动随访冻结、短信未授权，逐档核对后恢复。</dd></dl>
    </div></section>
</div>
<div class="alert">Excel 文件包含客户个人信息，请在公司授权环境中处理。模板只用于新增基础客户，不导入报告指标、疗程、实际出库、金额、历史提醒或短信授权。</div>
@endsection
