<?php
namespace App\Health\Http\Controllers;

use App\Health\Models\{ServicePlan,Center};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController
{
    public function index(Request $request)
    {
        $filter=$request->validate(['scope'=>['nullable',Rule::in(['today','upcoming','overdue','pending','all'])],
            'q'=>['nullable','string','max:100'],'center_id'=>['nullable','integer','exists:centers,id']]);
        $scope=$filter['scope']??'upcoming';$today=today()->toDateString();
        $base=ServicePlan::operational();
        $counts=[
            'today'=>(clone $base)->whereDate('planned_on',$today)->count(),
            'upcoming'=>(clone $base)->whereDate('planned_on','>=',$today)->count(),
            'overdue'=>(clone $base)->whereDate('planned_on','<',$today)->count(),
            'pending'=>(clone $base)->whereNull('planned_on')->count(),
        ];
        $query=$base->with(['project.customer.center','project.staff']);
        match($scope){
            'today'=>$query->whereDate('planned_on',$today),
            'upcoming'=>$query->whereDate('planned_on','>=',$today),
            'overdue'=>$query->whereDate('planned_on','<',$today),
            'pending'=>$query->whereNull('planned_on'),
            default=>null,
        };
        if(filled($filter['q']??null)){
            $term='%'.trim($filter['q']).'%';
            $query->whereHas('project',fn($q)=>$q->where(fn($s)=>$s->where('project_name','like',$term)->orWhereHas('customer',fn($c)=>$c->where('name','like',$term)->orWhere('code','like',$term))));
        }
        if(isset($filter['center_id']))$query->whereHas('project.customer',fn($c)=>$c->where('center_id',$filter['center_id']));
        $plans=$query->orderByRaw('CASE WHEN planned_on IS NULL THEN 1 ELSE 0 END')->orderBy('planned_on')->orderBy('planned_time')->orderBy('sequence')->paginate(20)->withQueryString();
        $centers=Center::orderBy('name')->get();
        return view('rui-health.appointments.index',compact('plans','counts','filter','scope','centers'));
    }
}
