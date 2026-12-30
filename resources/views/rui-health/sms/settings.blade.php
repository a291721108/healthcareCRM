@extends('rui-health.layouts.app')
@section('title','短信配置')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.sms.index') }}">← 返回短信提醒</a></div>
<div class="pagehead"><div><h1>短信配置</h1><p>联麓国内通知短信 · 模板发送及送达回执</p></div></div>
<div class="grid4">
<div class="metric"><div class="metric-head">环境模式</div><div class="plan-state">{{ $currentMode==='mock'?'模拟':'联麓正式' }}</div></div>
<div class="metric"><div class="metric-head">接口账号参数</div><div class="plan-state">{{ $credentialsReady?'已配置':'未配置完整' }}</div></div>
<div class="metric"><div class="metric-head">正式发送闸门</div><div class="plan-state">{{ $liveAllowed?'允许':'关闭' }}</div></div>
<div class="metric"><div class="metric-head">测试白名单</div><div class="plan-state">{{ $allowlistConfigured?'已设置':'未限制' }}</div></div>
</div>
<div class="alert">账号 MchId、AppId、AppKey、正式闸门和测试白名单由部署人员在 .env 设置，不在页面显示密钥。模拟模式不会调用联麓。正式模板及签名需先在<a class="link" href="https://www.shlianlu.com/console/document/Signature" target="_blank" rel="noopener noreferrer">联麓控制台</a>审核通过。</div>
<form method="post" action="{{ route('health.sms.settings.update') }}">@csrf @method('PUT')<input type="hidden" name="revision" value="{{ $settings->revision }}">
<section class="panel"><div class="phead"><h2>默认发送时间（北京时间）</h2></div><div class="body formgrid">
<div class="field"><label>预约提醒（预约前一天）</label><input type="time" name="appointment_time" value="{{ old('appointment_time',substr($settings->appointment_time,0,5)) }}" required></div>
<div class="field"><label>随访提醒（到期当天）</label><input type="time" name="followup_time" value="{{ old('followup_time',substr($settings->followup_time,0,5)) }}" required></div>
<div class="field"><label>每条短信最多尝试次数</label><input type="number" min="1" max="5" name="max_attempts" required value="{{ old('max_attempts',$settings->max_attempts) }}"></div>
<div class="field"><label>自动重试间隔（分钟）</label><input type="number" min="5" max="240" name="retry_minutes" required value="{{ old('retry_minutes',$settings->retry_minutes) }}"></div>
<div class="field full"><p class="help">仅已明确拒绝、且配置在允许重试错误码中的请求可自动重试。超时或结果不明不自动重发。预约项目与随访规则可单独指定时刻。</p></div>
</div></section>
<section class="panel"><div class="phead"><div><h2>联麓模板（日期、事项数量）</h2><p>四类均使用顺序相同的两个模板变量：① YYYY-MM-DD，② 合并事项数量。签名由审核通过的模板包含，不手动附签名字段。</p></div></div><div class="body formgrid">
<div class="field full"><label>审核通过的短信签名（供核对）</label><input name="signature_name" maxlength="80" value="{{ old('signature_name',$settings->signature_name) }}" placeholder="以公司实际审核签名为准"></div>
@foreach(['appointment_customer'=>['预约 · 客户','您于【日期】有【数量】项健康服务预约，如需调整请联系健康顾问。'],'appointment_staff'=>['预约 · 工作人员','【日期】有【数量】项服务预约待跟进，请登录公司系统查看。'],'followup_customer'=>['随访 · 客户','您于【日期】有【数量】项服务沟通事项，请联系健康顾问。'],'followup_staff'=>['随访 · 工作人员','【日期】有【数量】项沟通随访待办，请登录公司系统查看。']] as $key=>$row)
<div class="field"><label>{{ $row[0] }}模板ID</label><input name="{{ $key }}_template" maxlength="80" value="{{ old($key.'_template',$settings->{$key.'_template'}) }}"><p class="help">建议文案：{{ $row[1] }}</p></div>
@endforeach
</div></section>
<section class="panel"><div class="phead"><h2>自动发送开关</h2></div><div class="body formgrid">
<div class="field"><label>定时自动提交</label><select name="auto_enabled"><option value="0" @selected(!old('auto_enabled',$settings->automaticEnabled()))>关闭</option><option value="1" @selected(old('auto_enabled',$settings->automaticEnabled()))>开启当前环境模式</option></select></div>
<div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" @checked(old('confirm'))> 如开启，已确认发送时刻、模板、账户及授权；正式模式可能产生短信费用。</label><p class="help">开启自动发送还需部署 Laravel Scheduler。保存配置本身只同步提醒，不发送短信。</p></div>
</div><div class="submitbar"><button class="btn primary">保存配置</button></div></section></form>
@endsection
