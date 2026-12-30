<?php
namespace App\Health\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use XMLWriter;
use ZipArchive;

/** Small, bounded tabular CSV / XLSX reader and writer. No macros, formula evaluation, external links or extraction. */
final class HealthWorkbook
{
    public const IMPORT_LIMIT=500;
    public const EXPORT_LIMIT=20000;
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file'=>$message]);
    }

    public function read(UploadedFile $file): array
    {
        $ext=strtolower($file->getClientOriginalExtension());
        if(!in_array($ext,['csv','xlsx'],true)||!$file->isValid()||$file->getSize()>5*1024*1024)
            $this->fail('请选择不超过5MB的 .xlsx 或 UTF-8 .csv 文件。');
        $path=$file->getRealPath();
        if($ext==='csv')return ['date1904'=>false,'excel'=>false,'rows'=>$this->readCsv($path)];
        if(!class_exists(ZipArchive::class)||!class_exists(DOMDocument::class))$this->fail('XLSX 需要 PHP zip、dom 扩展；也可使用 UTF-8 CSV。');
        return $this->readXlsx($path);
    }

    private function readCsv(string $path): array
    {
        $fp=fopen($path,'rb');if(!$fp)$this->fail('无法打开 CSV。');
        $rows=[];$line=0;
        try{
            while(($cells=fgetcsv($fp,0,',','"',''))!==false){
                $line++;
                if($line>10000||count($cells)>80)$this->fail('CSV 行数或列数超出限制。');
                if($line===1)$cells[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)($cells[0]??''));
                $cells=array_map(fn($v)=>(string)$v,$cells);
                foreach($cells as $v)if(!mb_check_encoding($v,'UTF-8')||str_contains($v,"\0")||strlen($v)>16000)$this->fail('CSV 必须为 UTF-8，单元格不得超过16000字节。');
                if($this->blank($cells))continue;
                $rows[]=['line'=>$line,'cells'=>$cells];
                if(count($rows)>self::IMPORT_LIMIT+1)$this->fail('每批最多导入500条客户，请拆分文件。');
            }
        }finally{fclose($fp);}
        return $rows;
    }

    private function blank(array $cells): bool
    {
        foreach($cells as $cell)if(trim($cell)!=='')return false;
        return true;
    }

    private function part(ZipArchive $zip,string $name,int $max=5242880): DOMXPath
    {
        $stat=$zip->statName($name);if(!$stat||$stat['size']>$max)$this->fail('XLSX 缺少有效工作表或工作表过大。');
        $xml=$zip->getFromName($name);
        // Reject DOCTYPE / entity declarations even when expansion is disabled.
        if($xml===false||str_contains($xml,"\0")||!mb_check_encoding($xml,'UTF-8')||preg_match('/<!\s*(DOCTYPE|ENTITY)/i',$xml))$this->fail('不支持含外部实体或非 UTF-8 XML 的工作簿。');
        $doc=new DOMDocument();
        if(!@$doc->loadXML($xml,LIBXML_NONET|LIBXML_COMPACT)||$doc->doctype)$this->fail('工作簿 XML 无法解析。');
        return new DOMXPath($doc);
    }

    private function strings(DOMXPath $xp,DOMElement $node): string
    {
        $value='';
        // Ignore pronunciation run annotations.
        foreach($xp->query('./*[local-name()="t"]|./*[local-name()="r"]/*[local-name()="t"]',$node) as $n)$value.=$n->textContent;
        return $value;
    }

    private function readXlsx(string $path): array
    {
        $zip=new ZipArchive();
        if($zip->open($path,ZipArchive::RDONLY)!==true)$this->fail('不能读取 XLSX 压缩结构。');
        try{
            if($zip->numFiles>300)$this->fail('工作簿内部文件过多。');
            $size=0;
            for($i=0;$i<$zip->numFiles;$i++){
                $stat=$zip->statIndex($i);if(!$stat)$this->fail('工作簿结构异常。');
                $size+=$stat['size'];
                if($size>24*1024*1024)$this->fail('工作簿展开后过大，请拆分。');
            }
            $book=$this->part($zip,'xl/workbook.xml',524288);
            $first=$book->query('/*[local-name()="workbook"]/*[local-name()="sheets"]/*[local-name()="sheet"][1]')->item(0);
            if(!$first instanceof DOMElement)$this->fail('工作簿无工作表。');
            $rid=$first->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
            $date1904=in_array($book->evaluate('string(/*[local-name()="workbook"]/*[local-name()="workbookPr"]/@date1904)'),['1','true'],true);
            $rels=$this->part($zip,'xl/_rels/workbook.xml.rels',524288);$target=null;
            foreach($rels->query('/*[local-name()="Relationships"]/*[local-name()="Relationship"]') as $rel){
                if($rel->getAttribute('Id')!==$rid)continue;
                if($rel->getAttribute('TargetMode')==='External'||!str_ends_with($rel->getAttribute('Type'),'/worksheet'))$this->fail('首个工作表不是普通表格。');
                $target=$rel->getAttribute('Target');break;
            }
            if(!$target)$this->fail('找不到首个工作表。');
            $target=str_starts_with($target,'/')?ltrim($target,'/'):'xl/'.$target;
            if(!preg_match('~^xl/worksheets/[A-Za-z0-9_.-]+\.xml$~D',$target)||str_contains($target,'..'))$this->fail('工作表路径不受支持。');
            $shared=[];
            if($zip->locateName('xl/sharedStrings.xml')!==false){
                $ss=$this->part($zip,'xl/sharedStrings.xml');
                foreach($ss->query('/*[local-name()="sst"]/*[local-name()="si"]') as $si){
                    $shared[]=$this->strings($ss,$si);
                    if(count($shared)>50000)$this->fail('工作簿共享字符串过多。');
                }
                unset($ss);
            }
            $sheet=$this->part($zip,$target);
            $rows=[];$fallback=0;
            foreach($sheet->query('/*[local-name()="worksheet"]/*[local-name()="sheetData"]/*[local-name()="row"]') as $row){
                $line=(int)$row->getAttribute('r')?:$fallback+1;
                if($line<=$fallback||$line>10000)$this->fail('工作表行号异常或超出10000行。');
                $fallback=$line;$cells=[];$last=-1;
                foreach($sheet->query('./*[local-name()="c"]',$row) as $cell){
                    if($sheet->query('./*[local-name()="f"]',$cell)->length)$this->fail('第'.$line.'行含公式，请先复制并粘贴为值。');
                    $ref=$cell->getAttribute('r');$idx=$last+1;
                    if($ref!==''){
                        if(!preg_match('/^([A-Z]{1,3})([1-9][0-9]*)$/D',$ref,$m)||(int)$m[2]!==$line)$this->fail('单元格地址异常。');
                        $idx=0;foreach(str_split($m[1]) as $ch)$idx=$idx*26+ord($ch)-64;$idx--;
                    }
                    if($idx<=$last||$idx>=80)$this->fail('仅支持前80列、顺序有效的工作表。');
                    $last=$idx;
                    $t=$cell->getAttribute('t');$v=$sheet->evaluate('string(./*[local-name()="v"])',$cell);
                    if($t==='s'){
                        if(!ctype_digit($v)||!array_key_exists((int)$v,$shared))$this->fail('共享字符串索引异常。');
                        $v=$shared[(int)$v];
                    }elseif($t==='inlineStr'){
                        $is=$sheet->query('./*[local-name()="is"]',$cell)->item(0);$v=$is instanceof DOMElement?$this->strings($sheet,$is):'';
                    }elseif($t==='e')$this->fail('第'.$line.'行含 Excel 错误值，请更正。');
                    if(strlen($v)>16000)$this->fail('单元格内容过长。');
                    $cells[$idx]=$v;
                }
                if($this->blank($cells))continue;
                $rows[]=['line'=>$line,'cells'=>$cells];
                if(count($rows)>self::IMPORT_LIMIT+1)$this->fail('每批最多500条客户，请拆分文件。');
            }
            return ['date1904'=>$date1904,'excel'=>true,'rows'=>$rows];
        }finally{$zip->close();}
    }

    private function dir(): string
    {
        $dir=storage_path('app/private/rui-health/exports');
        if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))$this->fail('无法创建私有导出目录。');
        return $dir;
    }

    /** Returns a private temporary file; rows beyond the cap are rejected, never silently truncated. */
    public function download(string $name,string $format,array $headers,iterable $rows): BinaryFileResponse
    {
        if(!in_array($format,['xlsx','csv'],true))$this->fail('仅支持 XLSX 或 CSV。');
        if($format==='xlsx'&&(!class_exists(ZipArchive::class)||!class_exists(XMLWriter::class)))$this->fail('XLSX 需要 PHP zip、xmlwriter 扩展，请启用或选择 CSV。');
        $path=tempnam($this->dir(),'health-');if($path===false)$this->fail('无法创建私有临时文件。');
        try{
            if($format==='csv')$this->writeCsv($path,$headers,$rows);else $this->writeXlsx($path,$headers,$rows);
            clearstatcache(true,$path);
            return response()->download($path,$name.'.'.$format,['Content-Type'=>$format==='csv'?'text/csv; charset=UTF-8':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Cache-Control'=>'private, no-store'])->deleteFileAfterSend(true);
        }catch(\Throwable $e){@unlink($path);throw $e;}
    }

    private function bounded(array $headers,iterable $rows): \Generator
    {
        yield $headers;$count=0;
        foreach($rows as $row){
            if(++$count>self::EXPORT_LIMIT)$this->fail('单次导出超过20000行，请缩小查询范围。');
            yield $row;
        }
    }

    private function writeCsv(string $path,array $headers,iterable $rows): void
    {
        $fp=fopen($path,'wb');if(!$fp)$this->fail('导出文件不可写。');
        try{
            fwrite($fp,"\xEF\xBB\xBF");
            foreach($this->bounded($headers,$rows) as $row){
                $out=array_map(function($v){
                    if($v===null)return '';
                    if(is_int($v))return $v;
                    if($v instanceof WorkbookDecimal&&$v->excelNumeric())return $v->value;
                    $v=(string)$v;
                    // CSV is opened in spreadsheet software: neutralize formula injection.
                    if(preg_match('/^[\s\x{FEFF}]*[=+\-@＝＋－＠]/u',$v)||preg_match('/^[\r\n\t]/',$v))$v="'".$v;
                    return $v;
                },$row);
                if(fputcsv($fp,$out,',','"','')===false)$this->fail('写入 CSV 失败。');
            }
        }finally{fclose($fp);}
    }

    private function column(int $i): string
    {
        $s='';for($i++;$i>0;$i=intdiv($i-1,26))$s=chr(65+($i-1)%26).$s;return $s;
    }

    private function writeXlsx(string $path,array $headers,iterable $rows): void
    {
        $tmp=tempnam($this->dir(),'health-sheet-');if($tmp===false)$this->fail('无法创建工作表临时文件。');
        $zip=new ZipArchive();$opened=false;
        try{
            $w=new XMLWriter();
            if(!$w->openUri($tmp))$this->fail('无法写入工作表。');
            $w->startDocument('1.0','UTF-8', 'yes');$w->startElement('worksheet');$w->writeAttribute('xmlns',self::NS);
            $w->startElement('sheetViews');$w->startElement('sheetView');$w->writeAttribute('workbookViewId','0');$w->startElement('pane');$w->writeAttribute('ySplit','1');$w->writeAttribute('topLeftCell','A2');$w->writeAttribute('activePane','bottomLeft');$w->writeAttribute('state','frozen');$w->endElement();$w->endElement();$w->endElement();
            $w->startElement('sheetFormatPr');$w->writeAttribute('defaultColWidth','18');$w->endElement();$w->startElement('sheetData');$i=0;
            foreach($this->bounded($headers,$rows) as $row){
                $i++;$w->startElement('row');$w->writeAttribute('r',(string)$i);
                foreach(array_values($row) as $j=>$v){
                    if($v===null)continue;
                    $w->startElement('c');$w->writeAttribute('r',$this->column($j).$i);
                    if($i===1)$w->writeAttribute('s','1');
                    if(is_int($v)||($v instanceof WorkbookDecimal&&$v->excelNumeric())){$w->writeAttribute('t','n');$w->writeElement('v',(string)$v);}
                    else{
                        $text=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',(string)$v)??'';
                        $text=preg_replace('/_x([0-9A-Fa-f]{4})_/','_x005F_x$1_',$text)??$text;
                        $w->writeAttribute('t','inlineStr');$w->startElement('is');$w->startElement('t');$w->writeAttribute('xml:space','preserve');$w->text($text);$w->endElement();$w->endElement();
                    }
                    $w->endElement();
                }
                $w->endElement();
            }
            $w->endElement();$w->endElement();$w->endDocument();$w->flush();unset($w);
            if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)$this->fail('无法生成 XLSX。');
            $opened=true;
            $parts=[
                '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
                '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml'=>'<workbook xmlns="'.self::NS.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView/></bookViews><sheets><sheet name="数据" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
                'xl/styles.xml'=>'<styleSheet xmlns="'.self::NS.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF176D56"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            ];
            foreach($parts as $entry=>$xml)if(!$zip->addFromString($entry,'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml))$this->fail('打包 XLSX 失败。');
            if(!$zip->addFile($tmp,'xl/worksheets/sheet1.xml'))$this->fail('打包工作表失败。');
            $ok=$zip->close();$opened=false;if(!$ok)$this->fail('XLSX 文件写入失败。');
        }finally{if($opened)$zip->close();@unlink($tmp);}
    }
}
