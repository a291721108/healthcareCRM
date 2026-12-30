<?php
namespace App\Health\Http\Controllers;

use App\Health\Models\{Customer,Center,Staff};
use App\Health\Services\CustomerService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerController
{
    public function index(Request $request)
    {
        $filter=$request->validate([
            'q'=>['nullable','string','max:100'],
            'center_id'=>['nullable','regex:/^(?:unassigned|[0-9]+)$/'],
            'staff_id'=>['nullable','regex:/^(?:unassigned|[0-9]+)$/'],
            'source'=>['nullable',Rule::in(array_keys(Customer::SOURCES))],
            'deal_status'=>['nullable',Rule::in(array_keys(Customer::DEALS))],
            'service_status'=>['nullable',Rule::in(array_keys(Customer::SERVICES))],
        ]);
        if (filled($filter['q']??null)) {
            $q=trim($filter['q']);
        } else { $q=null; }
        $query=Customer::query()->with(['center','staff']);
        if ($q!==null && $q!=='') {
            $query->where(function($sub)use($q){
                $sub->where('name','like','%'.$q.'%')->orWhere('phone','like','%'.$q.'%')->orWhere('code','like','%'.$q.'%');
            });
        }
        foreach (['center_id','staff_id'] as $key) {
            if (($filter[$key]??null)==='unassigned') $query->whereNull($key);
            elseif (filled($filter[$key]??null)) $query->where($key,$filter[$key]);
        }
        foreach (['source','deal_status','service_status'] as $key) {
            if (filled($filter[$key]??null)) $query->where($key,$filter[$key]);
        }
        $customers=$query->latest('id')->paginate(15)->withQueryString();
        $counts=Customer::selectRaw('service_status, count(*) as total')->groupBy('service_status')->pluck('total','service_status');
        $centers=Center::orderBy('name')->get();
        $staff=Staff::orderBy('name')->get();
        return view('rui-health.customers.index',compact('customers','filter','counts','centers','staff'));
    }

    public function create()
    {
        $customer=new Customer(['source'=>'unknown','sex'=>'unknown','deal_status'=>'lead','service_status'=>'active','sms_opt_in'=>false]);
        return view('rui-health.customers.form',$this->formData($customer));
    }

    public function store(Request $request,CustomerService $service)
    {
        $data=$this->validateRecord($request);
        $customer=$service->create($data);
        return redirect()->route('health.customers.show',$customer)->with('success','客户档案已建立，可以继续分配中心和负责人。');
    }

    public function show(Customer $customer)
    {
        $customer->load(['center','staff.center']);
        $logs=$customer->logs()->latest('id')->paginate(10);
        $similar=filled($customer->phone)
            ? Customer::where('phone',$customer->phone)->where('id','!=',$customer->id)->count()
            : 0;
        return view('rui-health.customers.show',compact('customer','logs','similar'));
    }

    public function edit(Customer $customer)
    {
        return view('rui-health.customers.form',$this->formData($customer));
    }

    public function update(Request $request, Customer $customer, CustomerService $service)
    {
        $service->update($customer,$this->validateRecord($request,$customer));
        return redirect()->route('health.customers.show',$customer)->with('success','客户基本信息已保存。');
    }

    public function editStatus(Customer $customer)
    {
        return view('rui-health.customers.status',compact('customer'));
    }

    public function updateStatus(Request $request, Customer $customer, CustomerService $service)
    {
        $data=$request->validate([
            'service_status'=>['required',Rule::in(array_keys(Customer::SERVICES))],
            'status_on'=>['required','date','before_or_equal:today'],
            'deceased_on'=>['nullable','date','before_or_equal:status_on'],
            'reason'=>['required','string','max:500'],
            'confirm'=>['accepted'],
        ],['confirm.accepted'=>'请人工确认此次状态变更。']);
        $service->transition($customer,$data);
        return redirect()->route('health.customers.show',$customer)->with('success','客户服务状态已更新，并保存了操作历史。');
    }

    private function formData(Customer $customer): array
    {
        $centers=Center::where(function($q)use($customer){
            $q->where('enabled',true);
            if ($customer->center_id) $q->orWhere('id',$customer->center_id);
        })->orderBy('name')->get();
        $staff=Staff::where(function($q)use($customer){
            $q->where('enabled',true);
            if ($customer->staff_id) $q->orWhere('id',$customer->staff_id);
        })->with('center')->orderBy('name')->get();
        return compact('customer','centers','staff');
    }

    private function validateRecord(Request $request,?Customer $customer=null): array
    {
        $data=$request->validate([
            'name'=>['required','string','max:100'],
            'sex'=>['required',Rule::in(array_keys(Customer::SEXES))],
            'age'=>['nullable','integer','between:0,130'],
            'birthday'=>['nullable','date','after_or_equal:1900-01-01','before_or_equal:today'],
            'phone'=>['nullable','string','max:32','regex:/^\+?[0-9][0-9 ()-]{5,30}$/','required_if:sms_opt_in,1'],
            'source'=>['required',Rule::in(array_keys(Customer::SOURCES))],
            'center_id'=>['nullable','integer','exists:centers,id'],
            'staff_id'=>['nullable','integer','exists:staff,id'],
            'deal_status'=>['required',Rule::in(array_keys(Customer::DEALS))],
            'sms_opt_in'=>['nullable','boolean'],
            'note'=>['nullable','string','max:2000'],
        ],['phone.regex'=>'请输入可联系的电话号码，或留空；授权通知时必须填写号码。']);
        if (!empty($data['center_id']) && (int)$data['center_id']!==(int)($customer?->center_id??0)
            && !Center::whereKey($data['center_id'])->where('enabled',true)->exists()) {
            throw ValidationException::withMessages(['center_id'=>'该分中心已停用，不可新分配。']);
        }
        if (!empty($data['staff_id']) && (int)$data['staff_id']!==(int)($customer?->staff_id??0)
            && !Staff::whereKey($data['staff_id'])->where('enabled',true)->exists()) {
            throw ValidationException::withMessages(['staff_id'=>'该工作人员已停用，不可新分配。']);
        }
        return $data;
    }
}
