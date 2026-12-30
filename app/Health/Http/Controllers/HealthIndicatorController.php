<?php
namespace App\Health\Http\Controllers;

use App\Health\Models\HealthIndicator;
use App\Health\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HealthIndicatorController
{
    public function index(Request $request)
    {
        $filter=$request->validate(['q'=>['nullable','string','max:100'],'enabled'=>['nullable',Rule::in(['0','1'])]]);
        $q=HealthIndicator::query()->withCount('items');
        if(filled($filter['q']??null)){
            $term='%'.trim($filter['q']).'%';
            $q->where(fn($s)=>$s->where('name','like',$term)->orWhere('code','like',$term)->orWhere('aliases','like',$term));
        }
        if(isset($filter['enabled'])) $q->where('enabled',(int)$filter['enabled']);
        $rows=$q->orderBy('category')->orderBy('code')->paginate(20)->withQueryString();
        return view('rui-health.indicators.index',compact('rows','filter'));
    }
    public function create(){return view('rui-health.indicators.form',['indicator'=>new HealthIndicator(['enabled'=>true])]);}
    public function store(Request $request)
    {
        $data=$this->validateData($request);
        DB::transaction(function()use($data){
            $row=HealthIndicator::create($data);
            Audit::add(null,'health_indicator_created',['indicator_id'=>$row->id]);
        });
        return redirect()->route('health.indicators.index')->with('success','检测指标已新增。');
    }
    public function edit(HealthIndicator $indicator){return view('rui-health.indicators.form',compact('indicator'));}
    public function update(Request $request,HealthIndicator $indicator)
    {
        $data=$this->validateData($request,$indicator);
        DB::transaction(function()use($indicator,$data){
            $row=HealthIndicator::lockForUpdate()->findOrFail($indicator->id);
            if($row->items()->exists() && $row->code!==$data['code']){
                throw ValidationException::withMessages(['code'=>'已经用于报告的指标编码不能修改。可维护名称、别名、建议单位，或停用。']);
            }
            $row->update($data);
            Audit::add(null,'health_indicator_updated',['indicator_id'=>$row->id]);
        });
        return redirect()->route('health.indicators.index')->with('success','检测指标已保存。');
    }
    private function validateData(Request $request,?HealthIndicator $indicator=null): array
    {
        $request->merge(['code'=>strtoupper(trim((string)$request->input('code')))]);
        return $request->validate([
            'code'=>['required','string','max:64','regex:/^[A-Z0-9][A-Z0-9_-]*$/',Rule::unique('health_indicators','code')->ignore($indicator?->id)],
            'name'=>['required','string','max:150'],'category'=>['nullable','string','max:100'],
            'aliases'=>['nullable','string','max:500'],'suggested_unit'=>['nullable','string','max:50'],'enabled'=>['required','boolean'],
        ],['code.regex'=>'指标编码仅使用英文字母、数字、下划线或连字符。']);
    }
}
