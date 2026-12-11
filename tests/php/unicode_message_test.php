<?php
// Load the real command class without booting Jeedom or using any socket/modem.
class eqLogic {}
class cmd {}
class log {public static $warnings=0; public static function add($a,$b,$c){if($b=='warning'){self::$warnings++;}}}
function __($a,$b=''){return $a;}
require_once __DIR__ . '/../../core/class/sms.class.php';
function check($condition, $message) {
 if (!$condition) {throw new RuntimeException($message);}
}
$cases=array(
 array(str_repeat('a',159).'é',160,1),
 array(str_repeat('a',159).'éZ',160,2),
 array(str_repeat('é',161),160,2),
 array(str_repeat('€',141),140,2),
 array("Température : 19 °C\nFenêtre fermée",10,4),
 array('你好世界',2,2),
 array('A🙂B',2,2),
 array("e\u{0301}e\u{0301}",1,4),
 array(str_repeat('A',280),140,2),
 array('',140,1),
);
foreach($cases as $case){
 list($text,$limit,$expectedCount)=$case;
 $parts=smsCmd::splitMessage($text,(string)$limit);
 check(count($parts)===$expectedCount,'Unexpected part count');
 check(implode('',$parts)===$text,'Text changed during splitting');
 foreach($parts as $part){
  check(preg_match_all('/./us',$part)<=$limit,'Part exceeds character limit');
  $json=json_encode(array('message'=>$part));
  check($json!==false,'Invalid JSON chunk');
  check(json_decode($json,true)['message']===$part,'JSON text changed');
 }
}
foreach(array(0,-1,'','bad','1.5') as $limit){
 try{smsCmd::splitMessage('test',$limit);}catch(InvalidArgumentException $e){continue;}
 throw new RuntimeException('Invalid limit accepted');
}
try{smsCmd::splitMessage("bad\xC3",140);throw new RuntimeException('Invalid UTF-8 accepted');}catch(InvalidArgumentException $e){}
$limits=array(array(140,140),array('140',140),array(' 140',140),array('140.0',140),array('1e2',100),array('1.5',1),array('160',160));
foreach($limits as $l){check(smsCmd::getMessageLimit($l[0])===$l[1],'Unexpected limit for '.var_export($l[0],true));}
check(log::$warnings===0,'Valid limit logged a warning');
foreach(array('abc','',null,0,'0',-1,'-5',true,array()) as $l){check(smsCmd::getMessageLimit($l)===140,'Invalid limit not replaced by 140: '.var_export($l,true));}
check(log::$warnings===9,'Invalid limit not logged');
echo "Unicode splitting: 10 text cases, 6 invalid inputs and 16 limit configurations passed\n";
