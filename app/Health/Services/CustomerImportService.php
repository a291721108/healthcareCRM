<?php
namespace App\Health\Services;

use App\Health\Models\{Center,Staff,Customer};
use Illuminate\Validation\ValidationException;

final class CustomerImportService
{
    public const HEADERS=['客户姓名','性别','年龄','出生日期','手机号','客户来源','所属中心','负责人','成交状态','备注'];
    public const COLUMNS=[
        'name'=>['客户姓名','姓名','客户名称','name'],
        'sex'=>['性别','sex'],'age'=>['年龄','age'],'birthday'=>['出生日期','生日','birthday'],
        'phone'=>['手机号','手机号码','联系电话','电话','phone'],
        'source'=>['客户来源','客户分类','来源','source'],
        'center'=>['所属中心','中心','分中心','center'],
        'staff'=>['负责人','工作人员','staff'],
        'deal_status'=>['成交状态','deal_status'],
        'note'=>['备注','note'],
        'code'=>['客户编号','档案编号','客户ID','档案ID','编号','code'],
        'service_status'=>['服务状态','客户状态','状态','service_status'],
    ];
    private function nameKey(string $v): string{return mb_strtolower(trim(preg_replace('/\s+/u',' ',$v)??$v));}
    private function phoneKey(?string $v): string
    {
        $s=preg_replace('/[^0-9]/','',(string)$v)??'';
        if(preg_match('/^(?:86|0086)(1[0-9]{10})$/D',$s,$m))return $m[1];
        return $s;
    }
    private function label(string $v,array $labels,string $default,string $name,array &$errors): string
    {
        if($v==='')return $default;
        foreach($labels as $k=>$label)if($v===$label||strtolower($v)===$k)return $k;
        $errors[]=$name.'不在可选范围内';return $default;
    }
    private function birthday(string $v,bool $date1904,bool $excel,array &$errors): ?string
    {
        if($v==='')return null;
        try{
            if($excel&&preg_match('/^[0-9]{1,5}(?:\.0+)?$/D',$v)){
                $serial=(int)$v;
                if(!$date1904&&($serial<1||$serial===60))throw new \RuntimeException();
                $base=$date1904?'1904-01-01':($serial<60?'1899-12-31':'1899-12-30');
                $v=(new \DateTimeImmutable($base))->modify('+'.$serial.' days')->format('Y-m-d');
            }elseif(preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/D',$v,$m)){
                if(!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))throw new \RuntimeException();
                $v=sprintf('%04d-%02d-%02d',$m[1],$m[2],$m[3]);
            }else throw new \RuntimeException();
            if($v<'1900-01-01'||$v>today()->toDateString())throw new \RuntimeException();
            return $v;
        }catch(\Throwable){$errors[]='出生日期无效（请用 YYYY-MM-DD）';return null;}
    }

    public function analyze(array $document): array
    {
        $all=$document['rows'];$first=array_shift($all);
        if(!$first||!$all)throw ValidationException::withMessages(['file'=>'文件中没有可导入的数据行。']);
        $aliases=[];foreach(self::COLUMNS as $key=>$labels)foreach($labels as $label)$aliases[$this->nameKey($label)]=$key;
        $map=[];$unknown=[];$mapped=[];
        foreach($first['cells'] as $i=>$raw){
            $label=trim($raw);
            if($label==='')continue;
            $key=$aliases[$this->nameKey($label)]??null;
            if(!$key){$unknown[]=['column'=>$i+1,'label'=>mb_substr($label,0,100)];continue;}
            if(in_array($key,$map,true))throw ValidationException::withMessages(['file'=>'重复映射字段：'.$label.'，请只保留一列。']);
            $map[$i]=$key;$mapped[]=['label'=>$label,'field'=>$key];
        }
        if(!in_array('name',$map,true))throw ValidationException::withMessages(['file'=>'首个非空行必须有“客户姓名”或“姓名”列。']);
        $centers=Center::where('enabled',true)->get()->groupBy(fn($c)=>$this->nameKey($c->name));
        $staff=Staff::where('enabled',true)->get()->groupBy(fn($s)=>$this->nameKey($s->name));
        $rows=[];$fileNames=[];$filePhones=[];$fileExact=[];
        foreach($all as $r){
            $cells=$r['cells'];$v=[];
            foreach($map as $i=>$field)$v[$field]=trim($cells[$i]??'');
            // A row with only ignored data must not silently turn into an empty customer.
            $errors=[];$warnings=[];$name=$v['name']??'';$phone=$v['phone']??'';
            if($name===''||mb_strlen($name)>100||preg_match('/[\x00-\x1F\x7F]/',$name))$errors[]='客户姓名必填，最多100字符，不含控制字符';
            if($phone!==''&&(mb_strlen($phone)>32||!preg_match('/^\+?[0-9][0-9 ()-]{5,30}$/D',$phone)))$errors[]='手机号格式无效（勿使用科学计数法）';
            $age=$v['age']??'';
            if($age!==''&&(!preg_match('/^\d{1,3}(?:\.0+)?$/D',$age)||(int)$age>130))$errors[]='年龄应为0至130的整数';
            $birthday=$this->birthday($v['birthday']??'',(bool)$document['date1904'],(bool)($document['excel']??false),$errors);
            $sex=$this->label($v['sex']??'',Customer::SEXES,'unknown','性别',$errors);
            if(($v['sex']??'')==='未填'){$sex='unknown';$errors=array_values(array_filter($errors,fn($e)=>$e!=='性别不在可选范围内'));}
            $source=$this->label($v['source']??'',Customer::SOURCES,'unknown','客户来源',$errors);
            $deal=$this->label($v['deal_status']??'',Customer::DEALS,'lead','成交状态',$errors);
            $status=$this->label($v['service_status']??'',Customer::SERVICES,'active','服务状态',$errors);
            if($status!=='active')$errors[]='非正常服务客户须人工逐档建档并确认状态，不能通过导入启用或改变状态';
            if(($v['code']??'')!=='')$errors[]='客户编号由系统生成，已有编号的档案不能通过本功能重复导入';
            $centerName=$v['center']??'';$staffName=$v['staff']??'';$center=null;$person=null;
            if($centerName!==''&&$centerName!=='未分配'){
                $found=$centers->get($this->nameKey($centerName),collect());
                if($found->count()!==1)$errors[]='所属中心不存在、已停用或名称不唯一';
                else $center=$found->first();
            }
            if($staffName!==''&&$staffName!=='未分配'){
                $found=$staff->get($this->nameKey($staffName),collect());
                if($found->count()>1&&$center)$found=$found->filter(fn($s)=>(int)$s->center_id===(int)$center->id);
                if($found->count()!==1)$errors[]='负责人不存在、已停用或重名无法确认';
                else $person=$found->first();
            }
            if(mb_strlen($v['note']??'')>2000)$errors[]='备注最多2000字符';
            $nk=$this->nameKey($name);$pk=$this->phoneKey($phone);
            $data=['name'=>$name,'phone'=>$phone===''?null:$phone,'sex'=>$sex,'age'=>$age===''?null:(int)$age,
                'birthday'=>$birthday,'source'=>$source,'center_id'=>$center?->id,'staff_id'=>$person?->id,'deal_status'=>$deal,
                'note'=>($v['note']??'')===''?null:$v['note'],'sms_opt_in'=>false];
            $index=count($rows);
            $rows[]=['line'=>$r['line'],'data'=>$data,'center'=>$center?->name??$centerName,'staff'=>$person?->name??$staffName,
                'errors'=>$errors,'warnings'=>$warnings,'status'=>'ready'];
            if($errors)continue;
            $fileNames[$nk][]=$index;
            if($pk!==''){$filePhones[$pk][]=$index;$fileExact[json_encode([$nk,$pk],JSON_THROW_ON_ERROR)][]=$index;}
        }
        // Same exact name and normalized mobile: never add a second occurrence in this upload.
        foreach($fileExact as $indexes)foreach(array_slice($indexes,1) as $i)$rows[$i]['errors'][]='同文件中已有相同姓名和手机号的记录';
        foreach($fileNames as $indexes)if(count($indexes)>1)foreach($indexes as $i)$rows[$i]['warnings'][]='文件中存在同名客户';
        foreach($filePhones as $indexes)if(count($indexes)>1)foreach($indexes as $i)$rows[$i]['warnings'][]='文件中存在相同联系电话';
        // Keep only relevant duplicate candidates; use bounded chunks, normalize formatting consistently.
        Customer::select('id','name','phone')->chunkById(500,function($existing)use(&$rows,$fileNames,$filePhones){
            foreach($existing as $c){
                $nk=$this->nameKey($c->name);$pk=$this->phoneKey($c->phone);
                $names=$fileNames[$nk]??[];$phones=$pk!==''?($filePhones[$pk]??[]):[];
                foreach(array_intersect($names,$phones) as $i)if(!in_array('系统中已存在相同姓名和手机号',$rows[$i]['errors'],true))$rows[$i]['errors'][]='系统中已存在相同姓名和手机号';
                foreach($names as $i)if(!in_array('系统中有同名客户，请核对',$rows[$i]['warnings'],true))$rows[$i]['warnings'][]='系统中有同名客户，请核对';
                foreach($phones as $i)if(!in_array('系统中有相同联系电话，请核对',$rows[$i]['warnings'],true))$rows[$i]['warnings'][]='系统中有相同联系电话，请核对';
            }
        });
        $counts=['ready'=>0,'review'=>0,'blocked'=>0];
        foreach($rows as &$row){$row['status']=$row['errors']?'blocked':($row['warnings']?'review':'ready');$counts[$row['status']]++;}unset($row);
        return compact('rows','counts','unknown','mapped');
    }
}
