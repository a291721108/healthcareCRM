<?php
namespace App\Health\Http\Controllers;
use App\Health\Models\{Center,Catalog};
use App\Health\Services\{HealthStatistics,HealthWorkbook,Audit};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class HealthStatisticsController
{
    public function index(Request $request,HealthStatistics $stats)
    {
        $f=$stats->filters($request);$totals=$stats->totals($f);$range=$stats->range($f);
        $rows=$stats->query($f)->paginate(25)->withQueryString();
        if($f['view']==='annual')$stats->decorateAnnual($f,$rows);
        $centers=Center::orderBy('name')->get();
        $catalogs=Catalog::orderBy('name')->get();
        $months=$stats->months($f);$views=HealthStatistics::VIEWS;
        return view('rui-health.statistics.index',compact('f','totals','rows','centers','catalogs','months','range','views','stats'));
    }
    public function export(Request $request,HealthStatistics $stats,HealthWorkbook $book)
    {
        $f=$stats->filters($request);
        $format=$request->validate(['format'=>['nullable',Rule::in(['xlsx','csv'])]])['format']??'xlsx';
        $rows=$f['view']==='annual'?$stats->annualExport($f):(function()use($stats,$f){
            foreach($stats->query($f)->limit(HealthWorkbook::EXPORT_LIMIT+1)->cursor() as $r)yield $stats->exportRow($f,$r);
        })();
        $name=HealthStatistics::VIEWS[$f['view']].'_'.$f['year'].($f['month']?sprintf('-%02d',$f['month']):'');
        $response=$book->download($name,$format,$stats->headers($f),$rows);
        Audit::add(null,'statistics_exported',['view'=>$f['view'],'year'=>$f['year'],'month'=>$f['month'],'format'=>$format]);
        return $response;
    }
}
