<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/medical_documents.php';
med_no_cache();med_require_ready();med_require_workflow();
header("Content-Security-Policy: default-src 'none'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
if(!is_post()){http_response_code(405);exit('Buka tombol Cetak dari dokumen atau QR.');}
if(isset($_POST['token'])){
  [$status,$doc,$message]=med_access_document((string)$_POST['token'],(string)($_POST['code']??''));
  if($status!==200){http_response_code($status);exit($message);}
  $id=(int)$doc['id'];$back=url('/verify.php?t='.(string)$_POST['token']);
}else{
  require_once __DIR__.'/app/auth.php';auth_require_role(['admin','dokter','perawat']);csrf_validate();
  $id=(int)($_POST['id']??0);
  $st=db()->prepare('SELECT document_type,source_id,status,expires_at FROM medical_documents WHERE id=?');
  $st->execute([$id]);$doc=$st->fetch();
  if(!$doc||med_status($doc)!=='valid'){http_response_code(404);exit('Dokumen tidak tersedia untuk dicetak.');}
  $back=url('/document.php?type='.rawurlencode($doc['document_type']).'&id='.$doc['source_id']);
}
try{
  $base=med_public_origin().rtrim(base_path(),'/');
  $endpoint=$base.'/document_print_job.php';
  $ticket=med_create_print_ticket($id);
  $uri='amsprint://job?'.http_build_query(['endpoint'=>$endpoint,'ticket'=>$ticket],'','&',PHP_QUERY_RFC3986);
}catch(Throwable $e){
  http_response_code(503);exit('Tiket cetak belum dapat dibuat. Periksa konfigurasi AMS dan coba lagi.');
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Cetak Dokumen AMS</title><link rel="stylesheet" href="<?= e(url('/public/assets/css/medical_documents.css')) ?>"></head>
<body class="verification-body"><main class="verify-main"><section class="verify-card">
  <h1>Cetak Dokumen AMS</h1>
  <p>Dokumen siap dikirim ke aplikasi cetak Windows. Tiket berlaku selama 3 menit dan hanya dapat digunakan sekali.</p>
  <a class="verify-primary" href="<?= e($uri) ?>">Buka AMS Print Agent</a>
  <p>Pilih “Open AMS Print Agent” jika Chrome meminta izin membuka aplikasi, lalu pilih printer di AMS Print Agent. Dokumen tidak disimpan sebagai file unduhan.</p>
  <h2>Pengaturan pertama kali</h2>
  <p>Install AMS Print Agent terbaru, buka aplikasinya, pilih <strong>Daftarkan AMS Print Agent</strong> dan masukkan alamat website AMS berikut:</p>
  <p><strong><?= e($base) ?></strong></p>
  <p>Jika aplikasi tidak terbuka atau tiket kedaluwarsa, kembali ke dokumen, lalu tekan Cetak lagi. Untuk perangkat selain Windows, gunakan Unduh PDF dari dokumen.</p>
  <a class="verify-secondary" href="<?= e($back) ?>">Kembali ke dokumen</a>
</section></main></body></html>
