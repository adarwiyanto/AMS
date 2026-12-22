<?php
// ONLY isolated test database. Never run with production credentials.
if(getenv('AMS_TEST_DB')!=='1'){fwrite(STDERR,"Require isolated AMS_TEST_DB=1.\n");exit(1);}
require_once __DIR__.'/../app/medical_documents.php';
function check($c,$label){if(!$c)throw new RuntimeException('FAIL '.$label);echo "OK $label\n";}
$pdo=db();$pdo->exec("INSERT INTO users(username,password_hash,role,full_name,sip,is_active,created_at) VALUES('doctor-fixture','unused','dokter','Dokter Uji','SIP-TEST',1,NOW())");$uid=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO patients(mrn,full_name,dob,gender,created_at) VALUES('RM-TEST','Pasien Uji','1990-01-01','L',NOW())");$pid=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO visits(patient_id,visit_no,visit_date,doctor_id,created_at) VALUES(?, 'VIS-TEST',NOW(),?,NOW())")->execute([$pid,$uid]);$vid=(int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO prescriptions(visit_id,rx_no,content,created_at) VALUES(?,'RX-TEST','R/ uji',NOW())")->execute([$vid]);$rid=(int)$pdo->lastInsertId();
$u=['id'=>$uid,'role'=>'dokter','full_name'=>'Dokter Uji'];
$id=med_issue('rx',$rid,$u);
check($id===med_issue('rx',$rid,$u),'duplicate finalization is idempotent');
$st=$pdo->prepare('SELECT pdf_bytes,pdf_sha256,verification_url,patient_label,status FROM medical_documents WHERE id=?');$st->execute([$id]);$first=$st->fetch();
check(hash('sha256',$first['pdf_bytes'])===$first['pdf_sha256'],'stored PDF integrity');
check($first['patient_label']==='P*** U***','public masked patient');
$pdo->prepare("UPDATE prescriptions SET content='R/ revisi' WHERE id=?")->execute([$rid]);
$st->execute([$id]);check($st->fetch()['pdf_sha256']===$first['pdf_sha256'],'snapshot unchanged after source edit');
$new=med_issue('rx',$rid,$u,$id);check($new!==$id,'revision new ID');
$st->execute([$id]);check($st->fetch()['status']==='replaced','previous version replaced');
med_revoke($new,'test',$u);$st->execute([$new]);check($st->fetch()['status']==='revoked','revoked status');
check(med_status(['status'=>'valid','expires_at'=>'2000-01-01'])==='expired','expiry');
check(med_v2_ready(),'V2 schema marker');
check(med_workflow_ready(),'007 workflow migration marker');
check(med_valid_access_code('000042')&&med_valid_access_code('ABCDEF0123456789')&&!med_valid_access_code('12345')&&!med_valid_access_code('ABC123'),'new and legacy code format validation');
check((int)$pdo->query('SELECT COUNT(*) FROM medical_document_short_codes')->fetchColumn()===2,'unique reservations for initial document and revision');

$pdo->prepare("INSERT INTO health_certificates(visit_id,patient_id,doctor_id,certificate_no,exam_date,purpose,occupation,findings,conclusion,created_at) VALUES(?,?,?,'HEALTH-TEST',CURDATE(),'Uji','Karyawan','','Kesimpulan dokter',NOW())")->execute([$vid,$pid,$uid]);
$hid=(int)$pdo->lastInsertId();
health_measurements_save($hid,health_measurements_parse(['height_cm'=>'170','weight_kg'=>'87.8','color_vision'=>'Normal']));
$h=med_source('health',$hid);check((float)$h['measurements']['bmi']===30.4,'Health measurements persisted');
$hd=med_issue('health',$hid,$u);
$st->execute([$hd]);$healthSnapshot=$st->fetch();
check(str_contains($healthSnapshot['pdf_bytes'],'/Count 1 >>'),'Issued health PDF single page');
$access=$pdo->prepare('SELECT access_hash,verification_url FROM medical_documents WHERE id=?');
$access->execute([$hd]);$auth=$access->fetch();
parse_str(parse_url($auth['verification_url'],PHP_URL_QUERY),$query);$token=$query['t'];
preg_match_all('/\(([0-9]{6})\) Tj/',$healthSnapshot['pdf_bytes'],$matches);
$codes=array_values(array_filter($matches[1],fn($c)=>hash_equals($auth['access_hash'],hash('sha256',$c))));
check(count($codes)===1,'six-digit code actually embedded in issued PDF');
$code=$codes[0];$_SERVER['REMOTE_ADDR']='192.0.2.42';
check(med_access_document($token,$code)[0]===200,'six-digit softcopy authorization');
$ticket=med_create_print_ticket($hd);
$job=med_redeem_print_ticket($ticket);
check($job&&$job['pdf_sha256']===$healthSnapshot['pdf_sha256'],'print ticket returns exact final PDF');
check(med_redeem_print_ticket($ticket)===null,'print ticket cannot be replayed');
$expired=med_create_print_ticket($hd);
$pdo->prepare('UPDATE medical_print_tickets SET expires_epoch=? WHERE ticket_hash=?')->execute([time()-1,hash('sha256',$expired)]);
check(med_redeem_print_ticket($expired)===null,'expired ticket rejected');
$wrong=$code==='000000'?'111111':'000000';
for($i=0;$i<5;$i++)check(med_access_document($token,$wrong)[0]===403,'incorrect code rejected');
check(med_access_document($token,$code)[0]===429,'per-client attempt limit');
$_SERVER['REMOTE_ADDR']='192.0.2.43';
check(med_access_document($token,$code)[0]===200,'valid code works from another client below global cap');
// Verify existing printed legacy codes remain usable, then restore fixture hash.
$pdo->prepare('UPDATE medical_documents SET access_hash=? WHERE id=?')->execute([hash('sha256','ABCDEF0123456789'),$hd]);
check(med_access_document($token,'abcdef0123456789')[0]===200,'legacy softcopy code still accepted');
$pdo->prepare('UPDATE medical_documents SET access_hash=? WHERE id=?')->execute([$auth['access_hash'],$hd]);
// Synthetic color vision certificate backed by the same examination.
$pdo->prepare("INSERT INTO color_vision_certificates(visit_id,patient_id,doctor_id,certificate_no,exam_date,purpose,color_vision,conclusion,created_at) VALUES(?,?,?,'SKBW-TEST',CURDATE(),'Uji','Normal','Kesimpulan dokter',NOW())")->execute([$vid,$pid,$uid]);
$cv=(int)$pdo->lastInsertId();$cd=med_issue('color_vision',$cv,$u);
$st->execute([$cd]);$color=$st->fetch();
check(str_contains($color['pdf_bytes'],'SURAT KETERANGAN BUTA WARNA'),'separate color vision document');
$revokedTicket=med_create_print_ticket($cd);med_revoke($cd,'uji',$u);
check(med_redeem_print_ticket($revokedTicket)===null,'revoked document cannot be fetched by outstanding ticket');
// WIB midnight boundaries in server storage timezone. No old records deleted.
$oldTz=date_default_timezone_get();date_default_timezone_set('UTC');
$at=new DateTimeImmutable('2026-12-22 00:00:00+07:00');
check(med_today_bounds($at)===['2026-12-21 17:00:00','2026-12-22 17:00:00'],'WIB today converted to UTC storage');
$updateDate=$pdo->prepare('UPDATE medical_documents SET issued_at=? WHERE id=?');
$updateDate->execute(['2026-12-21 16:59:59',$id]);
$updateDate->execute(['2026-12-21 17:00:00',$new]);
$updateDate->execute(['2026-12-22 16:59:59',$hd]);
$updateDate->execute(['2026-12-22 17:00:00',$cd]);
$todayIds=array_map(fn($r)=>(int)$r['id'],med_today_documents($at));
check(in_array($new,$todayIds,true)&&in_array($hd,$todayIds,true)&&!in_array($id,$todayIds,true)&&!in_array($cd,$todayIds,true),'dashboard includes only the WIB day');
date_default_timezone_set($oldTz);

$version=$pdo->prepare('SELECT engine_version FROM medical_document_layout_versions WHERE document_id=?');$version->execute([$hd]);
check((int)$version->fetchColumn()===2,'V2 layout version stored');
health_measurements_save($hid,health_measurements_parse(['height_cm'=>'170','weight_kg'=>'90','color_vision'=>'Parsial']));
$st->execute([$hd]);check($st->fetch()['pdf_sha256']===$healthSnapshot['pdf_sha256'],'Measurement edit preserves issued snapshot');

// Synthetic visit attachment only, not real medical imagery. The minimal install
// schema may not contain optional USG tables, so isolate the fixture in a temp table.
$pdo->exec('CREATE TEMPORARY TABLE usg_images(id BIGINT PRIMARY KEY,visit_id BIGINT,file_path VARCHAR(255),caption VARCHAR(255),sort_order INT)');
$fixtureDir=__DIR__.'/../storage/uploads/ams-ci';
if(!is_dir($fixtureDir)&&!mkdir($fixtureDir,0700,true))throw new RuntimeException('Fixture directory unavailable');
$fixtureFile=$fixtureDir.'/synthetic.jpg';
file_put_contents($fixtureFile,base64_decode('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'));
try{
  $pdo->prepare('INSERT INTO usg_images VALUES(1,?,?,?,1)')->execute([$vid,'/storage/uploads/ams-ci/synthetic.jpg','Lampiran USG dummy']);
  $vs=med_source('visit',$vid);$vs['usg_report']='Ekspertise USG fixture. '.str_repeat("Temuan test.\n",120);
  $dr=['full_name'=>'Dokter Uji','sip'=>'SIP-TEST'];
  $qr='https://practice.example/verify.php?t='.str_repeat('ab',24);
  $continuous=med_pdf('visit',$vs,$dr,[],'VIS-TEST',now_dt(),$qr,'ABCDEF0123456789');
  $paginated=med_pdf('visit',$vs,$dr,[],'VIS-TEST',now_dt(),$qr,'ABCDEF0123456789',true);
  check(str_contains($continuous,'/Count 1 >>')&&str_contains($continuous,'Ekspertise / Kesimpulan USG'),'Continuous visit retains expertise');
  check(str_contains($paginated,'/Subtype /Image')&&str_contains($paginated,'Lampiran USG dummy'),'Visit retains image and caption');
  check(!str_contains($paginated,'/Count 1 >>'),'Long A4 visit PDF paginates');
}finally{unlink($fixtureFile);rmdir($fixtureDir);}
