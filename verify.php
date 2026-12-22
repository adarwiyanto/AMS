<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/medical_documents.php';
med_no_cache();
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; connect-src 'self'; worker-src 'self'; font-src 'self'; frame-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
med_require_ready();
$t=(string)($_GET['t']??'');
$row=null;
if(preg_match('/^[a-f0-9]{48}$/D',$t)){
  $st=db()->prepare('SELECT id,document_type,document_number,patient_label,doctor_name,issued_at,expires_at,status FROM medical_documents WHERE token_hash=?');
  $st->execute([hash('sha256',$t)]);$row=$st->fetch()?:null;
}
if(!$row)http_response_code(404);
$status=$row?med_status($row):'missing';
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verifikasi Dokumen Medis</title><link rel="stylesheet" href="<?= e(url('/public/assets/css/medical_documents.css')) ?>"></head>
<body class="verification-body">
<header class="verify-header"><div class="verify-brand"><span class="verify-cross" aria-hidden="true">+</span><div><strong>Praktik Dokter</strong><small>Verifikasi dokumen medis</small></div></div></header>
<main class="verify-main">
  <section class="verify-card">
    <div class="verify-state <?= e($status) ?>"><span aria-hidden="true"><?= $status==='valid'?'✓':'!' ?></span><div><h1><?= $status==='valid'?'Dokumen Terverifikasi':($row?med_status_label($status):'Dokumen Tidak Ditemukan') ?></h1><p><?= $status==='valid'?'Nomor dokumen tercatat dalam sistem penerbit.':'Dokumen ini tidak berstatus aktif.' ?></p></div></div>
    <?php if($row):?>
    <dl class="verify-details">
      <div><dt>Jenis dokumen</dt><dd><?= e(med_types()[$row['document_type']]??'-') ?></dd></div>
      <div><dt>Nomor dokumen</dt><dd><?= e($row['document_number']) ?></dd></div>
      <div><dt>Nama pasien</dt><dd><?= e($row['patient_label']) ?></dd></div>
      <div><dt>Dokter penerbit</dt><dd><?= e($row['doctor_name']) ?></dd></div>
      <div><dt>Tanggal terbit</dt><dd><?= e($row['issued_at']) ?></dd></div>
      <div><dt>Status</dt><dd><span class="doc-badge <?= e($status) ?>"><?= e(med_status_label($status)) ?></span></dd></div>
      <?php if($row['expires_at']):?><div><dt>Masa berlaku</dt><dd><?= e($row['expires_at']) ?></dd></div><?php endif;?>
    </dl>
    <?php if($status==='valid'):?>
    <button class="verify-primary" id="showSoftcopy" type="button">Lihat Soft Copy</button>
    <p class="verify-note">Siapkan kode akses yang tercantum pada dokumen asli. Halaman ini tidak otomatis membuktikan kecocokan setiap isi salinan cetak.</p>
    <?php endif;endif;?>
  </section>
  <p class="verify-footer">Adena Medical System · Verifikasi penerbitan elektronik</p>
</main>
<?php if($status==='valid'):?>
<dialog id="softcopyDialog" class="verify-dialog">
  <div class="verify-dialog-header"><h2>Soft Copy Dokumen</h2><button id="closeSoftcopy" aria-label="Tutup" type="button">×</button></div>
  <form method="post" action="<?= e(url('/document_softcopy.php')) ?>" id="softcopyForm">
    <input type="hidden" name="token" value="<?= e($t) ?>">
    <label for="accessCode">Kode akses pada dokumen</label>
    <div class="verify-access-row"><input id="accessCode" name="code" placeholder="6 angka" required maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="off"><button class="verify-primary" type="submit">Buka PDF</button></div>
    <label class="verify-print-note"><input type="checkbox" id="legacyCode"> Gunakan kode lama (16 karakter)</label><br>
    <button class="verify-secondary" type="submit" name="download" value="1" formtarget="_blank">Unduh PDF</button>
    <?php if(med_workflow_ready()):?><button class="verify-secondary" type="submit" name="print_job" value="1" formaction="<?= e(url('/document_print.php')) ?>" formtarget="_blank">Cetak</button><?php endif;?>
    <p class="verify-print-note">Di Windows, buka AMS Print Agent yang telah didaftarkan, pilih printer dan konfirmasi. Di perangkat lain, gunakan Unduh PDF.</p>
  </form>
  <div class="ams-pdf-viewer" id="softcopyViewer"></div>
</dialog>
<script type="module" src="<?= e(url('/public/assets/js/medical_verify.js?v=3')) ?>"></script>
<?php endif;?>
</body></html>
