<?php
require_once __DIR__.'/../app/medical_qr.php';
require_once __DIR__.'/../app/continuous_pdf.php';
function check($condition,$label){if(!$condition){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
$fixtures=[
  ['https://practice.example/AMS/verify.php?t='.str_repeat('ab',24),'52dc62e87c25124b5ec8797d47fd2374934da4cd718cf1c00d3f20c37b653363'],
  [str_repeat('A',192),'c55eea1e98d6155d5afdcbdeb467493bb3afd5a377697a76d6be6f0af271134a']
];
foreach($fixtures as [$url,$expected]){
  $m=medical_qr_matrix($url);
  check(count($m)===49&&count($m[0])===49,'QR version 8');
  $flat='';foreach($m as $row)foreach($row as $v)$flat.=$v?'1':'0';
  check(hash('sha256',$flat)===$expected,'Matrix matches independent Arase QR reference');
}
try{medical_qr_matrix(str_repeat('A',193));check(false,'Oversize rejected');}catch(RuntimeException $e){check(true,'Oversize rejected');}
$pdf=new AMSContinuousPDF('a5');$pdf->text('RESEP UJI');$pdf->qr(medical_qr_matrix($fixtures[0][0]));$bytes=$pdf->bytes();
check(str_starts_with($bytes,'%PDF-1.4'),'PDF header');check(str_contains($bytes,'/MediaBox [0 0 419.53 595.28]'),'A5 exact page dimensions');
$pdf=new AMSContinuousPDF('a4');$pdf->text(str_repeat("Test\n",250));$bytes=$pdf->bytes();check(!str_contains($bytes,'/Count 1 >>'),'Long A4 PDF paginates');
