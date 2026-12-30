<?php
namespace App\Health\Services\Sms;
use App\Health\Models\{SmsNotice,SmsSetting};
use Illuminate\Support\Facades\Http;
final class LianluGateway
{
    public const SEND='https://apis.shlianlu.com/sms/trade/template/send';
    public const REPORT='https://apis.shlianlu.com/sms/trade/report';
    private const EXCLUDED=['PhoneNumberSet','SessionContext','SessionContextSet','ContextParamSet','TemplateParamSet','Signature','PhoneList','phoneSet'];
    public static function sign(array $payload,string $key): string
    {
        foreach(self::EXCLUDED as $field)unset($payload[$field]);
        $payload=array_filter($payload,static fn($v)=>$v!==null&&$v!=='');
        ksort($payload,SORT_STRING);$parts=[];
        foreach($payload as $k=>$v){
            if(!is_scalar($v))throw new \InvalidArgumentException('签名字段必须为标量');
            $parts[]=$k.'='.(string)$v;
        }
        return strtoupper(md5(implode('&',$parts).'&key='.$key));
    }
    public function params(SmsNotice $n): array
    {
        // Never transmit patient names, diagnoses, project names, doses or results.
        $dates=array_values(array_unique(array_column($n->items,'business_on')));sort($dates);
        if(count($dates)!==1)throw new \LogicException('合并项业务日期不一致');
        return [$dates[0],(string)count($n->items)];
    }
    public function ready(SmsNotice $n,SmsSetting $s): ?string
    {
        if($n->mode!==SmsClock::mode())return '当前运行模式与任务不一致';
        if(!$n->phone||!SmsClock::phone($n->phone))return '手机号不符合国内短信格式';
        if($n->mode==='mock')return null;
        if(!config('rui_health_sms.allow_live'))return '正式发送开关未开启';
        foreach(['mch_id','app_id','app_key'] as $k)if(!filled(config('rui_health_sms.'.$k)))return '联麓接口参数未配置完整';
        if(!filled($s->template($n->kind,$n->recipient))||!filled($s->signature_name))return '对应审核通过的签名/模板未配置';
        $allow=array_filter(array_map('trim',explode(',',(string)config('rui_health_sms.test_phones'))));
        if($allow&&!in_array($n->phone,$allow,true))return '收件号码不在测试白名单';
        return null;
    }
    private function base(): array
    {
        return ['MchId'=>(string)config('rui_health_sms.mch_id'),'AppId'=>(string)config('rui_health_sms.app_id'),'Version'=>'1.2.0','SignType'=>'MD5','TimeStamp'=>(string)(int)floor(microtime(true)*1000)];
    }
    private function post(string $url,array $data): array
    {
        $data['Signature']=self::sign($data,(string)config('rui_health_sms.app_key'));
        // No HTTP retries, redirects or raw credential/response logging.
        try{
            $response=Http::acceptJson()->asJson()->withHeaders(['Content-Type'=>'application/json;charset=utf-8'])->connectTimeout(3)->timeout(8)->withOptions(['allow_redirects'=>false])->post($url,$data);
            if(!$response->successful())return ['transport'=>'unknown','code'=>'HTTP_'.$response->status()];
            $json=$response->json();
            if(!is_array($json)||!isset($json['status'])||!is_scalar($json['status']))return ['transport'=>'unknown','code'=>'INVALID_RESPONSE'];
            return ['transport'=>'ok','data'=>$json];
        }catch(\Throwable $e){return ['transport'=>'unknown','code'=>'NETWORK_OR_PARSE'];}
    }
    private static function code(mixed $v): string{return substr(preg_replace('/[^a-zA-Z0-9_\-]/','',(string)(is_scalar($v)?$v:'')),0,80)?:'UNSPECIFIED';}
    public function submit(SmsNotice $n,SmsSetting $s,string $tag): array
    {
        if($n->mode==='mock')return ['status'=>'simulated','code'=>'MOCK','task_id'=>null];
        $data=$this->base()+['Type'=>'3','PhoneNumberSet'=>[$n->phone],'TemplateId'=>$s->template($n->kind,$n->recipient),'TemplateParamSet'=>$this->params($n),'Tag'=>$tag];
        $result=$this->post(self::SEND,$data);
        if($result['transport']!=='ok')return ['status'=>'unknown','code'=>$result['code'],'task_id'=>null];
        $r=$result['data'];$code=(string)$r['status'];$task=is_scalar($r['taskId']??null)?(string)$r['taskId']:'';
        if($code==='00'&&$task!==''&&strlen($task)<=100)return ['status'=>'submitted','code'=>'00','task_id'=>$task];
        if($code==='00'||$task!=='')return ['status'=>'unknown','code'=>self::code($code),'task_id'=>$task!==''&&strlen($task)<=100?$task:null];
        return ['status'=>'failed','code'=>self::code($code),'task_id'=>null];
    }
    public function report(SmsNotice $n): array
    {
        if($n->mode!=='lianlu'||!$n->provider_task_id||!config('rui_health_sms.allow_live'))return ['status'=>'unchanged','code'=>'REPORT_DISABLED'];
        foreach(['mch_id','app_id','app_key'] as $k)if(!filled(config('rui_health_sms.'.$k)))return ['status'=>'unchanged','code'=>'CONFIG_MISSING'];
        $r=$this->post(self::REPORT,$this->base()+['TaskId'=>$n->provider_task_id,'pageNo'=>1,'pageSize'=>10]);
        if($r['transport']!=='ok')return ['status'=>'unchanged','code'=>$r['code']];
        $data=$r['data'];
        if((string)$data['status']!=='00'||!is_array($data['data']??null))return ['status'=>'unchanged','code'=>self::code($data['status'])];
        // One phone per request; do not infer delivery for an unrelated report.
        $matched=0;$delivered=0;
        foreach($data['data'] as $row){
            if(!is_array($row)||SmsClock::phone(is_scalar($row['phone']??null)?(string)$row['phone']:null)!==$n->phone)continue;
            $matched++;$state=(string)($row['status']??'0');$code=self::code($row['respCode']??'');
            if($state==='1'&&$code==='DELIVRD')$delivered++;
            if($state==='2')return ['status'=>'delivery_failed','code'=>$code];
        }
        if($matched>0&&$matched===$delivered)return ['status'=>'delivered','code'=>'DELIVRD'];
        return ['status'=>'unchanged','code'=>'WAITING_REPORT'];
    }
}
