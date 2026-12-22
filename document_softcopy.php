<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/medical_documents.php';
med_no_cache();med_require_ready();
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'; default-src 'none'");
if(!is_post()){http_response_code(405);exit('Gunakan form kode akses dari halaman verifikasi.');}
$token=(string)($_POST['token']??'');$code=strtoupper(trim((string)($_POST['code']??'')));
if(!preg_match('/^[a-f0-9]{48}$/D',$token)||!preg_match('/^[0-9A-F]{16}$/D',$code)){http_response_code(403);exit('Kode akses tidak valid.');}
$pdo=db();
$st=$pdo->prepare('SELECT id,status,expires_at,access_hash FROM medical_documents WHERE token_hash=?');
$st->execute([hash('sha256',$token)]);$row=$st->fetch();
if(!$row||med_status($row)!=='valid'){http_response_code(404);exit('Dokumen tidak tersedia.');}
// High-entropy code; per-document/client hour throttle. No raw IP stored.
$window=date('Y-m-d H:00:00');
$client=hash('sha256',hash('sha256',$token).'|'.(string)($_SERVER['REMOTE_ADDR']??''));
$pdo->beginTransaction();
try{
  $pdo->prepare('INSERT INTO medical_document_access(document_id,client_hash,window_start,attempts) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE attempts=LEAST(attempts+1,21)')->execute([$row['id'],$client,$window]);
  $st=$pdo->prepare('SELECT attempts FROM medical_document_access WHERE document_id=? AND client_hash=? AND window_start=?');$st->execute([$row['id'],$client,$window]);$attempts=(int)$st->fetchColumn();
  $pdo->commit();
}catch(Throwable $e){$pdo->rollBack();throw $e;}
if($attempts>20){http_response_code(429);exit('Terlalu banyak percobaan. Coba lagi nanti.');}
if(!hash_equals($row['access_hash'],hash('sha256',$code))){http_response_code(403);exit('Kode akses tidak sesuai.');}
$job=isset($_POST['print_job']);
$columns=$job?'COALESCE(print_pdf_sha256,pdf_sha256) AS pdf_sha256,COALESCE(print_pdf_bytes,pdf_bytes) AS pdf_bytes':'pdf_sha256,pdf_bytes';
$st=$pdo->prepare('SELECT document_number,status,expires_at,'.$columns.' FROM medical_documents WHERE id=?');$st->execute([$row['id']]);$pdf=$st->fetch();
if(!$pdf||med_status($pdf)!=='valid'){http_response_code(404);exit('Dokumen tidak tersedia.');}
med_stream($pdf,isset($_POST['download']),$job);
