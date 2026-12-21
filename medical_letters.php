<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/medical_documents.php';
auth_require_role(['admin','dokter','perawat']);med_require_ready();med_no_cache();csrf_validate();
$u=auth_user();$settings=get_settings();$type=(string)($_GET['type']??'other');
if(!in_array($type,['lab','radiology','other'],true)){http_response_code(400);exit('Jenis surat tidak dikenal.');}
$visitId=(int)($_GET['visit_id']??$_POST['visit_id']??0);$visit=$visitId?med_source('visit',$visitId):null;
$back='/medical_letters.php?type='.$type;$canIssue=in_array($u['role'],['admin','dokter'],true);
if(is_post()){
 if(!$canIssue){http_response_code(403);exit('Forbidden');}
 $dest=trim((string)($_POST['destination']??''));$content=trim((string)($_POST['content']??''));$notes=trim((string)($_POST['notes']??''));
 if(!$visit||$dest===''||strlen($dest)>255||$content===''){flash_set('err','Pilih kunjungan dan lengkapi surat.');redirect($back.'&visit_id='.$visitId);}
 $pdo=db();$pdo->beginTransaction();
 try{
   $doctor=med_issuer($u);$prefix=['lab'=>'LAB','radiology'=>'RAD','other'=>'SKL'][$type];$key=$prefix.'-'.date('Ym');
   $pdo->prepare('INSERT INTO medical_document_sequences(sequence_key,last_number) VALUES(?,1) ON DUPLICATE KEY UPDATE last_number=last_number+1')->execute([$key]);
   $st=$pdo->prepare('SELECT last_number FROM medical_document_sequences WHERE sequence_key=? FOR UPDATE');$st->execute([$key]);$number=$prefix.'/'.date('Y/m').'/'.str_pad((string)$st->fetchColumn(),4,'0',STR_PAD_LEFT);
   $pdo->prepare('INSERT INTO other_medical_letters(letter_type,visit_id,patient_id,doctor_id,letter_no,destination,content,notes,created_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$type,$visitId,$visit['source_patient'],$doctor['id'],$number,$dest,$content,$notes,now_dt()]);
   $id=(int)$pdo->lastInsertId();$pdo->commit();redirect('/document.php?type='.$type.'&id='.$id);
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash_set('err','Gagal menyimpan surat.');redirect($back.'&visit_id='.$visitId);}
}
$q=trim((string)($_GET['q']??''));
$st=db()->prepare('SELECT v.id,v.visit_no,v.visit_date,p.full_name,p.mrn FROM visits v JOIN patients p ON p.id=v.patient_id WHERE p.full_name LIKE ? OR p.mrn LIKE ? OR v.visit_no LIKE ? ORDER BY v.visit_date DESC LIMIT 100');$st->execute(['%'.$q.'%','%'.$q.'%','%'.$q.'%']);$visits=$st->fetchAll();
$st=db()->prepare('SELECT l.id,l.letter_no,l.created_at,p.full_name FROM other_medical_letters l JOIN patients p ON p.id=l.patient_id WHERE l.letter_type=? AND (?=0 OR l.visit_id=?) ORDER BY l.created_at DESC LIMIT 100');$st->execute([$type,$visitId,$visitId]);$rows=$st->fetchAll();
$title=med_types()[$type];require __DIR__.'/app/views/partials/header.php';
?>
<section class="doc-page-heading"><h1><?= e($title) ?></h1><p>Buat dokumen berdasarkan pemeriksaan pasien.</p></section>
<div class="doc-workspace"><section class="card"><h2 class="h1">Buat Surat</h2>
<?php if(!$visit):?>
<form method="get" class="doc-filter"><input type="hidden" name="type" value="<?= e($type) ?>"><label>Cari kunjungan<input class="input" name="q" value="<?= e($q) ?>" placeholder="Nama pasien / No. RM"></label><button class="btn secondary">Cari</button></form>
<div class="doc-table-scroll"><table class="table"><thead><tr><th>Pasien</th><th>Tanggal</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($visits as $v):?><tr><td><?= e($v['full_name'].' · '.$v['mrn']) ?></td><td><?= e($v['visit_date']) ?></td><td><a class="btn small" href="<?= e(url($back.'&visit_id='.$v['id'])) ?>">Pilih</a></td></tr><?php endforeach;?>
</tbody></table></div>
<?php elseif($canIssue):?>
<form method="post" class="grid doc-form"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="visit_id" value="<?= $visitId ?>">
<div class="col-12"><label>Pasien</label><input class="input" readonly value="<?= e($visit['full_name'].' · '.$visit['mrn']) ?>"></div>
<div class="col-12"><label for="destination">Tujuan / keperluan</label><input id="destination" class="input" required maxlength="255" name="destination"></div>
<div class="col-12"><label for="letterContent">Isi surat / pemeriksaan yang diminta</label><textarea id="letterContent" class="input" name="content" required></textarea></div>
<div class="col-12"><label for="notes">Catatan klinis</label><textarea id="notes" class="input" name="notes"></textarea></div>
<div class="col-12 doc-toolbar-actions"><a class="btn secondary" href="<?= e(url($back)) ?>">Ganti kunjungan</a><button class="btn" type="submit">Simpan &amp; Preview</button></div></form>
<?php else:?><p>Dokter yang berwenang dapat membuat surat.</p><?php endif;?>
</section><aside class="card"><h2 class="h1">Riwayat Surat</h2><?php foreach($rows as $r):?><a class="doc-history-item" href="<?= e(url('/document.php?type='.$type.'&id='.$r['id'])) ?>"><strong><?= e($r['letter_no']) ?></strong><span><?= e($r['full_name']) ?></span><span class="muted"><?= e($r['created_at']) ?></span></a><?php endforeach;if(!$rows):?><p class="muted">Belum ada surat.</p><?php endif;?></aside></div>
<?php require __DIR__.'/app/views/partials/footer.php';?>
