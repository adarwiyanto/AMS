<?php
require_once __DIR__.'/app/bootstrap.php';
require_once __DIR__.'/app/medical_documents.php';
med_no_cache();med_require_ready();med_require_workflow();
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if(!is_post()){http_response_code(405);exit('POST diperlukan.');}
$row=med_redeem_print_ticket((string)($_POST['ticket']??''));
if(!$row){http_response_code(410);exit('Tiket tidak tersedia, sudah dipakai, atau kedaluwarsa.');}
// PDF is fetched in memory by the native agent via TLS, not via the browser.
med_stream($row);
