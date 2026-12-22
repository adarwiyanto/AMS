<?php
/**
 * Local QR encoder, fixed version 8-L, byte mode, mask 0.
 * No external HTTP calls. URL length must be <=192 ASCII bytes.
 */
function medical_qr_mul(int $a,int $b): int {
  $r=0;
  while ($b) { if ($b&1) $r^=$a; $a<<=1;if($a&256)$a^=0x11d;$b>>=1; }
  return $r;
}
function medical_qr_ecc(array $data): array {
  $gen=[1];$root=1;
  for($i=0;$i<24;$i++){
    $next=array_fill(0,count($gen)+1,0);
    foreach($gen as $j=>$v){$next[$j]^=$v;$next[$j+1]^=medical_qr_mul($v,$root);}
    $gen=$next;$root=medical_qr_mul($root,2);
  }
  $r=array_merge($data,array_fill(0,24,0));
  for($i=0;$i<count($data);$i++){
    $factor=$r[$i];foreach($gen as $j=>$v)$r[$i+$j]^=medical_qr_mul($factor,$v);
  }
  return array_slice($r,-24);
}
function medical_qr_bch(int $data,int $shift,int $poly): int {
  $r=$data<<$shift;
  for($i=$shift+8;$i>=$shift;$i--) if(($r>>$i)&1)$r^=$poly<<($i-$shift);
  return ($data<<$shift)|$r;
}
function medical_qr_matrix(string $url): array {
  if(strlen($url)>192 || !preg_match('/^[\x20-\x7e]+$/D',$url)) throw new RuntimeException('URL verifikasi terlalu panjang atau tidak valid.');
  $bits='0100'.str_pad(decbin(strlen($url)),8,'0',STR_PAD_LEFT);
  foreach(str_split($url) as $c)$bits.=str_pad(decbin(ord($c)),8,'0',STR_PAD_LEFT);
  $bits.=str_repeat('0',min(4,1552-strlen($bits)));
  $bits.=str_repeat('0',(8-strlen($bits)%8)%8);
  $data=array_map('bindec',str_split($bits,8));
  for($i=0;count($data)<194;$i++)$data[]=$i%2===0?236:17;
  $a=array_slice($data,0,97);$b=array_slice($data,97);$ea=medical_qr_ecc($a);$eb=medical_qr_ecc($b);
  $interleaved=[];foreach([[$a,$b],[$ea,$eb]] as [$x,$y])foreach($x as $i=>$byte){$interleaved[]=$byte;$interleaved[]=$y[$i];}
  $stream='';foreach($interleaved as $byte)$stream.=str_pad(decbin($byte),8,'0',STR_PAD_LEFT);
  $n=49;$m=array_fill(0,$n,array_fill(0,$n,null));
  foreach([[0,0],[$n-7,0],[0,$n-7]] as [$row,$col]){
    for($r=-1;$r<=7;$r++)for($c=-1;$c<=7;$c++){
      if($row+$r<0||$col+$c<0||$row+$r>=$n||$col+$c>=$n)continue;
      $m[$row+$r][$col+$c]=(0<=$r&&$r<=6&&($c===0||$c===6))||(0<=$c&&$c<=6&&($r===0||$r===6))||(2<=$r&&$r<=4&&2<=$c&&$c<=4);
    }
  }
  foreach([6,24,42] as $row)foreach([6,24,42] as $col){
    if($m[$row][$col]!==null)continue;
    for($r=-2;$r<=2;$r++)for($c=-2;$c<=2;$c++)$m[$row+$r][$col+$c]=max(abs($r),abs($c))!==1;
  }
  for($i=8;$i<$n-8;$i++){if($m[$i][6]===null)$m[$i][6]=$i%2===0;if($m[6][$i]===null)$m[6][$i]=$i%2===0;}
  $format=medical_qr_bch(8,10,0x537)^0x5412; // L, mask zero
  for($i=0;$i<15;$i++){
    $v=(bool)(($format>>$i)&1);
    $m[$i<6?$i:($i<8?$i+1:$n-15+$i)][8]=$v;
    $m[8][$i<8?$n-$i-1:($i===8?7:14-$i)]=$v;
  }
  $m[$n-8][8]=true;
  $version=medical_qr_bch(8,12,0x1f25);
  for($i=0;$i<18;$i++){$v=(bool)(($version>>$i)&1);$m[intdiv($i,3)][$i%3+$n-11]=$v;$m[$i%3+$n-11][intdiv($i,3)]=$v;}
  $idx=0;$up=true;
  for($col=$n-1;$col>0;$col-=2){
    if($col===6)$col--;
    for($i=0;$i<$n;$i++){
      $row=$up?$n-1-$i:$i;
      for($offset=0;$offset<2;$offset++){
        $c=$col-$offset;if($m[$row][$c]!==null)continue;
        $dark=isset($stream[$idx])&&$stream[$idx]==='1';$idx++;
        $m[$row][$c]=($dark!==(($row+$c)%2===0));
      }
    }
    $up=!$up;
  }
  if($idx!==strlen($stream))throw new RuntimeException('QR encoding failed.');
  return $m;
}
