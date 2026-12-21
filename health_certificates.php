<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/medical_documents.php';
auth_require_role(['admin','dokter','perawat']);med_require_ready();med_no_cache();csrf_validate();
$u=auth_user();$settings=get_settings();$visitId=(int)($_GET['visit_id']??$_POST['visit_id']??0);
$visit=$visitId?med_source('visit',$visitId):null;
$canIssue=in_array($u['role'],['admin','dokter'],true);
if(is_post()){
  if(!$canIssue){http_response_code(403);exit('Forbidden');}
  if(!$visit){flash_set('err','Pilih kunjungan yang sudah diperiksa.');redirect('/health_certificates.php');}
  $purpose=trim((string)($_POST['purpose']??''));$occupation=trim((string)($_POST['occupation']??''));
  $conclusion=trim((string)($_POST['conclusion']??''));$findings=trim((string)($_POST['findings']??''));
  $expires=trim((string)($_POST['expires_at']??''));$examDate=substr((string)$visit['visit_date'],0,10);
  $validDate=static function(string $s):bool{
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d&&$d->format('Y-m-d')===$s;
  };
  if($purpose===''||strlen($purpose)>255||strlen($occupation)>150||$findings===''||$conclusion===''||($expires!==''&&(!$validDate($expires)||$expires<date('Y-m-d')))){
    flash_set('err','Keperluan, hasil pemeriksaan, kesimpulan, dan tanggal berlaku yang valid diperlukan.');redirect('/health_certificates.php?visit_id='.$visitId);
  }
  $pdo=db();$pdo->beginTransaction();
  try{
    $doctor=med_issuer($u);$key='SKS-'.date('Ym');
    $pdo->prepare('INSERT INTO medical_document_sequences(sequence_key,last_number) VALUES(?,1) ON DUPLICATE KEY UPDATE last_number=last_number+1')->execute([$key]);
    $st=$pdo->prepare('SELECT last_number FROM medical_document_sequences WHERE sequence_key=? FOR UPDATE');$st->execute([$key]);$num=(int)$st->fetchColumn();
    $number='SKS/'.date('Y/m').'/'.str_pad((string)$num,4,'0',STR_PAD_LEFT);
    $pdo->prepare('INSERT INTO health_certificates(visit_id,patient_id,doctor_id,certificate_no,exam_date,purpose,occupation,findings,conclusion,expires_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$visitId,$visit['source_patient'],$doctor['id'],$number,$examDate,$purpose,$occupation,$findings,$conclusion,$expires?:null,now_dt()]);
    $id=(int)$pdo->lastInsertId();$pdo->commit();redirect('/document.php?type=health&id='.$id);
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash_set('err','Surat sehat belum dapat disimpan.');redirect('/health_certificates.php?visit_id='.$visitId);}
}
$q=trim((string)($_GET['q']??''));
$st=db()->prepare('SELECT v.id,v.visit_no,v.visit_date,p.full_name,p.mrn FROM visits v JOIN patients p ON p.id=v.patient_id WHERE p.full_name LIKE ? OR p.mrn LIKE ? OR v.visit_no LIKE ? ORDER BY v.visit_date DESC LIMIT 100');$st->execute(['%'.$q.'%','%'.$q.'%','%'.$q.'%']);$visits=$st->fetchAll();
$st=db()->prepare('SELECT h.*,p.full_name,d.status AS doc_status,d.expires_at AS doc_expiry FROM health_certificates h JOIN patients p ON p.id=h.patient_id LEFT JOIN medical_documents d ON d.id=(SELECT MAX(md.id) FROM medical_documents md WHERE md.document_type=\'health\' AND md.source_id=h.id) WHERE (?=0 OR h.visit_id=?) ORDER BY h.created_at DESC LIMIT 100');$st->execute([$visitId,$visitId]);$rows=$st->fetchAll();
$title='Surat Keterangan Sehat';require __DIR__.'/app/views/partials/header.php';
?>
<section class="doc-page-heading"><h1>Surat Keterangan Sehat</h1><p>Pemeriksaan kesehatan dan penerbitan surat dengan QR Code.</p></section>
<div class="doc-workspace">
<section class="card"><h2 class="h1">Buat Surat Keterangan Sehat</h2>
  <?php if(!$visit):?>
    <form method="get" class="doc-filter"><label>Cari pasien / kunjungan<input class="input" name="q" value="<?= e($q) ?>" placeholder="Nama, MRN, atau nomor kunjungan"></label><button class="btn secondary" type="submit">Cari</button></form>
    <div class="doc-table-scroll"><table class="table"><thead><tr><th>Pasien</th><th>Tanggal Kunjungan</th><th></th></tr></thead><tbody><?php foreach($visits as $v):?><tr><td><strong><?= e($v['full_name']) ?></strong><br><span class="muted"><?= e($v['mrn']) ?></span></td><td><?= e($v['visit_date']) ?></td><td><a class="btn small" href="<?= e(url('/health_certificates.php?visit_id='.$v['id'])) ?>">Pilih</a></td></tr><?php endforeach;?></tbody></table></div>
  <?php elseif($canIssue):?>
    <form method="post" class="grid doc-form">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="visit_id" value="<?= $visitId ?>">
      <div class="col-6"><label for="patientName">Nama pasien</label><input id="patientName" class="input" value="<?= e($visit['full_name']) ?>" readonly></div>
      <div class="col-6"><label for="examDate">Tanggal pemeriksaan</label><input id="examDate" class="input" value="<?= e(substr($visit['visit_date'],0,10)) ?>" readonly></div>
      <div class="col-6"><label for="occasion">Keperluan surat *</label><input id="occasion" class="input" name="purpose" list="purposes" maxlength="255" required placeholder="Pekerjaan, pendidikan, dll."><datalist id="purposes"><option value="Melamar pekerjaan"><option value="Pendidikan"><option value="Administrasi"><option value="Perjalanan"><option value="Kegiatan olahraga"></datalist></div>
      <div class="col-6"><label for="occupation">Pekerjaan</label><input id="occupation" class="input" name="occupation" maxlength="150"></div>
      <div class="col-12"><label for="findings">Hasil pemeriksaan *</label><textarea id="findings" class="input" name="findings" required><?= e((string)($visit['physical_exam']??'')) ?></textarea><p class="muted">Data awal diambil dari pemeriksaan fisik. Periksa dan lengkapi tekanan darah, nadi, suhu, respirasi, dan pemeriksaan yang relevan.</p></div>
      <div class="col-12"><label for="conclusion">Kesimpulan dokter *</label><textarea id="conclusion" class="input" name="conclusion" required placeholder="Tuliskan kesimpulan sesuai hasil pemeriksaan."></textarea></div>
      <div class="col-6"><label for="expires">Berlaku sampai (opsional)</label><input id="expires" class="input" name="expires_at" type="date" min="<?= e(date('Y-m-d')) ?>"></div>
      <div class="col-6"><label>Dokter pemeriksa</label><input class="input" value="<?= e($u['full_name']) ?>" readonly></div>
      <div class="col-12 doc-toolbar-actions"><a class="btn secondary" href="<?= e(url('/health_certificates.php')) ?>">Ganti Kunjungan</a><button class="btn" type="submit">Simpan &amp; Preview</button></div>
    </form>
  <?php else:?><p>Dokter / admin yang berwenang dapat membuat dan menerbitkan surat.</p><?php endif;?>
</section>
<aside class="card"><h2 class="h1">Riwayat Surat Sehat</h2><?php foreach($rows as $r):$status=$r['doc_status']?med_status(['status'=>$r['doc_status'],'expires_at'=>$r['doc_expiry']]):'draft';?>
  <a class="doc-history-item" href="<?= e(url('/document.php?type=health&id='.$r['id'])) ?>"><strong><?= e($r['certificate_no']) ?></strong><span><?= e($r['full_name']) ?></span><span class="doc-badge <?= e($status) ?>"><?= e(med_status_label($status)) ?></span></a>
<?php endforeach;if(!$rows):?><p class="muted">Belum ada surat sehat.</p><?php endif;?></aside>
</div>
<?php require __DIR__.'/app/views/partials/footer.php';?>
