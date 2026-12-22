<?php
require_once __DIR__.'/../app/medical_documents.php';
function check($condition,$label){if(!$condition)throw new RuntimeException('FAIL '.$label);echo "OK $label\n";}
$dir=$argv[1]??sys_get_temp_dir();
$m=health_measurements_parse(['height_cm'=>'170','weight_kg'=>'87.8','blood_pressure'=>'120 / 80','pulse'=>'72','respiratory_rate'=>'18','temperature_c'=>'36.6','color_vision'=>'Normal','visual_od'=>'1.0','visual_os'=>'1.0']);
check($m['bmi']===30.4,'BMI computed');check($m['blood_pressure']==='120/80','BP normalized');
check(health_measurements_parse([])['color_vision']===null,'Blank is not normal');
try{health_measurements_parse(['weight_kg'=>'x']);throw new LogicException('Bad value accepted');}catch(RuntimeException $e){check(true,'Invalid value rejected');}
$s=['id'=>1,'full_name'=>'Pasien Contoh','mrn'=>'RM000123','dob'=>'1990-05-10','gender'=>'L','address'=>'Jl. Melati No. 12, Tanjung Pandan','occupation'=>'Karyawan','exam_date'=>'2026-12-22','purpose'=>'Administrasi pekerjaan','findings'=>'Hasil pemeriksaan lainnya sesuai temuan dokter.','conclusion'=>'Dalam keadaan sehat berdasarkan pemeriksaan.','expires_at'=>'2027-03-22','measurements'=>$m,'start_date'=>'2026-12-22','end_date'=>'2026-12-24','diagnosis'=>'Diagnosis contoh','notes'=>'Catatan contoh','content'=>"R/ Obat contoh\nS. 1 x 1 sesuai instruksi dokter", 'referred_to_doctor'=>'Dokter tujuan','referred_to_specialty'=>'Poli tujuan','destination'=>'Fasilitas contoh','procedure_name'=>'Tindakan contoh','signer_name'=>'Pasien Contoh','signer_relation'=>'Pasien'];
$d=['full_name'=>'dr. Dokter Contoh, Sp.Rad(K)','sip'=>'SIP-TEST'];
$settings=['clinic_name'=>'Praktik Dokter Contoh','clinic_address'=>'Jl. Sudirman No. 10, Tanjung Pandan, Belitung'];
$url='https://practice.example/verify.php?t='.str_repeat('ab',24);$code='083729';
$s['color_vision']='Normal';
foreach(['health','color_vision','sick','rx','referral','lab','radiology','other','consent'] as $type){
  $b=med_pdf($type,$s,$d,$settings,'TEST/2026/0001','2026-12-22 10:00:00',$type==='consent'?null:$url,$code);
  if($type!=='consent')check(str_contains($b,'(083729) Tj'),'six digit code with leading zero visible');
  check(str_starts_with($b,'%PDF-1.4'),$type.' valid header');
  check(str_contains($b,'/Count 1 >>'),$type.' fixture single page');
  check(str_contains($b,$type==='rx'?'/MediaBox [0 0 419.53 595.28]':'/MediaBox [0 0 595.28 841.89]'),$type.' exact size');
  file_put_contents($dir.'/'.$type.'.pdf',$b);
}
$s['findings']=str_repeat("Temuan panjang\n",300);
try{med_pdf('health',$s,$d,$settings,'TEST','2026-12-22',$url,$code);throw new LogicException('Overflow not rejected');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'halaman'),'One-page overflow rejected');}
$s['content']=str_repeat("R/ Obat contoh\n",200);$b=med_pdf('rx',$s,$d,$settings,'TEST','2026-12-22',$url,$code);
check(!str_contains($b,'/Count 1 >>'),'Long prescription paginates without clipping');
