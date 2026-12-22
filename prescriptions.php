<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/auth.php';
require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/controllers/common.php';
require_once __DIR__ . '/app/medical_documents.php';

auth_require_role(['admin','dokter','perawat']);
$u = auth_user();
$settings = get_settings();
csrf_validate();

$visitId = (int)($_GET['visit_id'] ?? ($_POST['visit_id'] ?? 0));
$action = $_POST['action'] ?? '';

// ===== Rekap filter (dipakai saat visit_id kosong / sidebar) =====
$range = $_GET['range'] ?? 'today';
$start = $_GET['start'] ?? '';
$end   = $_GET['end'] ?? '';

function rx_range_dates(string $range, string $start, string $end): array {
  $today = date('Y-m-d');
  if ($range === 'today') return [$today, $today];
  if ($range === 'yesterday') {
    $y = date('Y-m-d', strtotime('-1 day'));
    return [$y, $y];
  }
  if ($range === 'last7') {
    $s = date('Y-m-d', strtotime('-6 day'));
    return [$s, $today];
  }
  // custom
  if ($range === 'custom' && $start && $end) return [$start, $end];
  return [$today, $today];
}

function next_rx_no(): string {
  $prefix = 'RX' . date('Ymd');
  $row = db()->query("SELECT rx_no FROM prescriptions WHERE rx_no LIKE '{$prefix}%' ORDER BY rx_no DESC LIMIT 1")->fetch();
  $n = 1;
  if ($row && preg_match('/^RX\d{8}(\d{4})$/', $row['rx_no'], $m)) $n = (int)$m[1] + 1;
  return $prefix . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}

