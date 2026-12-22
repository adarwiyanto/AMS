<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/auth.php';
require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/controllers/common.php';
require_once __DIR__ . '/app/medical_documents.php';

auth_require();
$u = auth_user();
$settings = get_settings();

$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$nextMonth = date('Y-m-01', strtotime('first day of next month'));
$dashboard = [
  'patients' => (int)db()->query('SELECT COUNT(*) FROM patients')->fetchColumn(),
  'visits_today' => 0,
  'queue_today' => 0,
  'visits_month' => 0,
];
$st=db()->prepare('SELECT COUNT(*) FROM visits WHERE visit_date>=? AND visit_date<?');
$st->execute([$today, date('Y-m-d',strtotime('+1 day'))]);
$dashboard['visits_today']=(int)$st->fetchColumn();
$st=db()->prepare('SELECT COUNT(*) FROM visit_queue WHERE queue_date=?');
$st->execute([$today]);$dashboard['queue_today']=(int)$st->fetchColumn();
$st=db()->prepare('SELECT COUNT(*) FROM visits WHERE visit_date>=? AND visit_date<?');
$st->execute([$monthStart,$nextMonth]);$dashboard['visits_month']=(int)$st->fetchColumn();
$recent=[];$documentReady=med_ready();
if($documentReady){
 $st=db()->query('SELECT d.id,d.document_type,d.document_number,d.status,d.expires_at,d.issued_at,p.full_name,d.patient_label FROM medical_documents d LEFT JOIN patients p ON p.id=d.patient_id ORDER BY d.issued_at DESC,d.id DESC LIMIT 6');
 $recent=$st->fetchAll();
}
$title = "Dashboard";
require __DIR__ . '/app/views/partials/header.php';
?>
<div class="ams-dashboard-preview">
  <div class="ams-welcome"><h1>Selamat datang, <?= e($u['full_name']) ?></h1><p>Praktik Dokter Spesialis Radiologi · <?= e(date('d/m/Y')) ?></p></div>
  <div class="ams-preview-metrics">
  <?php foreach ([
    ['Total Pasien','patients','blue','patients'],
    ['Kunjungan Hari Ini','visits_today','green','calendar'],
    ['Pendaftaran Hari Ini','queue_today','orange','newpatient'],
    ['Kunjungan Bulan Ini','visits_month','purple','month']
  ] as $metric): ?>
    <div class="ams-preview-metric ams-metric-<?= e($metric[2]) ?>">
      <div class="ams-preview-metric-title"><span class="ams-preview-metric-symbol ams-symbol-<?= e($metric[3]) ?>" aria-hidden="true"></span><span><?= e($metric[0]) ?></span></div>
      <div class="ams-preview-metric-number"><?= number_format($dashboard[$metric[1]],0,',','.') ?></div>
      <span class="ams-metric-watermark ams-symbol-<?= e($metric[3]) ?>" aria-hidden="true"></span>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<div class="ams-dashboard-section">
 <section class="card doc-table-scroll">
   <div class="doc-toolbar"><h2 class="h1">Dokumen Terbaru</h2><a class="btn small secondary" href="<?= e(url('/medical_documents.php')) ?>">Lihat Semua</a></div>
   <table class="table"><thead><tr><th>Jenis Dokumen</th><th>Nomor</th><th>Pasien</th><th>Terbit</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
   <?php foreach($recent as $d):$status=med_status($d);?>
   <tr><td><?= e(med_types()[$d['document_type']]??'-') ?></td><td><?= e($d['document_number']) ?></td><td><?= e($d['full_name']??$d['patient_label']) ?></td><td><?= e(substr($d['issued_at'],0,10)) ?></td><td><span class="doc-badge <?= e($status) ?>"><?= e(med_status_label($status)) ?></span></td><td><?php if($status==='valid'):?><a class="btn small secondary" target="_blank" rel="noopener" href="<?= e(url('/document_pdf.php?id='.$d['id'])) ?>">PDF</a><?php endif;?></td></tr>
   <?php endforeach;if(!$recent):?><tr><td colspan="6" class="doc-empty"><?= $documentReady?'Belum ada dokumen diterbitkan.':'Migrasi dokumen belum aktif.' ?></td></tr><?php endif;?>
   </tbody></table>
 </section>
 <section class="card"><h2 class="h1">Aksi Cepat</h2><div class="ams-quick-actions">
  <a class="btn secondary" href="<?= e(url('/patients.php')) ?>">+ Pasien</a>
  <a class="btn secondary" href="<?= e(url('/visits.php')) ?>">Pemeriksaan Pasien</a>
  <a class="btn secondary" href="<?= e(url('/prescriptions.php')) ?>">Buat Resep</a>
  <a class="btn secondary" href="<?= e(url('/referrals.php')) ?>">Surat Rujukan</a>
  <a class="btn secondary" href="<?= e(url('/health_certificates.php')) ?>">Surat Sehat</a>
  <a class="btn secondary" href="<?= e(url('/sick_letters.php')) ?>">Surat Sakit</a>
 </div></section>
</div>
<?php require __DIR__ . '/app/views/partials/footer.php'; ?>
