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
