<?php
namespace App\Health\Services;
use App\Health\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
final class CustomerFilters
{
    public function query(Request $request): array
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
        return [$query,$filter];
    }
}
