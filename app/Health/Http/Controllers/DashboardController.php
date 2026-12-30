<?php
namespace App\Health\Http\Controllers;

use App\Health\Models\{Customer,Center,Staff,Catalog,CustomerProject,ServicePlan,Followup,SmsNotice};

class DashboardController
{
    public function __invoke()
    {
        $stats=[
            'customers'=>Customer::count(),
            'active'=>Customer::where('service_status','active')->count(),
            'converted'=>Customer::where('deal_status','converted')->count(),
            'stopped'=>Customer::whereIn('service_status',['paused','terminated','deceased'])->count(),
            'unassigned'=>Customer::whereNull('center_id')->count(),
            'centers'=>Center::where('enabled',true)->count(),
            'staff'=>Staff::where('enabled',true)->count(),
            'tests'=>Catalog::where('kind','test')->where('enabled',true)->count(),
        ];
        $today=today()->toDateString();
        $open=ServicePlan::operational();
        $stats['today_appointments']=(clone $open)->whereDate('planned_on',$today)->count();
        $stats['future_appointments']=(clone $open)->whereDate('planned_on','>',$today)->count();
        $stats['overdue_appointments']=(clone $open)->whereDate('planned_on','<',$today)->count();
        $stats['pending_appointments']=(clone $open)->whereNull('planned_on')->count();
        $followups=Followup::operational();
        $stats['today_followups']=(clone $followups)->whereDate('due_on',$today)->count();
        $stats['future_followups']=(clone $followups)->whereDate('due_on','>',$today)->count();
        $stats['overdue_followups']=(clone $followups)->whereDate('due_on','<',$today)->count();
        $sms=SmsNotice::where('mode',\App\Health\Services\Sms\SmsClock::mode());
        $stats['sms_today']=(clone $sms)->whereDate('notice_on',\App\Health\Services\Sms\SmsClock::today())->whereIn('status',['pending','failed'])->count();
        $stats['sms_review']=(clone $sms)->whereIn('status',['review','blocked','unknown'])->count();
        $stats['sms_submitted']=(clone $sms)->where('status','submitted')->count();
        $recent=Customer::with(['center','staff'])->latest('id')->limit(8)->get();
        return view('rui-health.dashboard',compact('stats','recent'));
    }
}
