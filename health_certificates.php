<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/medical_documents.php';
auth_require_role(['admin','dokter','perawat']);med_require_ready();med_no_cache();csrf_validate();
$u=auth_user();$settings=get_settings();$visitId=(int)($_GET['visit_id']??$_POST['visit_id']??0);
$editId=(int)($_GET['edit_id']??$_POST['edit_id']??0);
$editing=$editId?med_source('health',$editId):null;
if($editId&&!$editing){http_response_code(404);exit('Surat tidak ditemukan.');}
if($editing)$visitId=(int)$editing['visit_id'];
$visit=$visitId?med_source('visit',$visitId):null;
$v2=med_v2_ready();$m=$editing['measurements']??[];
$editUrl='/health_certificates.php?visit_id='.$visitId.($editId?'&edit_id='.$editId:'');
$canIssue=in_array($u['role'],['admin','dokter'],true);
if(is_post()){
  if(!$canIssue){http_response_code(403);exit('Forbidden');}
  if(!$v2){http_response_code(503);exit('Jalankan migrasi 006_medical_pdf_v2 terlebih dahulu.');}
  if(!$visit){flash_set('err','Pilih kunjungan yang sudah diperiksa.');redirect('/health_certificates.php');}
  $purpose=trim((string)($_POST['purpose']??''));$occupation=trim((string)($_POST['occupation']??''));
  $conclusion=trim((string)($_POST['conclusion']??''));$findings=trim((string)($_POST['findings']??''));
  $expires=trim((string)($_POST['expires_at']??''));$examDate=substr((string)$visit['visit_date'],0,10);
  $validDate=static function(string $s):bool{
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d&&$d->format('Y-m-d')===$s;
  };
  if($purpose===''||strlen($purpose)>255||strlen($occupation)>150||$conclusion===''||($expires!==''&&(!$validDate($expires)||$expires<date('Y-m-d')))){
    flash_set('err','Keperluan, kesimpulan, dan tanggal berlaku yang valid diperlukan.');redirect($editUrl);
  }
  try{$measurements=health_measurements_parse($_POST);}catch(RuntimeException $e){flash_set('err',$e->getMessage());redirect($editUrl);}
  $pdo=db();$pdo->beginTransaction();
  try{
    $doctor=med_issuer($u);
    if($editId){
      $locked=med_source('health',$editId,true);
      if(!$locked)throw new RuntimeException('Surat tidak ditemukan.');
      $pdo->prepare('UPDATE health_certificates SET purpose=?,occupation=?,findings=?,conclusion=?,expires_at=? WHERE id=?')->execute([$purpose,$occupation,$findings,$conclusion,$expires?:null,$editId]);
      health_measurements_save($editId,$measurements);
      $pdo->prepare('INSERT INTO audit_logs(created_at,user_id,action,meta) VALUES(?,?,?,?)')->execute([now_dt(),$u['id'],'health_certificate_edit',json_encode(['source_id'=>$editId])]);
      $latest=med_latest('health',$editId,true);
      $pdo->commit();redirect('/document.php?type=health&id='.$editId.($latest&&med_status($latest)==='valid'?'&revision=1':''));
    }
    $key='SKS-'.date('Ym');
    $pdo->prepare('INSERT INTO medical_document_sequences(sequence_key,last_number) VALUES(?,1) ON DUPLICATE KEY UPDATE last_number=last_number+1')->execute([$key]);
    $st=$pdo->prepare('SELECT last_number FROM medical_document_sequences WHERE sequence_key=? FOR UPDATE');$st->execute([$key]);$num=(int)$st->fetchColumn();
    $number='SKS/'.date('Y/m').'/'.str_pad((string)$num,4,'0',STR_PAD_LEFT);
    $pdo->prepare('INSERT INTO health_certificates(visit_id,patient_id,doctor_id,certificate_no,exam_date,purpose,occupation,findings,conclusion,expires_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$visitId,$visit['source_patient'],$doctor['id'],$number,$examDate,$purpose,$occupation,$findings,$conclusion,$expires?:null,now_dt()]);
    $id=(int)$pdo->lastInsertId();health_measurements_save($id,$measurements);$pdo->commit();redirect('/document.php?type=health&id='.$id);
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash_set('err','Surat sehat belum dapat disimpan.');redirect($editUrl);}
}
$q=trim((string)($_GET['q']??''));
$st=db()->prepare('SELECT v.id,v.visit_no,v.visit_date,p.full_name,p.mrn FROM visits v JOIN patients p ON p.id=v.patient_id WHERE p.full_name LIKE ? OR p.mrn LIKE ? OR v.visit_no LIKE ? ORDER BY v.visit_date DESC LIMIT 100');$st->execute(['%'.$q.'%','%'.$q.'%','%'.$q.'%']);$visits=$st->fetchAll();
$st=db()->prepare('SELECT h.*,p.full_name,d.status AS doc_status,d.expires_at AS doc_expiry FROM health_certificates h JOIN patients p ON p.id=h.patient_id LEFT JOIN medical_documents d ON d.id=(SELECT MAX(md.id) FROM medical_documents md WHERE md.document_type=\'health\' AND md.source_id=h.id) WHERE (?=0 OR h.visit_id=?) ORDER BY h.created_at DESC LIMIT 100');$st->execute([$visitId,$visitId]);$rows=$st->fetchAll();
$title='Surat Keterangan Sehat';require __DIR__.'/app/views/partials/header.php';
?>
<section class="doc-page-heading"><h1>Surat Keterangan Sehat</h1><p>Pemeriksaan kesehatan dan penerbitan surat dengan QR Code.</p></section>
<div class="doc-workspace">
<section class="card"><h2 class="h1"><?= $editing?'Ubah Data Surat Keterangan Sehat':'Buat Surat Keterangan Sehat' ?></h2>
  <?php if(!$v2):?><p class="doc-badge expired">Migrasi 006 diperlukan untuk membuat atau mengubah surat.</p><?php endif;?>
  <?php if(!$visit):?>
    <form method="get" class="doc-filter"><label>Cari pasien / kunjungan<input class="input" name="q" value="<?= e($q) ?>" placeholder="Nama, MRN, atau nomor kunjungan"></label><button class="btn secondary" type="submit">Cari</button></form>
    <div class="doc-table-scroll"><table class="table"><thead><tr><th>Pasien</th><th>Tanggal Kunjungan</th><th></th></tr></thead><tbody><?php foreach($visits as $v):?><tr><td><strong><?= e($v['full_name']) ?></strong><br><span class="muted"><?= e($v['mrn']) ?></span></td><td><?= e($v['visit_date']) ?></td><td><a class="btn small" href="<?= e(url('/health_certificates.php?visit_id='.$v['id'])) ?>">Pilih</a></td></tr><?php endforeach;?></tbody></table></div>
  <?php elseif($canIssue&&$v2):?>
    <form method="post" class="grid doc-form">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="visit_id" value="<?= $visitId ?>"><input type="hidden" name="edit_id" value="<?= $editId ?>">
      <div class="col-6"><label for="patientName">Nama pasien</label><input id="patientName" class="input" value="<?= e($visit['full_name']) ?>" readonly></div>
      <div class="col-6"><label for="examDate">Tanggal pemeriksaan</label><input id="examDate" class="input" value="<?= e(substr($visit['visit_date'],0,10)) ?>" readonly></div>
      <div class="col-6"><label for="occasion">Keperluan surat *</label><input id="occasion" class="input" name="purpose" value="<?= e((string)($editing['purpose']??'')) ?>" list="purposes" maxlength="255" required placeholder="Pekerjaan, pendidikan, dll."><datalist id="purposes"><option value="Melamar pekerjaan"><option value="Pendidikan"><option value="Administrasi"><option value="Perjalanan"><option value="Kegiatan olahraga"></datalist></div>
      <div class="col-6"><label for="occupation">Pekerjaan</label><input id="occupation" class="input" name="occupation" value="<?= e((string)($editing['occupation']??'')) ?>" maxlength="150"></div>
      <div class="col-12"><h3>Hasil pemeriksaan</h3><p class="muted">Isi hanya hasil yang benar-benar diperiksa. Kosong berarti tidak diperiksa.</p></div>
      <?php foreach(['blood_pressure'=>['Tekanan darah (mmHg)','text','120/80',null,null,null],'pulse'=>['Nadi (x/menit)','number','',1,999,1],'respiratory_rate'=>['Pernapasan (x/menit)','number','',1,999,1],'temperature_c'=>['Suhu (°C)','number','',1,99,0.1],'height_cm'=>['Tinggi badan (cm)','number','',1,300,0.1],'weight_kg'=>['Berat badan (kg)','number','',0.1,999,0.1]] as $key=>[$label,$type,$placeholder,$min,$max,$step]):?>
      <div class="col-6"><label for="<?= e($key) ?>"><?= e($label) ?></label><input id="<?= e($key) ?>" class="input" name="<?= e($key) ?>" type="<?= e($type) ?>" placeholder="<?= e($placeholder) ?>" value="<?= e((string)($m[$key]??'')) ?>" <?php if($min!==null):?>min="<?= $min ?>" max="<?= $max ?>" step="<?= $step ?>"<?php endif;?>></div>
      <?php endforeach;?>
      <div class="col-6"><label for="bmi_display">BMI (kg/m²)</label><input class="input" id="bmi_display" value="<?= e((string)($m['bmi']??'')) ?>" readonly></div>
      <div class="col-6"><label for="color_vision">Buta warna</label><select id="color_vision" class="input" name="color_vision"><?php foreach([''=>'Tidak diperiksa','Normal'=>'Normal','Parsial'=>'Parsial','Total'=>'Total','Tidak dapat dinilai'=>'Tidak dapat dinilai'] as $val=>$label):?><option value="<?= e($val) ?>" <?= ($m['color_vision']??'')===$val?'selected':'' ?>><?= e($label) ?></option><?php endforeach;?></select></div>
      <?php foreach(['visual_od'=>'Visus OD','visual_os'=>'Visus OS'] as $key=>$label):?><div class="col-6"><label for="<?= e($key) ?>"><?= e($label) ?></label><input class="input" id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="24" value="<?= e((string)($m[$key]??'')) ?>"></div><?php endforeach;?>
      <div class="col-12"><label for="findings">Temuan pemeriksaan lainnya</label><textarea id="findings" class="input" name="findings"><?= e((string)($editing['findings']??$visit['physical_exam']??'')) ?></textarea><p class="muted">Data awal diambil dari pemeriksaan fisik. Lengkapi temuan lain yang relevan.</p></div>
      <div class="col-12"><label for="conclusion">Kesimpulan dokter *</label><textarea id="conclusion" class="input" name="conclusion" required placeholder="Tuliskan kesimpulan sesuai hasil pemeriksaan."><?= e((string)($editing['conclusion']??'')) ?></textarea></div>
      <div class="col-6"><label for="expires">Berlaku sampai (opsional)</label><input id="expires" class="input" name="expires_at" value="<?= e((string)($editing['expires_at']??'')) ?>" type="date" min="<?= e(date('Y-m-d')) ?>"></div>
      <div class="col-6"><label>Dokter pemeriksa</label><input class="input" value="<?= e($u['full_name']) ?>" readonly></div>
      <div class="col-12 doc-toolbar-actions"><a class="btn secondary" href="<?= e(url('/visit_documents.php?visit_id='.$visitId)) ?>">Kembali ke Dokumen Pemeriksaan</a><button class="btn" type="submit">Simpan &amp; Preview</button></div>
    </form>
  <?php else:?><p>Dokter / admin yang berwenang dapat membuat dan menerbitkan surat.</p><?php endif;?>
</section>
<aside class="card"><h2 class="h1">Riwayat Surat Sehat</h2><?php foreach($rows as $r):$status=$r['doc_status']?med_status(['status'=>$r['doc_status'],'expires_at'=>$r['doc_expiry']]):'draft';?>
  <a class="doc-history-item" href="<?= e(url('/document.php?type=health&id='.$r['id'])) ?>"><strong><?= e($r['certificate_no']) ?></strong><span><?= e($r['full_name']) ?></span><span class="doc-badge <?= e($status) ?>"><?= e(med_status_label($status)) ?></span></a>
<?php endforeach;if(!$rows):?><p class="muted">Belum ada surat sehat.</p><?php endif;?></aside>
</div>
<script src="<?= e(url('/public/assets/js/health_measurements.js')) ?>"></script>
<?php require __DIR__.'/app/views/partials/footer.php';?>
