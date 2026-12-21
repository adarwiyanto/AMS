<?php
// Run automatically from deployment runner BEFORE enabling the new code.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/db.php';
function migration_backup(): string {
  $root=realpath(__DIR__.'/..');
  $dir=realpath((string)getenv('AMS_DB_BACKUP_DIR'));
  if(!$dir||!is_dir($dir)||!is_writable($dir)||$dir===$root||strpos($dir,$root.DIRECTORY_SEPARATOR)===0)
    throw new RuntimeException('AMS_DB_BACKUP_DIR harus menunjuk direktori privat di luar web root.');
  if((fileperms($dir)&0077)!==0)throw new RuntimeException('Folder backup wajib privat (permission 0700).');
  $cfg=config()['db'];$secret=tempnam($dir,'.ams-mysql-');
  if($secret===false)throw new RuntimeException('Tidak dapat membuat konfigurasi backup.');
  chmod($secret,0600);
  $escape=static function($v){return '"'.str_replace(["\\","\"","\n","\r"],["\\\\","\\\"","\\n","\\r"],(string)$v).'"';};
  $ini="[client]\n";
  foreach(['host','port','user','password'] as $key){$value=$key==='password'?$cfg['pass']:$cfg[$key];$ini.=$key.'='.$escape($value)."\n";}
  $path=$dir.DIRECTORY_SEPARATOR.'ams-pre-005-'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.sql';
  try{
    if(file_put_contents($secret,$ini)===false)throw new RuntimeException('Gagal menulis konfigurasi backup.');
    $out=fopen($path,'x+b');if(!$out)throw new RuntimeException('Tidak dapat membuat file backup.');
    chmod($path,0600);
    $dump=getenv('AMS_MYSQLDUMP')?:'mysqldump';
    $cmd=[$dump,'--defaults-extra-file='.$secret,'--single-transaction','--quick','--triggers','--no-tablespaces','--hex-blob','--databases',$cfg['name']];
    $proc=proc_open($cmd,[0=>['pipe','r'],1=>$out,2=>['pipe','w']],$pipes);
    if(!is_resource($proc)){fclose($out);throw new RuntimeException('Tidak dapat menjalankan mysqldump.');}
    fclose($pipes[0]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);$rc=proc_close($proc);fclose($out);
    clearstatcache(true,$path);
    if($rc!==0||!is_file($path)||filesize($path)<100){@unlink($path);throw new RuntimeException('Backup gagal; migrasi dibatalkan.');}
    return $path;
  }finally{@unlink($secret);}
}
try {
  $pdo=db();$version='005_medical_documents';
  $lock='ams_migrate_'.substr(hash('sha256',(string)config()['db']['name']),0,40);
  $st=$pdo->prepare('SELECT GET_LOCK(?, 30)');$st->execute([$lock]);
  if ((int)$st->fetchColumn()!==1) throw new RuntimeException('Migration lock unavailable.');
  try {
    $exists=$pdo->query("SHOW TABLES LIKE 'ams_schema_migrations'")->fetchColumn();
    if ($exists) {
      $st=$pdo->prepare('SELECT 1 FROM ams_schema_migrations WHERE version=?');$st->execute([$version]);
      if ($st->fetchColumn()) { echo "Migration already applied.\n"; exit(0); }
    }
    $backup=migration_backup();
    echo "Backup created successfully.\n";
    $sql=file_get_contents(__DIR__.'/../migrations/005_medical_documents.sql');
    foreach (explode(';',$sql) as $statement) if (trim($statement)!=='') $pdo->exec($statement);
    foreach (['medical_documents','health_certificates','medical_document_sequences','medical_document_access','other_medical_letters'] as $table) {
      $pdo->query('SELECT 1 FROM '.$table.' LIMIT 0');
    }
    $pdo->query('SELECT document_type,source_id,revision,token_hash,verification_url,access_hash,pdf_sha256,pdf_bytes,print_pdf_sha256,print_pdf_bytes,status,expires_at,revoked_reason,replaced_by FROM medical_documents LIMIT 0');
    $pdo->query('SELECT document_id,client_hash,window_start,attempts FROM medical_document_access LIMIT 0');
    $pdo->prepare('INSERT INTO ams_schema_migrations(version,applied_at) VALUES (?,NOW())')->execute([$version]);
    echo "Migration applied: $version\n";
  } finally { $st=$pdo->prepare('SELECT RELEASE_LOCK(?)');$st->execute([$lock]); }
} catch(Throwable $e) { fwrite(STDERR,"Migration failed. Deployment must stop: ".$e->getMessage()."\n"); exit(1); }
