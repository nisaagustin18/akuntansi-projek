<?php
/* ---------- Totals per account type (all time) ---------- */
$penjualan = $laba = 0;
foreach (tb(date('Y-m-01'), date('Y-m-t')) as $row) {
    $net = $row['k'] - $row['d'];   // kredit minus debit
    if ($row['kode_akun'] == AKUN_PENJUALAN) $penjualan += $net;
    if ($row['tipe'] == 'Pendapatan' || $row['tipe'] == 'Beban') $laba += $net;
}
$dataJual = $dataLaba = [];
for ($m = 1; $m <= 12; $m++) {
    $awal = sprintf('%s-%02d-01', date('Y'), $m);
    $jual = $untung = 0;
    foreach (tb($awal, date('Y-m-t', strtotime($awal))) as $row) {
        $net = $row['k'] - $row['d'];
        if ($row['kode_akun'] == AKUN_PENJUALAN) $jual += $net;
        if ($row['tipe'] == 'Pendapatan' || $row['tipe'] == 'Beban') $untung += $net;
    }
    $dataJual[] = $jual;
    $dataLaba[] = $untung;
}
/* ---------- Items at or below minimum stock ---------- */
$lowStock = q("
    SELECT COUNT(*) c
    FROM barang
    WHERE stok <= COALESCE(stok_minimum, 0)
")[0]['c'];

/* ---------- Accounting cycle shortcuts ---------- */
$steps = [
    '?p=jurnal'                  => 'Jurnal umum',
    '?p=bukubesar'               => 'Buku besar',
    '?p=neraca_awal'             => 'Neraca Saldo',
    '?p=posisi'                  => 'Laporan Keuangan',
    '?p=laba'                    => 'Laporan Laba Rugi',
];
?>

<div class=stats>
  <div class=card>Penjualan Bulan Ini<b>Rp <?=rp($penjualan)?></b></div>
  <div class=card><?=$laba < 0 ? 'Rugi' : 'Laba'?> Bulan Ini<b>Rp <?=rp(abs($laba))?></b></div>
</div>


<?php if ($lowStock): ?>
  <div class=msg>
    <?=$lowStock?> Barang berada di bawah atau sama dengan stok minimum
    <a href="?p=barang">Lihat Barang</a>
  </div>
<?php endif ?>
<div class=card>
  <b>Penjualan dan Laba <?=date('Y')?></b>
  <canvas id="kurva" height="100"></canvas>
</div>

<div class=card>
  <b>Siklus Akuntansi</b>
  <p class=steps>
    <?php /* kept on one line so there is no whitespace between the buttons */ ?>
    <?php foreach ($steps as $href => $label): ?><a class=btn href="<?=$href?>"><?=$label?></a><?php endforeach ?>
  </p>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('kurva'), {
  type: 'line',
  data: {
    labels: ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'],
    datasets: [
      { label: 'Penjualan', data: <?=json_encode($dataJual)?>, borderColor: 'blue',  tension: 0.3 },
      { label: 'Laba',      data: <?=json_encode($dataLaba)?>, borderColor: 'green', tension: 0.3 }
    ]
  }
});
</script>
