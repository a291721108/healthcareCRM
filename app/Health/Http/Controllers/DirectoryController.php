<?php
namespace App\Health\Http\Controllers;

use App\Health\Models\{Center,Staff,Catalog};
use App\Health\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DirectoryController
{
    public const TABS=['centers'=>'分中心','staff'=>'工作人员','tests'=>'检测项目','services'=>'服务项目'];

    public function index(Request $request,string $kind='centers')
    {
        $filter=$request->validate(['q'=>['nullable','string','max:100'],'enabled'=>['nullable',Rule::in(['1','0'])]]);
        $query=$this->query($kind);
        if ($kind==='centers') $query->withCount(['customers','staff']);
        if ($kind==='staff') $query->with('center')->withCount('customers');
        if (filled($filter['q']??null)) $query->where('name','like','%'.trim($filter['q']).'%');
        if (isset($filter['enabled'])) $query->where('enabled',(int)$filter['enabled']);
        $rows=$query->orderBy('id')->paginate(20)->withQueryString();
        $counts=[];
        foreach(array_keys(self::TABS) as $tab) $counts[$tab]=$this->query($tab)->count();
        return view('rui-health.base.index',compact('kind','rows','filter','counts'));
    }

    public function create(string $kind)
    {
        $record=$this->query($kind)->getModel()->newInstance(['enabled'=>true]);
        return view('rui-health.base.form',$this->formData($kind,$record));
    }

    public function store(Request $request,string $kind)
    {
        $data=$this->validated($request,$kind);
        DB::transaction(function() use($kind,$data){
            $new=$this->query($kind)->create($data);
            Audit::add(null,'directory_created',['type'=>$kind,'record_id'=>$new->id]);
        });
        return redirect()->route('health.base.index',$kind)->with('success','基础资料已新增。');
    }

    public function edit(string $kind,int $id)
    {
        $record=$this->query($kind)->findOrFail($id);
        return view('rui-health.base.form',$this->formData($kind,$record));
    }

    public function update(Request $request,string $kind,int $id)
    {
        $record=$this->query($kind)->findOrFail($id);
        $data=$this->validated($request,$kind,$record);
        DB::transaction(function()use($record,$data,$kind){
            $locked=$this->query($kind)->lockForUpdate()->findOrFail($record->id);
            $locked->fill($data)->save();
            Audit::add(null,'directory_updated',['type'=>$kind,'record_id'=>$locked->id,'enabled'=>$locked->enabled]);
        });
        return redirect()->route('health.base.index',$kind)->with('success','基础资料已修改，旧客户关联保留。');
    }

    private function query(string $kind)
    {
        abort_unless(isset(self::TABS[$kind]),404);
        return match($kind){
            'centers'=>Center::query(),
            'staff'=>Staff::query(),
            'tests'=>Catalog::where('kind','test'),
            'services'=>Catalog::where('kind','service'),
        };
    }

    private function formData(string $kind,$record): array
    {
        $centers=Center::where(function($q)use($record){
            $q->where('enabled',true);
            if($record->center_id) $q->orWhere('id',$record->center_id);
        })->orderBy('name')->get();
        return compact('kind','record','centers');
    }

    private function validated(Request $request,string $kind,$record=null): array
    {
        abort_unless(isset(self::TABS[$kind]),404);
        $nameRule=['required','string','max:'.(in_array($kind,['tests','services'])?150:100)];
        if ($kind==='centers') $nameRule[]=Rule::unique('centers','name')->ignore($record?->id);
        if (in_array($kind,['tests','services'],true)) {
            $nameRule[]=Rule::unique('catalogs','name')->where('kind',$kind==='tests'?'test':'service')->ignore($record?->id);
        }
        $rules=['name'=>$nameRule,'enabled'=>['required','boolean']];
        if (in_array($kind,['centers','staff'],true)) {
            $rules['phone']=['nullable','string','max:32','regex:/^\+?[0-9][0-9 ()-]{5,30}$/'];
            $rules['note']=['nullable','string','max:1000'];
        }
        if ($kind==='centers') $rules['contact']=['nullable','string','max:100'];
        if ($kind==='staff') $rules['center_id']=['nullable','integer','exists:centers,id'];
        if (in_array($kind,['tests','services'],true)) {
            $rules['sub_category']=['nullable','string','max:100'];
            $rules['sample']=['nullable','string','max:150'];
            $rules['period_label']=['nullable','string','max:100'];
            $rules['unit']=['nullable','string','max:32'];
            if ($kind==='services') $rules['category']=['required',Rule::in(Catalog::CATEGORIES)];
        }
        $data=$request->validate($rules);
        if ($kind==='staff' && !empty($data['center_id']) && (int)$data['center_id']!==(int)($record?->center_id??0)
            && !Center::whereKey($data['center_id'])->where('enabled',true)->exists()) {
            throw ValidationException::withMessages(['center_id'=>'不可分配已停用的中心。']);
        }
        if($kind==='tests') {$data['kind']='test';$data['category']='检测';}
        elseif($kind==='services'){$data['kind']='service';}
        return $data;
    }
}
