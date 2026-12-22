<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/medical_documents.php';
auth_require_role(['admin','dokter','perawat']);med_require_ready();med_no_cache();csrf_validate();
$u=auth_user();$settings=get_settings();$type=(string)($_GET['type']??'');$src=(int)($_GET['id']??0);
$source=med_source($type,$src);if(!$source){http_response_code(404);exit('Sumber dokumen tidak ditemukan.');}
$back='/document.php?type='.rawurlencode($type).'&id='.$src;
$canIssue=in_array($u['role'],['admin','dokter'],true);
if(is_post()){
  if(!$canIssue){http_response_code(403);exit('Forbidden');}
  try{
    if(($_POST['action']??'')==='issue'){
      med_issue($type,$src,$u,(int)($_POST['replace_id']??0));flash_set('ok','Dokumen telah diterbitkan.');
    }elseif(($_POST['action']??'')==='revoke'){
      $reason=trim((string)($_POST['reason']??''));$latest=med_latest($type,$src);
      if(!$latest||$reason===''||strlen($reason)>255)throw new RuntimeException('Alasan pencabutan wajib diisi (maksimal 255 karakter).');
      med_revoke((int)$latest['id'],$reason,$u);flash_set('ok','Dokumen dicabut.');
    }
  }catch(Throwable $err){
    log_app('error','Medical document action failed',['type'=>$type,'source_id'=>$src,'error_class'=>get_class($err)]);
    flash_set('err',$err instanceof PDOException?'Gagal menyimpan dokumen. Periksa konfigurasi database.':$err->getMessage());
  }
  redirect($back);
}
$doc=med_latest($type,$src);$status=$doc?med_status($doc):'draft';
$isActive=$status==='valid';
$revisionMode=$isActive&&isset($_GET['revision'])&&$canIssue;
$preview=$isActive&&!$revisionMode?'/document_pdf.php?id='.$doc['id']:'/document_pdf.php?type='.rawurlencode($type).'&source='.$src;
$title=med_types()[$type];require __DIR__.'/app/views/partials/header.php';
?>
<section class="doc-page-heading"><h1><?= e($title) ?></h1><p><?= e($source['mrn'].' · '.$source['full_name']) ?></p></section>
<div class="doc-workspace">
  <section class="card doc-preview-card">
    <div class="doc-toolbar"><strong>Preview <?= e($title) ?></strong><div class="doc-toolbar-actions">
      <?php if($isActive&&!$revisionMode):?>
      <a class="btn secondary" target="_blank" rel="noopener" href="<?= e(url($preview.'&download=1')) ?>">Unduh PDF</a>
      <?php if(med_workflow_ready()):?><form method="post" action="<?= e(url('/document_print.php')) ?>">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$doc['id'] ?>">
        <button class="btn" type="submit">Cetak <?= $type==='rx'?'A5':'A4' ?></button>
      </form><?php else:?><span class="muted">Aktifkan migrasi 007 untuk cetak.</span><?php endif;?>
      <?php else:?><span class="doc-badge">Draf · tidak valid</span><?php endif;?>
    </div></div>
    <div class="ams-pdf-viewer" data-pdf-url="<?= e(url($preview)) ?>"><p>Memuat preview PDF…</p></div><script type="module" src="<?= e(url('/public/assets/js/medical_pdf_viewer.js')) ?>"></script>
    <?php if($isActive&&!$revisionMode):?><p class="muted">Cetak melalui AMS Print Agent Windows versi terbaru, tanpa mengunduh file cetak. PDF tetap dapat diunduh.</p><?php endif;?>
  </section>
  <aside class="doc-preview-rail">
    <section class="card"><h2 class="h1">Informasi Dokumen</h2>
      <p><span class="doc-badge <?= e($status) ?>"><?= e(med_status_label($status)) ?></span></p>
      <p>Nomor: <strong><?= e((string)($doc['document_number']??$source['source_number'])) ?></strong></p>
      <p class="muted"><?= $isActive?'PDF dan QR tersimpan permanen. Perubahan data pasien tidak mengubah dokumen ini.':'Dokumen belum memiliki penerbitan aktif. Periksa seluruh isi sebelum menerbitkan.' ?></p>
      <?php if($type==='health'&&$canIssue&&med_v2_ready()):?><p><a class="btn secondary" href="<?= e(url('/health_certificates.php?edit_id='.$src)) ?>">Ubah data pemeriksaan</a></p><?php endif;?>
      <?php if($type==='rx'):?><p>Ukuran cetak: A5 (148 × 210 mm)</p><?php endif;?>
      <?php if($isActive):?><a class="btn secondary" target="_blank" rel="noopener" href="<?= e($doc['verification_url']) ?>">Lihat Halaman Verifikasi</a><?php endif;?>
    </section>
    <?php if($canIssue):?>
      <section class="card"><h2 class="h1"><?= $isActive&&!$revisionMode?'Pencabutan':'Finalisasi' ?></h2>
        <form method="post">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <?php if($isActive&&!$revisionMode):?>
            <input type="hidden" name="action" value="revoke"><label class="label" for="reason">Alasan pencabutan</label><textarea id="reason" class="input" name="reason" required maxlength="255"></textarea>
            <button class="btn danger" type="submit">Cabut Dokumen</button>
            <p><a class="btn secondary" href="<?= e(url($back.'&revision=1')) ?>">Siapkan Revisi Baru</a></p>
          <?php else:?>
            <input type="hidden" name="action" value="issue"><?php if($revisionMode):?><input type="hidden" name="replace_id" value="<?= (int)$doc['id'] ?>"><p>Revisi baru akan menggantikan dokumen lama setelah diterbitkan.</p><?php endif;?><p>Dokter penerbit: <?= e($u['full_name']) ?></p><label><input type="checkbox" required> Saya telah memeriksa dan menyetujui isi dokumen.</label><p><button class="btn" type="submit">Terbitkan &amp; Buat QR</button></p>
          <?php endif;?>
        </form>
      </section>
    <?php endif;?>
    <?php $linkedVisit=(int)($type==='visit'?$src:($source['visit_id']??0));if($linkedVisit>0):?><a class="btn secondary" href="<?= e(url('/visit_documents.php?visit_id='.$linkedVisit)) ?>">Dokumen Pemeriksaan</a><?php endif;?>
    <a class="btn secondary" href="<?= e(url('/medical_documents.php')) ?>">Riwayat Dokumen</a>
  </aside>
</div>
<?php require __DIR__.'/app/views/partials/footer.php';?>
