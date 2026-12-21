<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/medical_documents.php';
auth_require_role(['admin','dokter','perawat']);med_require_ready();med_no_cache();
$u=auth_user();$settings=get_settings();
$type=(string)($_GET['type']??'');$q=trim((string)($_GET['q']??''));$month=(string)($_GET['month']??date('Y-m'));
if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$month))$month=date('Y-m');
$start=$month.'-01';$end=date('Y-m-d',strtotime($start.' +1 month'));
$where=['d.issued_at>=?','d.issued_at<?'];$params=[$start,$end];
if(isset(med_types()[$type])){$where[]='d.document_type=?';$params[]=$type;}
if($q!==''){$where[]='(d.document_number LIKE ? OR p.full_name LIKE ?)';$params[]='%'.$q.'%';$params[]='%'.$q.'%';}
$st=db()->prepare('SELECT d.id,d.document_type,d.source_id,d.document_number,d.patient_label,d.doctor_name,d.issued_at,d.expires_at,d.status,d.verification_url,p.full_name FROM medical_documents d LEFT JOIN patients p ON p.id=d.patient_id WHERE '.implode(' AND ',$where).' ORDER BY d.issued_at DESC,d.id DESC LIMIT 300');
$st->execute($params);$rows=$st->fetchAll();
$title='Riwayat Dokumen';require __DIR__.'/app/views/partials/header.php';
?>
<section class="doc-page-heading"><h1>Riwayat Dokumen Medis</h1><p>Dokumen terbit dengan QR Code dan status verifikasi.</p></section>
<section class="card"><form class="doc-filter" method="get">
  <label>Jenis dokumen<select class="input" name="type"><option value="">Semua dokumen</option><?php foreach(med_types() as $k=>$v):?><option value="<?= e($k) ?>" <?= $k===$type?'selected':'' ?>><?= e($v) ?></option><?php endforeach;?></select></label>
  <label>Periode<input class="input" type="month" name="month" value="<?= e($month) ?>"></label>
  <label>Cari<input class="input" name="q" value="<?= e($q) ?>" placeholder="Nomor atau nama pasien"></label><button class="btn" type="submit">Terapkan</button>
</form></section>
<section class="card doc-table-scroll"><table class="table"><thead><tr><th>Dokumen</th><th>Nomor</th><th>Pasien</th><th>Terbit</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($rows as $row):$status=med_status($row);?>
<tr><td><?= e(med_types()[$row['document_type']]??'-') ?></td><td><?= e($row['document_number']) ?></td><td><?= e($row['full_name']??$row['patient_label']) ?></td><td><?= e($row['issued_at']) ?></td><td><span class="doc-badge <?= e($status) ?>"><?= e(med_status_label($status)) ?></span></td><td>
  <?php if($status==='valid'):?><a class="btn small" target="_blank" rel="noopener" href="<?= e(url('/document_pdf.php?id='.$row['id'])) ?>">PDF</a><?php endif;?>
  <a class="btn small secondary" target="_blank" rel="noopener" href="<?= e($row['verification_url']) ?>">Verifikasi</a>
  <a class="btn small secondary" href="<?= e(url('/document.php?type='.$row['document_type'].'&id='.$row['source_id'])) ?>">Kelola</a>
</td></tr>
<?php endforeach;if(!$rows):?><tr><td class="doc-empty" colspan="6">Belum ada dokumen yang diterbitkan pada periode ini.</td></tr><?php endif;?>
</tbody></table><?php if(count($rows)===300):?><p class="muted">Menampilkan 300 dokumen terbaru. Gunakan filter untuk data lainnya.</p><?php endif;?></section>
<?php require __DIR__.'/app/views/partials/footer.php';?>
