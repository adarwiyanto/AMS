<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/medical_documents.php';
// Accept old cached verification forms, but never return a .amsprint attachment.
if(is_post()&&isset($_POST['print_job'])){require __DIR__.'/document_print.php';exit;}
med_no_cache();med_require_ready();
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'; default-src 'none'");
if(!is_post()){http_response_code(405);exit('Gunakan form kode akses dari halaman verifikasi.');}
[$status,$row,$message]=med_access_document((string)($_POST['token']??''),(string)($_POST['code']??''));
if($status!==200){http_response_code($status);exit($message);}
$st=db()->prepare('SELECT document_number,status,expires_at,pdf_sha256,pdf_bytes FROM medical_documents WHERE id=?');
$st->execute([$row['id']]);$pdf=$st->fetch();
if(!$pdf||med_status($pdf)!=='valid'){http_response_code(404);exit('Dokumen tidak tersedia.');}
med_stream($pdf,isset($_POST['download']));
