<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/continuous_pdf.php';
require_once __DIR__.'/medical_qr.php';
require_once __DIR__.'/controllers/common.php';

function med_types(): array {
  return ['rx'=>'Resep Obat','referral'=>'Surat Rujukan','health'=>'Surat Keterangan Sehat','sick'=>'Surat Keterangan Sakit','visit'=>'Hasil Pemeriksaan','consent'=>'Persetujuan Tindakan','lab'=>'Pengantar Laboratorium','radiology'=>'Pengantar Radiologi','other'=>'Surat Keterangan Lainnya'];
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
    'consent'=>['consents','s.consent_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'lab'=>['other_medical_letters','s.letter_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'radiology'=>['other_medical_letters','s.letter_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'other'=>['other_medical_letters','s.letter_no','JOIN visits v ON v.id=s.visit_id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
    'visit'=>['visits','s.visit_no','JOIN visits v ON v.id=s.id JOIN patients p ON p.id=s.patient_id','s.patient_id'],
  ];
  if(!isset($tables[$type])||$id<1)return null;
  [$table,$number,$joins,$patient]=$tables[$type];
  $st=db()->prepare("SELECT s.*,$number AS source_number,$patient AS source_patient,p.mrn,p.full_name,p.dob,p.gender,p.address,v.visit_no AS linked_visit_no,v.visit_date AS linked_visit_date FROM $table s $joins WHERE s.id=?".(in_array($type,['lab','radiology','other'],true)?" AND s.letter_type=?":"").($lock?' FOR UPDATE':''));
  $st->execute(in_array($type,['lab','radiology','other'],true)?[$id,$type]:[$id]);return $st->fetch()?:null;
}
function med_latest(string $type,int $source,bool $lock=false): ?array {
  $st=db()->prepare('SELECT id,document_type,source_id,document_number,revision,status,issued_at,expires_at,verification_url FROM medical_documents WHERE document_type=? AND source_id=? ORDER BY revision DESC LIMIT 1'.($lock?' FOR UPDATE':''));
  $st->execute([$type,$source]);return $st->fetch()?:null;
}
function med_status(array $d): string {
  if($d['status']!=='valid')return $d['status'];
  if(!empty($d['expires_at'])&&$d['expires_at']<date('Y-m-d'))return 'expired';
  return 'valid';
}
function med_status_label(string $status): string {
  return ['valid'=>'Valid','revoked'=>'Dicabut','replaced'=>'Digantikan','expired'=>'Kedaluwarsa'][$status]??'Belum terbit';
}
function med_public_url(string $token): string {
  // Never construct a QR from untrusted Host/X-Forwarded-Host headers.
  $origin=rtrim((string)(config()['public_origin']??(getenv('AMS_PUBLIC_ORIGIN')?:get_settings()['medical_public_origin']??'')),'/');
  if(!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?$~D',$origin))
    throw new RuntimeException('Konfigurasi public_origin HTTPS belum tersedia.');
  return $origin.url('/verify.php?t='.$token);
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
  $pdf=new AMSContinuousPDF($type==='rx'?'a5':($type==='visit'&&!$printA4?'continuous':'a4'));
  if(!empty($settings['logo_path'])&&med_image_path($settings['logo_path']))med_add_image($pdf,$settings['logo_path'],48,48);
  $pdf->text((string)($settings['clinic_name']??$settings['brand_title']??'Praktik Dokter'),16,true);
  $pdf->text((string)($settings['clinic_address']??''),9);
  if(!empty($doctor['sip'])||!empty($settings['clinic_sip']))$pdf->text('SIP: '.(($doctor['sip']??'')?:($settings['clinic_sip']??'')),9);
  $pdf->rule();
  $pdf->text(strtoupper(med_types()[$type]),14,true);
  $pdf->text('Nomor: '.$number.' | Tanggal terbit: '.$issued,10);
  if($verify===null)$pdf->text('DRAF / BELUM DITERBITKAN - BUKAN DOKUMEN VALID',11,true);
  $pdf->heading('Identitas pasien');
  $pdf->text('Nama: '.$source['full_name'].' | No. RM: '.$source['mrn']);
  $pdf->text('Tanggal lahir: '.($source['dob']?:'-').' | JK: '.$source['gender']);
  if($type!=='rx')$pdf->text('Alamat: '.($source['address']??''));
  $pdf->text('Kunjungan: '.($source['linked_visit_no']??'-').' | '.($source['linked_visit_date']??'-'),9);
  $fields=[
    'rx'=>['R/'=>'content'],
    'referral'=>['Dokter tujuan'=>'referred_to_doctor','Spesialis / fasilitas'=>'referred_to_specialty','Diagnosis / alasan rujukan'=>'diagnosis'],
    'health'=>['Tanggal pemeriksaan'=>'exam_date','Pekerjaan'=>'occupation','Keperluan surat'=>'purpose','Hasil pemeriksaan'=>'findings','Kesimpulan dokter'=>'conclusion','Berlaku sampai'=>'expires_at'],
    'sick'=>['Istirahat mulai'=>'start_date','Sampai dengan'=>'end_date','Diagnosis'=>'diagnosis','Catatan'=>'notes'],
    'visit'=>['Anamnesa'=>'anamnesis','Pemeriksaan fisik'=>'physical_exam','Ekspertise / Kesimpulan USG'=>'usg_report','Diagnosis akhir'=>'diagnosis','ICD-10'=>'diagnosis_icd10','ICD-9 USG'=>'usg_icd9','Terapi'=>'therapy'],
    'lab'=>['Tujuan pemeriksaan'=>'destination','Pemeriksaan yang diminta'=>'content','Keterangan klinis'=>'notes'],
    'radiology'=>['Tujuan pemeriksaan'=>'destination','Pemeriksaan yang diminta'=>'content','Keterangan klinis'=>'notes'],
    'other'=>['Keperluan'=>'destination','Isi surat'=>'content','Catatan'=>'notes'],
    'consent'=>['Tindakan'=>'procedure_name','Diagnosis'=>'diagnosis','Risiko'=>'risks','Manfaat'=>'benefits','Alternatif'=>'alternatives','Catatan'=>'notes']
  ];
  if($type==='health')$pdf->text('Berdasarkan pemeriksaan pada tanggal tersebut, dokter menerangkan hasil pemeriksaan kesehatan berikut.');
  foreach($fields[$type] as $label=>$field)if(trim((string)($source[$field]??''))!==''){$pdf->heading($label);$pdf->text((string)$source[$field]);}
  if($type==='visit'){
    $st=db()->prepare('SELECT file_path,caption FROM usg_images WHERE visit_id=? ORDER BY sort_order,id');$st->execute([$source['id']]);
    foreach($st->fetchAll() as $im){$pdf->heading('Foto USG');med_add_image($pdf,$im['file_path']);if($im['caption'])$pdf->text($im['caption'],9);}
  }
  if($type==='consent'){
    $pdf->heading('Pernyataan persetujuan');
    $pdf->text('Saya menyatakan telah menerima penjelasan mengenai tindakan di atas, memahami manfaat, risiko, serta alternatif, dan menyetujui tindakan dilakukan.');
    $pdf->text('Pasien/keluarga: '.($source['signer_name']?:$source['full_name']).' ('.($source['signer_relation']??'').')');
    if(!empty($source['signature_path']))med_add_image($pdf,$source['signature_path'],135,65);
    elseif($verify!==null)throw new RuntimeException('Persetujuan pasien/keluarga belum ditandatangani.');
  }
  if($verify!==null)$pdf->reserve(205);
  $pdf->rule();
  $pdf->text('Dokter penerbit: '.$doctor['full_name'],11,true);
  if($verify!==null){
    $pdf->text('Dokumen elektronik. Pindai QR untuk mengecek status penerbitan.',9);
    $pdf->text('Kode akses soft copy: '.$code,10,true);
    $pdf->qr(medical_qr_matrix($verify),125);
  }
  return $pdf->bytes();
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
    $revision=$last?(int)$last['revision']+1:1;
    $number=($type==='visit'?'HASIL/':'').$source['source_number'].($revision>1?'-R'.$revision:'');
    $token=bin2hex(random_bytes(24));$code=strtoupper(bin2hex(random_bytes(8)));
    $verify=med_public_url($token);$issued=now_dt();
    $expires=$type==='health'?($source['expires_at']??null):null;
    if($expires&&$expires<date('Y-m-d'))throw new RuntimeException('Masa berlaku sudah berakhir.');
    $bytes=med_pdf($type,$source,$doctor,$settings,$number,$issued,$verify,$code);
    $printBytes=$type==='visit'?med_pdf($type,$source,$doctor,$settings,$number,$issued,$verify,$code,true):null;
    $st=$pdo->prepare("INSERT INTO medical_documents(document_type,source_id,document_number,revision,patient_id,patient_label,doctor_name,issued_by,verification_url,token_hash,access_hash,pdf_sha256,pdf_bytes,print_pdf_sha256,print_pdf_bytes,issued_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $st->execute([$type,$sourceId,$number,$revision,$source['source_patient'],med_mask($source['full_name']),$doctor['full_name'],$u['id'],$verify,hash('sha256',$token),hash('sha256',$code),hash('sha256',$bytes),$bytes,$printBytes===null?null:hash('sha256',$printBytes),$printBytes,$issued,$expires]);
    $id=(int)$pdo->lastInsertId();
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
  header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.preg_replace('/[^a-zA-Z0-9_-]/','_',$row['document_number']).'.pdf"');
  header('Content-Length: '.strlen($bytes));echo $bytes;exit;
}
