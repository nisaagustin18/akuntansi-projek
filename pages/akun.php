<?php
// Tambah saldo
if (isset($_POST['saldo'])) {
    try {
        $modalId = q("SELECT id_akun FROM akun WHERE kode_akun='3-100'")[0]['id_akun'] ?? null;
        if (!$modalId || $modalId == $_POST['akun']) {
            throw new Exception('Akun lawan Modal Pemilik (3-100) tidak ada atau tidak boleh dipilih.');
        }

        $amount  = (float)$_POST['jumlah'];
        $isDebit = $_POST['jenis'] == 'debit';

        $lines = $isDebit
            ? [[$amount, 0, $_POST['akun']], [0, $amount, $modalId]]
            : [[0, $amount, $_POST['akun']], [$amount, 0, $modalId]];

        post_jurnal($_POST['tgl'], 'Saldo: ' . $_POST['ket'], 'saldo_awal', $lines);
        flash('Saldo ditambahkan. Lawan transaksi: Modal Pemilik.');
    } catch (Exception $e) {
        flash($e->getMessage());
    }
    header('Location: ?p=akun');
    exit;
}

// Dropdown
$accountOptions = [];
foreach (q("SELECT id_akun,kode_akun,nama_akun FROM akun ORDER BY kode_akun") as $a) {
    $accountOptions[$a['id_akun']] = $a['kode_akun'] . ' ' . $a['nama_akun'];
}
$sideOptions = ['debit' => 'Debit', 'kredit' => 'Kredit'];
?>

<div class=card>
  <b>Tambah saldo</b>
  <form method=post class=grid style="margin-top:8px">
    <input type=hidden name=saldo value=1>
    <label>Nama akun<?=inp('akun', ['', 'select', $accountOptions])?></label>
    <label>Jenis Transaksi<?=inp('jenis', ['', 'select', $sideOptions])?></label>
    <label>Jumlah<input type=number step=any min=1 name=jumlah required></label>
    <label>Tanggal<input type=date name=tgl value="<?=date('Y-m-d')?>" required></label>
    <label>Keterangan<input name=ket required></label>
    <button>Simpan Saldo</button>
  </form>
</div>

<?php
// CRUD
$kelompok = lst(['Aktiva Lancar', 'Aktiva Tetap', 'Kewajiban Lancar', 'Kewajiban Lainnya', 'Modal', 'Pendapatan', 'Beban']);
$tipe     = lst(['Aset', 'Kewajiban', 'Modal', 'Pendapatan', 'Beban']);

crud([
    't'     => 'akun',
    'pk'    => 'id_akun',
    'p'     => 'A',
    'title' => 'akun',
    'sql'   => ' 
                SELECT a.*,
               COALESCE(SUM(d.debit), 0)  AS debit,
               COALESCE(SUM(d.kredit), 0) AS kredit
        FROM akun a
        LEFT JOIN detail_jurnal d ON d.id_akun = a.id_akun
        GROUP BY a.id_akun
        ORDER BY a.kode_akun
    ',
    'rp'    => ['debit', 'kredit'],

    'f' => [
        'kode_akun'    => ['Kode akun', 'text'],
        'nama_akun'    => ['Nama akun', 'text'],
        'kelompok'     => ['Kelompok akun', 'select', $kelompok],
        'tipe'         => ['Tipe akun', 'select', $tipe],
        'saldo_normal' => ['Saldo normal', 'select', $sideOptions],
    ],

    'show' => [
        'kode_akun'   => 'Kode',
        'nama_akun'   => 'Nama Akun',
        'kelompok'    => 'Kelompok',
        'tipe'        => 'Tipe',
        'debit' => 'Debit',
        'kredit' => 'Kredit',
    ],
]);