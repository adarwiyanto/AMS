<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/medical_documents.php';
auth_require_role(['admin','dokter','perawat']);med_require_ready();med_no_cache();
$u=auth_user();$settings=get_settings();$id=(int)($_GET['visit_id']??0);
$visit=med_source('visit',$id);
if(!$visit){http_response_code(404);exit('Pemeriksaan tidak ditemukan. Simpan pemeriksaan terlebih dahulu.');}
$canIssue=in_array($u['role'],['admin','dokter'],true);
$workflow=med_workflow_ready();
$actions=[
 'visit'=>'/document.php?type=visit&id='.$id,
 'health'=>'/health_certificates.php?visit_id='.$id,
 'sick'=>'/sick_letters.php?visit_id='.$id,
 'rx'=>'/prescriptions.php?visit_id='.$id,
 'referral'=>'/referrals.php?visit_id='.$id,
 'consent'=>'/consents.php?visit_id='.$id,
 'lab'=>'/medical_letters.php?type=lab&visit_id='.$id,
 'radiology'=>'/medical_letters.php?type=radiology&visit_id='.$id,
 'other'=>'/medical_letters.php?type=other&visit_id='.$id,
];
if($workflow)$actions=array_slice($actions,0,2,true)+['color_vision'=>'/color_vision_certificates.php?visit_id='.$id]+array_slice($actions,2,null,true);
// List documents attached to the same visit, including saved but not issued sources.
$sources=[
 'health'=>['health_certificates','certificate_no'],
 'sick'=>['sick_letters','letter_no'],
 'rx'=>['prescriptions','rx_no'],
 'referral'=>['referrals','referral_no'],
 'consent'=>['consents','consent_no'],
];
if($workflow)$sources['color_vision']=['color_vision_certificates','certificate_no'];
$rows=[['type'=>'visit','id'=>$id,'number'=>$visit['source_number']]];
foreach($sources as $type=>[$table,$number]){
  try{
    $st=db()->prepare("SELECT id,$number AS number FROM $table WHERE visit_id=? ORDER BY id DESC");
    $st->execute([$id]);
  }catch(PDOException $e){if($e->getCode()!=='42S02')throw $e;unset($actions[$type]);continue;} // Optional legacy module not installed.
  foreach($st->fetchAll() as $r)$rows[]=['type'=>$type,'id'=>$r['id'],'number'=>$r['number']];
}
$st=db()->prepare('SELECT id,letter_type AS type,letter_no AS number FROM other_medical_letters WHERE visit_id=? ORDER BY id DESC');
$st->execute([$id]);$rows=array_merge($rows,$st->fetchAll());
$title='Dokumen Pemeriksaan';require __DIR__.'/app/views/partials/header.php';
?>
<section class="doc-page-heading"><h1>Dokumen Pemeriksaan</h1><p><?= e($visit['full_name'].' · '.$visit['mrn'].' · '.$visit['visit_no']) ?></p></section>
<section class="card">
  <div class="doc-toolbar"><h2 class="h1">Buat Dokumen</h2><a class="btn secondary" href="<?= e(url('/visit_edit.php?id='.$id)) ?>">Kembali ke Pemeriksaan</a></div>
  <p>Data pasien dan nomor pemeriksaan sudah terhubung. Pilih dokumen, lengkapi isi, lalu preview dan finalisasi.</p>
  <?php if(!$workflow):?><p class="muted">Aktifkan migrasi 007 untuk surat buta warna, kode enam angka, dan cetak.</p><?php endif;?>
  <div class="ams-quick-actions">
    <?php foreach($actions as $type=>$href):if(!$canIssue&&$type!=='visit')continue;?>
      <a class="btn secondary" href="<?= e(url($href)) ?>"><?= e(med_types()[$type]) ?></a>
    <?php endforeach;?>
  </div>
</section>
<section class="card doc-table-scroll">
  <h2 class="h1">Dokumen Kunjungan Ini</h2>
  <table class="table"><thead><tr><th>Jenis</th><th>Nomor</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
  <?php foreach($rows as $row):
    $latest=med_latest($row['type'],(int)$row['id']);$status=$latest?med_status($latest):'draft';?>
    <tr><td><?= e(med_types()[$row['type']]) ?></td><td><?= e($latest['document_number']??$row['number']) ?></td>
      <td><span class="doc-badge <?= e($status) ?>"><?= e(med_status_label($status)) ?></span></td>
      <td><a class="btn small" href="<?= e(url('/document.php?type='.$row['type'].'&id='.(int)$row['id'])) ?>">Preview / Kelola</a></td></tr>
  <?php endforeach;?>
  </tbody></table>
</section>
<?php require __DIR__.'/app/views/partials/footer.php';?>
