<?php
function med_v2_ready(): bool {
  try {
    $st=db()->prepare('SELECT 1 FROM ams_schema_migrations WHERE version=?');$st->execute(['006_medical_pdf_v2']);return (bool)$st->fetchColumn();
  }catch(Throwable $e){return false;}
}
function health_measurements_get(int $id,bool $lock=false): array {
  $st=db()->prepare('SELECT * FROM health_certificate_measurements WHERE health_certificate_id=?'.($lock?' FOR UPDATE':''));
  $st->execute([$id]);return $st->fetch()?:[];
}
function health_measurements_parse(array $input): array {
  $m=[];
  // These are input/format checks, not diagnostic thresholds.
  foreach(['pulse'=>[1,999,0],'respiratory_rate'=>[1,999,0],'temperature_c'=>[1,99,1],'height_cm'=>[1,300,1],'weight_kg'=>[0.1,999,1]] as $key=>[$min,$max,$precision]){
    $raw=str_replace(',','.',trim((string)($input[$key]??'')));
    if($raw===''){$m[$key]=null;continue;}
    if(!preg_match('/^\d+(?:\.\d+)?$/D',$raw)||!is_numeric($raw)||!is_finite((float)$raw)||$raw<$min||$raw>$max||($precision===0&&floor((float)$raw)!=(float)$raw))
      throw new RuntimeException('Masukan angka yang valid untuk '.$key.'.');
    $m[$key]=round((float)$raw,$precision);
  }
  $m['bmi']=$m['height_cm']&&$m['weight_kg']?round($m['weight_kg']/(($m['height_cm']/100)**2),1):null;
  if($m['bmi']!==null&&$m['bmi']>99999.9)throw new RuntimeException('Periksa kembali tinggi dan berat badan.');
  $bp=trim((string)($input['blood_pressure']??''));
  if($bp!==''&&!preg_match('/^[1-9][0-9]{0,2}\s*\/\s*[1-9][0-9]{0,2}$/D',$bp))throw new RuntimeException('Format tekanan darah: sistolik/diastolik.');
  $m['blood_pressure']=$bp!==''?preg_replace('/\s+/','',$bp):null;
  foreach(['visual_od','visual_os'] as $key){
    $v=trim((string)($input[$key]??''));if(strlen($v)>24)throw new RuntimeException('Visus maksimal 24 karakter.');$m[$key]=$v?:null;
  }
  $c=(string)($input['color_vision']??'');
  if(!in_array($c,['','Normal','Parsial','Total','Tidak dapat dinilai'],true))throw new RuntimeException('Pilihan pemeriksaan buta warna tidak valid.');
  $m['color_vision']=$c?:null;
  return $m;
}
function health_measurements_save(int $id,array $m): void {
  $keys=['blood_pressure','pulse','respiratory_rate','temperature_c','height_cm','weight_kg','bmi','visual_od','visual_os','color_vision'];
  $sql='INSERT INTO health_certificate_measurements(health_certificate_id,'.implode(',',$keys).') VALUES('.implode(',',array_fill(0,11,'?')).') ON DUPLICATE KEY UPDATE '.implode(',',array_map(fn($k)=>$k.'=VALUES('.$k.')',$keys));
  db()->prepare($sql)->execute(array_merge([$id],array_map(fn($k)=>$m[$k],$keys)));
}
