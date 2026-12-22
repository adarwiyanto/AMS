<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/medical_documents.php';
auth_require_role(['admin','dokter','perawat']);med_require_ready();med_no_cache();
header('X-Frame-Options: SAMEORIGIN');
$id=(int)($_GET['id']??0);
if($id>0){
  if(isset($_GET['print_job'])){
    $st=db()->prepare('SELECT document_type,source_id FROM medical_documents WHERE id=?');$st->execute([$id]);$doc=$st->fetch();
    if(!$doc){http_response_code(404);exit('Dokumen tidak ditemukan.');}
    redirect('/document.php?type='.rawurlencode($doc['document_type']).'&id='.$doc['source_id']);
  }
  $print=($_GET['format']??'')==='print';
  $columns=$print?'COALESCE(print_pdf_sha256,pdf_sha256) AS pdf_sha256,COALESCE(print_pdf_bytes,pdf_bytes) AS pdf_bytes':'pdf_sha256,pdf_bytes';
  $st=db()->prepare('SELECT document_number,status,expires_at,'.$columns.' FROM medical_documents WHERE id=?');$st->execute([$id]);$row=$st->fetch();
  if(!$row){http_response_code(404);exit('Dokumen tidak ditemukan.');}
  // Prevent ordinary printing of withdrawn documents. Audit metadata survives.
  if(med_status($row)!=='valid'){http_response_code(410);exit('Dokumen tidak berlaku untuk dicetak ulang.');}
  med_stream($row,isset($_GET['download']));
}
$type=(string)($_GET['type']??'');$src=(int)($_GET['source']??0);
$source=med_source($type,$src);
if(!$source){http_response_code(404);exit('Sumber dokumen tidak ditemukan.');}
$u=auth_user();
$st=db()->prepare('SELECT full_name,sip FROM users WHERE id=?');$st->execute([$u['id']]);
$doctor=$st->fetch()?:['full_name'=>$u['full_name'],'sip'=>''];
try{
  $bytes=med_pdf($type,$source,$doctor,get_settings(),(string)$source['source_number'],now_dt(),null,null,($_GET['format']??'')==='print');
  med_stream(['pdf_bytes'=>$bytes,'pdf_sha256'=>hash('sha256',$bytes),'document_number'=>'DRAF_'.$source['source_number']]);
}catch(Throwable $e){http_response_code(422);exit('Preview tidak dapat dibuat. Periksa panjang isi surat, lampiran dan pengaturan PDF.');}
