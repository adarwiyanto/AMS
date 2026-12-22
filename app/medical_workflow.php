<?php
/** Shared helpers for document access, dashboard and native printing. */
function med_workflow_ready(): bool {
  try {
    $st=db()->prepare('SELECT 1 FROM ams_schema_migrations WHERE version=?');
    $st->execute(['007_medical_workflow_print']);
    return (bool)$st->fetchColumn();
  } catch(Throwable $e){return false;}
}
function med_require_workflow(): void {
  if(!med_workflow_ready()){
    http_response_code(503);exit('Jalankan migrasi 007_medical_workflow_print terlebih dahulu.');
  }
}
// issued_at is written via now_dt() in PHP's configured timezone. Convert WIB day
// boundaries to that same storage timezone instead of relying on MySQL CURDATE().
function med_today_bounds(?DateTimeImmutable $now=null): array {
  $wib=new DateTimeZone('Asia/Jakarta');$storage=new DateTimeZone(date_default_timezone_get());
  $day=($now??new DateTimeImmutable('now',$wib))->setTimezone($wib)->setTime(0,0);
  return [$day->setTimezone($storage)->format('Y-m-d H:i:s'),$day->modify('+1 day')->setTimezone($storage)->format('Y-m-d H:i:s')];
}
function med_wib_date(): string {
  return (new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
}
function med_wib_datetime(string $value): string {
  return (new DateTimeImmutable($value,new DateTimeZone(date_default_timezone_get())))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i');
}
function med_today_documents(?DateTimeImmutable $now=null): array {
  $st=db()->prepare('SELECT d.id,d.source_id,d.document_type,d.document_number,d.status,d.expires_at,d.issued_at,p.full_name,d.patient_label FROM medical_documents d LEFT JOIN patients p ON p.id=d.patient_id WHERE d.issued_at>=? AND d.issued_at<? ORDER BY d.issued_at DESC,d.id DESC');
  $st->execute(med_today_bounds($now));return $st->fetchAll();
}
// Reserve within the issuance transaction. Unique key also covers simultaneous
// issuance for different patients. Old 16-character codes need no reservation.
function med_reserve_short_code(PDO $pdo): string {
  if(!$pdo->inTransaction())throw new LogicException('Code reservation requires issuance transaction.');
  $st=$pdo->prepare('INSERT IGNORE INTO medical_document_short_codes(code_hash) VALUES(?)');
  for($i=0;$i<200;$i++){
    $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
    $st->execute([hash('sha256',$code)]);
    if($st->rowCount()===1)return $code;
  }
  throw new RuntimeException('Kode softcopy tidak tersedia. Hubungi administrator.');
}
function med_valid_access_code(string $code): bool {
  return (bool)preg_match('/^(?:[0-9]{6}|[0-9A-F]{16})$/D',$code);
}
// Token stays in the existing QR (document locator), not an additional user PIN.
function med_access_document(string $token,string $code): array {
  $code=strtoupper(trim($code));
  if(!preg_match('/^[a-f0-9]{48}$/D',$token)||!med_valid_access_code($code))
    return [403,null,'Kode akses tidak valid.'];
  $pdo=db();$st=$pdo->prepare('SELECT id,status,expires_at,access_hash FROM medical_documents WHERE token_hash=?');
  $st->execute([hash('sha256',$token)]);$row=$st->fetch();
  if(!$row||med_status($row)!=='valid')return [404,null,'Dokumen tidak tersedia.'];
  // Count failed attempts across all IPs as well as each IP for this document.
  // Once a limit is reached, block all attempts until the next hour.
  $window=gmdate('Y-m-d H:00:00');
  $client=hash('sha256','client|'.$token.'|'.(string)($_SERVER['REMOTE_ADDR']??''));
  $global=hash('sha256','all|'.$token);
  $pdo->beginTransaction();
  try {
    $st=$pdo->prepare('INSERT INTO medical_document_access(document_id,client_hash,window_start,attempts) VALUES(?,?,?,0) ON DUPLICATE KEY UPDATE attempts=attempts');
    $read=$pdo->prepare('SELECT attempts FROM medical_document_access WHERE document_id=? AND client_hash=? AND window_start=? FOR UPDATE');
    $counts=[];
    foreach([$global,$client] as $key){
      $st->execute([$row['id'],$key,$window]);$read->execute([$row['id'],$key,$window]);$counts[]=(int)$read->fetchColumn();
    }
    if($counts[0]>=30||$counts[1]>=5){$pdo->commit();return [429,null,'Terlalu banyak percobaan. Coba lagi nanti.'];}
    if(!hash_equals($row['access_hash'],hash('sha256',$code))){
      $inc=$pdo->prepare('UPDATE medical_document_access SET attempts=attempts+1 WHERE document_id=? AND client_hash=? AND window_start=?');
      foreach([$global,$client] as $key)$inc->execute([$row['id'],$key,$window]);
      $pdo->commit();return [403,null,'Kode akses tidak sesuai.'];
    }
    $pdo->commit();return [200,$row,''];
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function med_create_print_ticket(int $id): string {
  $pdo=db();$pdo->beginTransaction();
  try{
    $st=$pdo->prepare('SELECT status,expires_at FROM medical_documents WHERE id=?');
    $st->execute([$id]);$doc=$st->fetch();
    if(!$doc||med_status($doc)!=='valid')throw new RuntimeException('Dokumen tidak tersedia untuk dicetak.');
    $ticket=bin2hex(random_bytes(32));$now=time();
    // Indexed bounded cleanup, no sensitive PDFs duplicated in this table.
    $pdo->prepare('DELETE FROM medical_print_tickets WHERE expires_epoch<? LIMIT 200')->execute([$now]);
    $pdo->prepare('INSERT INTO medical_print_tickets(ticket_hash,document_id,expires_epoch) VALUES(?,?,?)')->execute([hash('sha256',$ticket),$id,$now+180]);
    $pdo->commit();return $ticket;
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function med_redeem_print_ticket(string $ticket): ?array {
  if(!preg_match('/^[a-f0-9]{64}$/D',$ticket))return null;
  $hash=hash('sha256',$ticket);$pdo=db();$pdo->beginTransaction();
  try{
    // Atomically claim one ticket, then re-check status and bytes. A repeat
    // request cannot fetch the PDF. A failed network transfer needs a new ticket.
    $st=$pdo->prepare('SELECT document_id,expires_epoch FROM medical_print_tickets WHERE ticket_hash=? FOR UPDATE');
    $st->execute([$hash]);$job=$st->fetch();
    if(!$job){$pdo->commit();return null;}
    $pdo->prepare('DELETE FROM medical_print_tickets WHERE ticket_hash=?')->execute([$hash]);
    if((int)$job['expires_epoch']<=time()){$pdo->commit();return null;}
    $st=$pdo->prepare('SELECT document_number,status,expires_at,COALESCE(print_pdf_sha256,pdf_sha256) AS pdf_sha256,COALESCE(print_pdf_bytes,pdf_bytes) AS pdf_bytes FROM medical_documents WHERE id=?');
    $st->execute([$job['document_id']]);$row=$st->fetch();
    $pdo->commit();
    return $row&&med_status($row)==='valid'?$row:null;
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
