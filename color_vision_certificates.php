<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/medical_documents.php';
auth_require_role(['admin','dokter','perawat']);med_require_ready();med_require_workflow();med_no_cache();csrf_validate();
$u=auth_user();$settings=get_settings();$visitId=(int)($_GET['visit_id']??$_POST['visit_id']??0);
$visit=$visitId?med_source('visit',$visitId):null;
if(!$visit){redirect('/visits.php');}
$back='/color_vision_certificates.php?visit_id='.$visitId;
$canIssue=in_array($u['role'],['admin','dokter'],true);
$results=['Normal','Parsial','Total','Tidak dapat dinilai'];
if(is_post()){
  if(!$canIssue){http_response_code(403);exit('Forbidden');}
  $purpose=trim((string)($_POST['purpose']??''));$result=(string)($_POST['color_vision']??'');$conclusion=trim((string)($_POST['conclusion']??''));
  if($purpose===''||strlen($purpose)>255||!in_array($result,$results,true)||$conclusion===''){
    flash_set('err','Lengkapi keperluan, hasil pemeriksaan, dan kesimpulan dokter.');redirect($back);
  }
  $pdo=db();$pdo->beginTransaction();
  try{
    $doctor=med_issuer($u);$key='SKBW-'.date('Ym');
    $pdo->prepare('INSERT INTO medical_document_sequences(sequence_key,last_number) VALUES(?,1) ON DUPLICATE KEY UPDATE last_number=last_number+1')->execute([$key]);
    $st=$pdo->prepare('SELECT last_number FROM medical_document_sequences WHERE sequence_key=? FOR UPDATE');$st->execute([$key]);
    $number='SKBW/'.date('Y/m').'/'.str_pad((string)$st->fetchColumn(),4,'0',STR_PAD_LEFT);
    $pdo->prepare('INSERT INTO color_vision_certificates(visit_id,patient_id,doctor_id,certificate_no,exam_date,purpose,color_vision,conclusion,created_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$visitId,$visit['source_patient'],$doctor['id'],$number,substr($visit['visit_date'],0,10),$purpose,$result,$conclusion,now_dt()]);
    $id=(int)$pdo->lastInsertId();$pdo->commit();redirect('/document.php?type=color_vision&id='.$id);
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash_set('err','Surat belum dapat disimpan.');redirect($back);}
}
$title=med_types()['color_vision'];require __DIR__.'/app/views/partials/header.php';
?>
<section class="doc-page-heading"><h1><?= e($title) ?></h1><p><?= e($visit['full_name'].' · '.$visit['mrn'].' · '.$visit['visit_no']) ?></p></section>
<section class="card">
<?php if($canIssue):?>
<form method="post" class="grid doc-form">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="visit_id" value="<?= $visitId ?>">
  <div class="col-6"><label>Tanggal Pemeriksaan</label><input class="input" readonly value="<?= e(substr($visit['visit_date'],0,10)) ?>"></div>
  <div class="col-6"><label for="purpose">Keperluan *</label><input class="input" id="purpose" name="purpose" maxlength="255" required></div>
  <div class="col-12"><label for="color_vision">Hasil Pemeriksaan Buta Warna *</label><select class="input" id="color_vision" name="color_vision" required><option value="">Pilih hasil pemeriksaan</option><?php foreach($results as $result):?><option value="<?= e($result) ?>"><?= e($result) ?></option><?php endforeach;?></select></div>
  <div class="col-12"><label for="conclusion">Kesimpulan Dokter *</label><textarea class="input" id="conclusion" name="conclusion" required></textarea></div>
  <div class="col-12 doc-toolbar-actions"><a class="btn secondary" href="<?= e(url('/visit_documents.php?visit_id='.$visitId)) ?>">Kembali</a><button class="btn" type="submit">Simpan &amp; Preview</button></div>
</form>
<?php else:?><p>Hanya dokter / admin dokter yang berwenang membuat surat.</p><?php endif;?>
</section>
<?php require __DIR__.'/app/views/partials/footer.php';?>