// ===== Load visit bila ada visit_id =====
$visit = null;
if ($visitId > 0) {
  $st = db()->prepare("SELECT v.*, p.mrn, p.full_name, p.dob, p.gender, p.address, u.full_name AS doctor_name
                       FROM visits v
                       JOIN patients p ON p.id=v.patient_id
                       LEFT JOIN users u ON u.id=v.doctor_id
                       WHERE v.id=?");
  $st->execute([$visitId]);
  $visit = $st->fetch();
}

// ===== Create prescription (mode lama: harus dari visit) =====
if ($action === 'create_rx' && $visit) {
  $content = trim($_POST['content'] ?? '');
  if ($content === '') {
    flash_set('err','Isi resep wajib.');
    redirect('/prescriptions.php?visit_id=' . $visitId);
  }
  $rxNo = next_rx_no();
  db_exec("INSERT INTO prescriptions(visit_id, rx_no, content, created_at) VALUES(?,?,?,?)",
    [$visitId, $rxNo, $content, now_dt()]
  );
  $newDocumentSource=(int)db()->lastInsertId();
  if(med_ready())redirect('/document.php?type=rx&id='.$newDocumentSource);
  flash_set('ok','Resep dibuat. No: ' . $rxNo);
  redirect('/prescriptions.php?visit_id=' . $visitId);
}

// ===== List prescriptions per visit (mode lama) =====
$rxList = [];
if ($visitId > 0) {
  $st = db()->prepare("SELECT * FROM prescriptions WHERE visit_id=? ORDER BY created_at DESC LIMIT 50");
  $st->execute([$visitId]);
  $rxList = $st->fetchAll();
}

$rxSelected=null;$rxPreview=null;$registryReady=med_ready();
if($visit&&$registryReady&&$rxList){
  $requested=(int)($_GET['preview_id']??$rxList[0]['id']);
  foreach($rxList as $candidate)if((int)$candidate['id']===$requested){$rxSelected=$candidate;break;}
  if(!$rxSelected)$rxSelected=$rxList[0];
  $issued=med_latest('rx',(int)$rxSelected['id']);
  $rxPreview=$issued&&med_status($issued)==='valid'?'/document_pdf.php?id='.$issued['id']:'/document_pdf.php?type=rx&source='.$rxSelected['id'];
}
$title = "Resep Obat";
require __DIR__ . '/app/views/partials/header.php';
?>

<div class="card">
  <div class="h1">Resep Obat</div>
  <?php if ($visit): ?>
    <div class="muted">Kunjungan: <?= e($visit['visit_no']) ?> | Pasien: <?= e($visit['mrn'].' - '.$visit['full_name']) ?></div>
  <?php else: ?>
    <div class="muted">Rekap resep berdasarkan rentang waktu.</div>
    <div style="margin-top:12px"><a class="btn" href="<?= e(url('/visits.php')) ?>">+ Buat Resep dari Pemeriksaan</a></div>
  <?php endif; ?>
</div>

<?php if (!$visit): ?>
  <?php
    list($d1, $d2) = rx_range_dates($range, $start, $end);
    $dt1 = $d1 . ' 00:00:00';
    $dt2 = $d2 . ' 23:59:59';

    $st = db()->prepare("
      SELECT rx.*, v.visit_no, p.mrn, p.full_name
      FROM prescriptions rx
      JOIN visits v ON v.id = rx.visit_id
      JOIN patients p ON p.id = v.patient_id
      WHERE rx.created_at BETWEEN ? AND ?
      ORDER BY rx.created_at DESC
      LIMIT 200
    ");
    $st->execute([$dt1, $dt2]);
    $rows = $st->fetchAll();
  ?>

  <div class="card">
    <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
      <div style="min-width:220px">
        <div class="label">Rentang</div>
        <select class="input" name="range">
          <option value="today" <?= $range==='today'?'selected':'' ?>>Hari ini</option>
          <option value="yesterday" <?= $range==='yesterday'?'selected':'' ?>>Kemarin</option>
          <option value="last7" <?= $range==='last7'?'selected':'' ?>>7 hari terakhir</option>
          <option value="custom" <?= $range==='custom'?'selected':'' ?>>Custom</option>
        </select>
      </div>
      <div>
        <div class="label">Mulai</div>
        <input class="input" type="text" data-ams-date="1" inputmode="numeric" maxlength="10" placeholder="dd/mm/yyyy" autocomplete="off" name="start" value="<?= e($d1) ?>">
      </div>
      <div>
        <div class="label">Sampai</div>
        <input class="input" type="text" data-ams-date="1" inputmode="numeric" maxlength="10" placeholder="dd/mm/yyyy" autocomplete="off" name="end" value="<?= e($d2) ?>">
      </div>
      <button class="btn secondary" type="submit">Terapkan</button>
    </form>
  </div>

  <div class="card">
    <div class="h1" style="font-size:16px">Daftar Resep</div>
    <table class="table">
      <thead>
        <tr>
          <th>Tanggal</th>
          <th>No Resep</th>
          <th>Pasien</th>
          <th>No Kunjungan</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $rx): ?>
          <tr>
            <td><?= e($rx['created_at']) ?></td>
            <td><?= e($rx['rx_no']) ?></td>
            <td><?= e(($rx['mrn'] ?? '').' - '.($rx['full_name'] ?? '')) ?></td>
            <td><?= e($rx['visit_no'] ?? '-') ?></td>
            <td>
              <a class="btn small" href="<?= e(url('/print_rx.php?id='.(int)$rx['id'])) ?>" target="_blank">Preview / Cetak</a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="muted">Tidak ada data.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <script src="<?= e(url('/public/assets/js/rx_items.js')) ?>"></script>
<?php require __DIR__ . '/app/views/partials/footer.php'; ?>
  <?php exit; ?>
<?php endif; ?>

<?php if ($visit): ?>
<div class="ams-rx-workspace">
  <aside class="card ams-rx-history">
    <h2 class="h1">Riwayat Resep</h2>
    <?php foreach($rxList as $item): ?>
      <a class="doc-history-item <?= $rxSelected&&$rxSelected['id']===$item['id']?'selected':'' ?>" href="<?= e(url('/prescriptions.php?visit_id='.$visitId.'&preview_id='.$item['id'])) ?>"><strong><?= e($item['rx_no']) ?></strong><span class="muted"><?= e($item['created_at']) ?></span></a>
      <?php if(!$registryReady):?><a class="btn small secondary" target="_blank" rel="noopener" href="<?= e(url('/print_rx.php?id='.$item['id'])) ?>">Print Resep Lama</a><?php endif;?>
    <?php endforeach;if(!$rxList):?><p class="muted">Belum ada resep.</p><?php endif;?>
  </aside>
  <section class="card ams-rx-paper">
    <div class="doc-toolbar"><strong>Preview Resep A5</strong><?php if($rxSelected):?><a class="btn small" href="<?= e(url('/document.php?type=rx&id='.$rxSelected['id'])) ?>">Kelola / Cetak</a><?php endif;?></div>
    <?php if($rxPreview):?><div class="ams-pdf-viewer" data-pdf-url="<?= e(url($rxPreview)) ?>"><p>Memuat resep A5…</p></div><script type="module" src="<?= e(url('/public/assets/js/medical_pdf_viewer.js')) ?>"></script><?php else:?><div class="rx-paper-empty"><div><strong>148 × 210 mm (A5)</strong><p>Resep akan ditampilkan setelah disimpan.</p></div></div><?php endif;?>
  </section>
  <div class="card ams-rx-compose">
    <div class="h1" style="font-size:16px">Buat Resep</div>
    <form method="post" class="grid">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create_rx">
      <input type="hidden" name="visit_id" value="<?= (int)$visitId ?>">
      <div class="col-12">
        <div class="label">Rincian Obat</div>
        <div id="rxItems" class="rx-items" aria-label="Rincian obat">
          <div class="rx-item"><label>Nama obat<input class="input" data-rx="drug" placeholder="Nama / kekuatan"></label><label>Dosis<input class="input" data-rx="dose" placeholder="Dosis"></label><label>Aturan pakai<input class="input" data-rx="directions" placeholder="Aturan pakai"></label><label>Jumlah<input class="input" data-rx="quantity" placeholder="Jumlah / satuan"></label><button type="button" class="btn small secondary" data-rx-remove aria-label="Hapus baris">×</button></div>
        </div>
        <button id="rxAdd" class="btn small secondary" type="button">+ Tambah Obat</button>
        <button id="rxAppend" class="btn small secondary" type="button">Masukkan ke Isi Resep</button>
        <div id="rxError" class="muted" role="status"></div>
        <div class="label">Isi resep (bebas diedit)</div>
        <textarea class="input" id="rxContent" name="content" placeholder="R/ ..."></textarea>
      </div>
      <div class="col-12" style="display:flex;justify-content:flex-end">
        <button class="btn" type="submit">Simpan &amp; Preview</button>
      </div>
    </form>
  </div>

</div>

<?php endif; ?>

<script src="<?= e(url('/public/assets/js/rx_items.js')) ?>"></script>
<?php require __DIR__ . '/app/views/partials/footer.php'; ?>
