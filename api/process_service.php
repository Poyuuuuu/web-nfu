<?php
const PROCESS_TOOLS = ['平刀','球刀','鑽頭','面銑刀','鉸刀','絲攻'];
function processPayload(array $input): array {
 $out=[];
 foreach (['case_name'=>150,'vendor_name'=>150,'material'=>150,'machine'=>150,'controller'=>50,'feed_unit'=>30,'strategy'=>10000] as $key=>$max) {
  $v=$input[$key]??'';
  if (!is_string($v)||mb_strlen($v)>$max) throw new InvalidArgumentException('文字欄位格式或長度不正確：'.$key);
  $out[$key]=trim($v);
 }
 if ($out['case_name']===''||$out['vendor_name']==='') throw new InvalidArgumentException('請填寫案件名稱與廠商名稱。');
 if (!in_array($out['controller'],['','FANUC','HEIDENHAIN','Siemens','其他'],true)) throw new InvalidArgumentException('控制器格式不正確。');
 if (!in_array($out['feed_unit'],['mm/min','mm/rev','未確認'],true)) throw new InvalidArgumentException('請選擇進給單位。');
 foreach (['vendor','ours'] as $side) {
  $row=$input[$side]??[];
  if (!is_array($row)) throw new InvalidArgumentException('比較資料格式錯誤。');
  foreach (['time','speed','feed','tools','cost'] as $key) {
   $v=$row[$key]??null;
   if ($v===null||$v==='') {$out[$side][$key]=null;continue;}
   if (!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||($key==='tools'&&floor((float)$v)!=(float)$v)) throw new InvalidArgumentException('數值須為非負有限數字，刀具數須為整數。');
   $out[$side][$key]=(float)$v;
  }
  $nc=$row['nc']??'';
  if (!is_string($nc)||!mb_check_encoding($nc,'UTF-8')||mb_strlen($nc)>500000) throw new InvalidArgumentException('NC 須為 UTF-8，且最多 500,000 字元。');
  $out[$side]['nc']=$nc;
  $types=$row['tool_types']??[];
  if (!is_array($types)) throw new InvalidArgumentException('刀具類型不正確。');
  foreach ($types as $type) if (!is_string($type)||!in_array($type,PROCESS_TOOLS,true)) throw new InvalidArgumentException('刀具類型不正確。');
  $out[$side]['tool_types']=array_values(array_unique($types));
 }
 return $out;
}
function processStorage(): string {
 $path=getenv('PROCESS_UPLOAD_DIR') ?: 'C:/xampp/private/web-nfu-process';
 if (!is_dir($path)&&!mkdir($path,0700,true)&&!is_dir($path)) throw new RuntimeException('無法建立附件目錄。');
 return $path;
}
