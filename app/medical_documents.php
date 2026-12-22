<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/continuous_pdf.php';
require_once __DIR__.'/medical_qr.php';
require_once __DIR__.'/medical_pdf_v2.php';
require_once __DIR__.'/health_measurements.php';
require_once __DIR__.'/controllers/common.php';
require_once __DIR__.'/medical_workflow.php';

function med_types(): array {
  return ['rx'=>'Resep Obat','referral'=>'Surat Rujukan','health'=>'Surat Keterangan Sehat','color_vision'=>'Surat Keterangan Buta Warna','sick'=>'Surat Keterangan Sakit','visit'=>'Hasil Pemeriksaan','consent'=>'Persetujuan Tindakan','lab'=>'Pengantar Laboratorium','radiology'=>'Pengantar Radiologi','other'=>'Surat Keterangan Lainnya'];
}
function med_ready(): bool {
  try {
    $st=db()->prepare('SELECT 1 FROM ams_schema_migrations WHERE version=?');
    $st->execute(['005_medical_documents']);return (bool)$st->fetchColumn();
  } catch(Throwable $e){return false;}
}
function med_require_ready(): void {
  if(!med_ready()){http_response_code(503);exit('Modul dokumen belum dimigrasikan. Hubungi administrator.');}
}
function med_no_cache(): void {
  header('Cache-Control: private, no-store, max-age=0');
  header('Referrer-Policy: no-referrer');
  header('X-Content-Type-Options: nosniff');
  header('X-Robots-Tag: noindex, nofollow, noarchive');
}
function med_source(string $type,int $id,bool $lock=false): ?array {
  // SQL fragments selected only from fixed allowlist.
  $tables=[
    'rx'=>['prescriptions','s.rx_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=v.patient_id','v.patient_id'],
    'referral'=>['referrals','s.referral_no','LEFT JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'sick'=>['sick_letters','s.letter_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'health'=>['health_certificates','s.certificate_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'color_vision'=>['color_vision_certificates','s.certificate_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'consent'=>['consents','s.consent_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'lab'=>['other_medical_letters','s.letter_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'radiology'=>['other_medical_letters','s.letter_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'other'=>['other_medical_letters','s.letter_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'visit'=>['visits','s.visit_no','JOIN visits v ON v.id=s.id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
  ];
  if(!isset($tables[$type])||$id<1||($type==='color_vision'&&!med_workflow_ready()))return null;
  [$table,$number,$joins,$patient]=$tables[$type];
  $st=db()->prepare("SELECT s.*,$number AS source_number,$patient AS source_patient,p.mrn,p.full_name,p.dob,p.gender,p.address,v.visit_no AS linked_visit_no,v.visit_date AS linked_visit_date FROM $table s $joins WHERE s.id=?".(in_array($type,['lab','radiology','other'],true)?" AND s.letter_type=?":"").($lock?' FOR UPDATE':''));
  $st->execute(in_array($type,['lab','radiology','other'],true)?[$id,$type]:[$id]);
  $source=$st->fetch()?:null;
  if($source&&$type==='health'&&med_v2_ready())$source['measurements']=health_measurements_get($id,$lock);
  return $source;
}
function med_latest(string $type,int $source,bool $lock=false): ?array {
  $st=db()->prepare('SELECT id,document_type,source_id,document_number,revision,status,issued_at,expires_at,verification_url FROM medical_documents WHERE document_type=? AND source_id=? ORDER BY revision DESC LIMIT 1'.($lock?' FOR UPDATE':''));
  $st->execute([$type,$source]);return $st->fetch()?:null;
}
function med_status(array $d): string {
  if($d['status']!=='valid')return $d['status'];
  if(!empty($d['expires_at'])&&$d['expires_at']<med_wib_date())return 'expired';
  return 'valid';
}
function med_status_label(string $status): string {
  return ['valid'=>'Valid','revoked'=>'Dicabut','replaced'=>'Digantikan','expired'=>'Kedaluwarsa'][$status]??'Belum terbit';
}
function med_public_origin(): string {
  // Never construct a QR from untrusted Host/X-Forwarded-Host headers.
  $origin=rtrim((string)(config()['public_origin']??(getenv('AMS_PUBLIC_ORIGIN')?:get_settings()['medical_public_origin']??'')),'/');
  if(!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?$~D',$origin))
    throw new RuntimeException('Konfigurasi public_origin HTTPS belum tersedia.');
  return $origin;
}
function med_public_url(string $token): string {
  return med_public_origin().url('/verify.php?t='.$token);
}
function med_mask(string $name): string {
  $parts=preg_split('/\s+/u',trim($name))?:[];
  return implode(' ',array_map(static function($p){
    return preg_match('/^./u',$p,$m)?$m[0].'***':'***';
  },$parts));
}
function med_image_path(string $rel): ?string {
  if(!preg_match('~^/storage/uploads/[a-zA-Z0-9_./-]+$~D',$rel)||str_contains($rel,'..'))return null;
  $base=realpath(__DIR__.'/../storage/uploads');$path=realpath(__DIR__.'/..'.$rel);
  return $base&&$path&&str_starts_with($path,$base.DIRECTORY_SEPARATOR)&&is_file($path)?$path:null;
}
function med_add_image(AMSContinuousPDF $pdf,string $rel,float $width=400,float $height=230): void {
  $path=med_image_path($rel);
  if(!$path||!($info=@getimagesize($path)))throw new RuntimeException('Lampiran gambar tidak ditemukan atau rusak.');
  if($info[2]!==IMAGETYPE_JPEG&&!function_exists('imagecreatefromstring'))throw new RuntimeException('PHP GD diperlukan untuk menyertakan gambar PNG.');
  $pdf->image($path,$width,$height,true);
}
function med_pdf(string $type,array $source,array $doctor,array $settings,string $number,string $issued,?string $verify,?string $code,bool $printA4=false): string {
  return med_pdf_v2($type,$source,$doctor,$settings,$number,$issued,$verify,$code,$printA4);
}

function med_issuer(array $u): array {
  $st=db()->prepare("SELECT id,full_name,sip,role FROM users WHERE id=? AND is_active=1 AND (role='dokter' OR (role='admin' AND COALESCE(sip,'')<>''))");
  $st->execute([(int)$u['id']]);$d=$st->fetch();
  if(!$d||trim((string)$d['full_name'])==='')throw new RuntimeException('Penerbit harus dokter atau admin dokter dengan SIP dan nama terisi.');
  return $d;
}
function med_issue(string $type,int $sourceId,array $u,int $replaceId=0): int {
  $pdo=db();$doctor=med_issuer($u);$settings=get_settings();
  $pdo->beginTransaction();
  try{
    $source=med_source($type,$sourceId,true);
    if(!$source)throw new RuntimeException('Sumber dokumen tidak ditemukan.');
    $last=med_latest($type,$sourceId,true);
    if($last&&med_status($last)==='valid'){
      if(!$replaceId){$pdo->commit();return (int)$last['id'];}
      if((int)$last['id']!==$replaceId)throw new RuntimeException('Dokumen berubah; muat ulang preview revisi.');
    }elseif($replaceId){throw new RuntimeException('Dokumen berubah; muat ulang preview.');}
    if(!med_v2_ready())throw new RuntimeException('Jalankan migrasi 006_medical_pdf_v2 terlebih dahulu.');
    $revision=$last?(int)$last['revision']+1:1;
    $number=($type==='visit'?'HASIL/':'').$source['source_number'].($revision>1?'-R'.$revision:'');
    if(!med_workflow_ready())throw new RuntimeException('Jalankan migrasi 007_medical_workflow_print terlebih dahulu.');
    $token=bin2hex(random_bytes(24));$code=med_reserve_short_code($pdo);
    $verify=med_public_url($token);$issued=now_dt();
    $expires=$type==='health'?($source['expires_at']??null):null;
    if($expires&&$expires<med_wib_date())throw new RuntimeException('Masa berlaku sudah berakhir.');
    $bytes=med_pdf($type,$source,$doctor,$settings,$number,$issued,$verify,$code);
    $printBytes=$type==='visit'?med_pdf($type,$source,$doctor,$settings,$number,$issued,$verify,$code,true):null;
    $st=$pdo->prepare("INSERT INTO medical_documents(document_type,source_id,document_number,revision,patient_id,patient_label,doctor_name,issued_by,verification_url,token_hash,access_hash,pdf_sha256,pdf_bytes,print_pdf_sha256,print_pdf_bytes,issued_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $st->execute([$type,$sourceId,$number,$revision,$source['source_patient'],med_mask($source['full_name']),$doctor['full_name'],$u['id'],$verify,hash('sha256',$token),hash('sha256',$code),hash('sha256',$bytes),$bytes,$printBytes===null?null:hash('sha256',$printBytes),$printBytes,$issued,$expires]);
    $id=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO medical_document_layout_versions(document_id,engine_version) VALUES(?,2)')->execute([$id]);
    if($last&&$last['status']==='valid')$pdo->prepare("UPDATE medical_documents SET status='replaced',replaced_by=? WHERE id=?")->execute([$id,$last['id']]);
    $pdo->prepare("INSERT INTO audit_logs(created_at,user_id,action,meta) VALUES(?,?,?,?)")->execute([$issued,$u['id'],'medical_document_issue',json_encode(['id'=>$id,'type'=>$type,'source_id'=>$sourceId])]);
    $pdo->commit();return $id;
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function med_revoke(int $id,string $reason,array $u): void {
  med_issuer($u);$pdo=db();$pdo->beginTransaction();
  try{
    $st=$pdo->prepare("UPDATE medical_documents SET status='revoked',revoked_at=?,revoked_by=?,revoked_reason=? WHERE id=? AND status='valid'");
    $st->execute([now_dt(),$u['id'],$reason,$id]);
    if($st->rowCount()!==1)throw new RuntimeException('Dokumen tidak dapat dicabut.');
    $pdo->prepare('INSERT INTO audit_logs(created_at,user_id,action,meta) VALUES(?,?,?,?)')->execute([now_dt(),$u['id'],'medical_document_revoke',json_encode(['id'=>$id])]);
    $pdo->commit();
  }catch(Throwable $e){$pdo->rollBack();throw $e;}
}
function med_stream(array $row,bool $download=false): void {
  med_no_cache();$bytes=$row['pdf_bytes'];
  if(!is_string($bytes)||!hash_equals($row['pdf_sha256'],hash('sha256',$bytes))){http_response_code(409);exit('Integritas soft copy tidak sesuai.');}
  header('Content-Type: application/pdf');
  header('X-AMS-PDF-SHA256: '.$row['pdf_sha256']);
  header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.preg_replace('/[^a-zA-Z0-9_-]/','_',$row['document_number']).'.pdf'.'"');
  header('Content-Length: '.strlen($bytes));echo $bytes;exit;
}
