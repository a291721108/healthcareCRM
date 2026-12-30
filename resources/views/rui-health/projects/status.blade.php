@extends('rui-health.layouts.app')
@section('title','项目状态变更')
@section('content')
<div class="breadcrumb"><a href="{{ route('health.projects.show',[$customer,$project]) }}">← 返回项目详情</a></div>
<div class="pagehead"><div><h1>项目状态变更</h1><p>{{ $customer->name }} · {{ $project->project_name }} · {{ \App\Health\Models\CustomerProject::STATUSES[$project->status] }}</p></div></div>
<section class="panel form-limit">
    <div class="phead"><h2>人工确认状态</h2></div>
    <form method="post" action="{{ route('health.projects.status.update',[$customer,$project]) }}" id="project-status-form">
        @csrf @method('PUT')
        <div class="body formgrid">
            <div class="field full"><label>状态操作 *</label><select name="action" id="status-action" required>
                <option value="">请选择操作</option>
                @if($project->isOpen()&&$customer->isActive())<option value="pause" @selected(old('action')==='pause')>暂停项目（保留并冻结预约）</option>@endif
                @if(in_array($project->status,['paused','stopped'])&&$customer->isActive())<option value="resume" @selected(old('action')==='resume')>重新核对排期并恢复</option>@endif
                @if(in_array($project->status,['pending','in_progress','paused','stopped']))<option value="cancel" @selected(old('action')==='cancel')>取消项目（取消剩余未完成疗程）</option>@endif
            </select></div>
            <div class="field full" id="resume-area" hidden>
                <div class="alert">恢复时逐一确认所有未完成日期。过期日期必须更新，或清空为待预约；恢复不会补发过去的提醒。</div>
                <div class="tablewrap"><table class="table"><thead><tr><th>次数</th><th>原预约</th><th>核对后的日期</th><th>时间</th></tr></thead><tbody>
                @foreach($open as $row)
                <tr><td>第 {{ $row->sequence }} 次<input type="hidden" name="resume_slots[{{ $row->id }}][revision]" value="{{ $row->revision_count }}"></td><td>{{ $row->planned_on?->toDateString()??'待定' }}</td><td><input type="date" name="resume_slots[{{ $row->id }}][date]" min="{{ today()->toDateString() }}" value="{{ old('resume_slots.'.$row->id.'.date',$row->planned_on && $row->planned_on->toDateString()>=today()->toDateString()?$row->planned_on->toDateString():null) }}"></td><td><input type="time" name="resume_slots[{{ $row->id }}][time]" value="{{ old('resume_slots.'.$row->id.'.time',$row->planned_time?substr($row->planned_time,0,5):null) }}"></td></tr>
                @endforeach
                </tbody></table></div>
            </div>
            <div class="field full"><label>操作原因 *</label><textarea name="reason" maxlength="500" required rows="3">{{ old('reason') }}</textarea></div>
            <div class="field full"><label class="checkrow"><input type="checkbox" name="confirm" value="1" required @checked(old('confirm'))> 已人工核实该操作及影响，确认执行</label></div>
            @if(!$customer->isActive())<div class="field full stopalert">客户已暂停或停止服务，不能恢复项目。</div>@endif
        </div>
        <div class="submitbar"><a class="btn" href="{{ route('health.projects.show',[$customer,$project]) }}">取消</a><button class="btn primary">确认状态变更</button></div>
    </form>
</section>
@endsection
@push('scripts')
<script src="{{ asset('rui-health/js/project-schedule.js') }}" defer></script>
@endpush
