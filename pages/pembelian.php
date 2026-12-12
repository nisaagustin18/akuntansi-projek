<?php
/* =====================================================================
 * PEMBELIAN (purchases)
 *
 * Saving a purchase does three things together, in one transaction:
 *   1. saves pembelian + detail_pembelian
 *   2. adds the quantities to barang.stok
 *   3. posts the journal automatically
 *        tunai  : Dr Persediaan / Cr Kas
 *        kredit : Dr Persediaan / Cr Hutang Usaha
 * Deleting a purchase undoes all three.
 * ===================================================================== */

function simpan_pembelian() {
    global $db;

    $tanggal    = $_POST['tanggal'];
    $idSupplier = $_POST['id_supplier'] ?? '';
    $bayar      = (($_POST['pembayaran'] ?? '') == 'kredit') ? 'kredit' : 'tunai';
    $items      = baca_item();

    $supplier = q("SELECT nama_supplier FROM supplier WHERE id_supplier=?", [$idSupplier])[0]['nama_supplier'] ?? null;
    if (!$supplier) {
        throw new Exception('Pilih supplier terlebih dahulu.');
    }

    // Check the items and work out the total
    $validBarang = array_column(q("SELECT id_barang FROM barang"), 'id_barang');
    $total  = 0;
    $detail = [];
    foreach ($items as [$idBarang, $jumlah, $harga]) {
        if (!in_array($idBarang, $validBarang, true)) {
            throw new Exception('Barang tidak ditemukan.');
        }
        $subtotal = round($jumlah * $harga, 2);
        $total   += $subtotal;
        $detail[] = [$idBarang, $jumlah, $harga, $subtotal];
    }
    if ($total <= 0) {
        throw new Exception('Total pembelian harus lebih dari 0.');
    }

    // Look the accounts up first, so a missing account stops us before anything is written
    $akunDebit  = akun_id(AKUN_PERSEDIAAN);
    $akunKredit = akun_id($bayar == 'tunai' ? AKUN_KAS : AKUN_HUTANG);

    $idPembelian = nid('PB');

    $db->beginTransaction();
    try {
        $idJurnal = post_jurnal($tanggal, "Pembelian dari $supplier ($bayar)", 'umum', [
            [$total, 0, $akunDebit],
            [0, $total, $akunKredit],
        ]);

        q("INSERT INTO pembelian(id_pembelian,tanggal,total,pembayaran,id_supplier,id_jurnal) VALUES(?,?,?,?,?,?)",
          [$idPembelian, $tanggal, $total, $bayar, $idSupplier, $idJurnal]);

        foreach ($detail as [$idBarang, $jumlah, $harga, $subtotal]) {
            q("INSERT INTO detail_pembelian(id_detail_pembelian,id_pembelian,id_barang,jumlah,harga_beli,subtotal) VALUES(?,?,?,?,?,?)",
              [nid('DB'), $idPembelian, $idBarang, $jumlah, $harga, $subtotal]);
            q("UPDATE barang SET stok = stok + ? WHERE id_barang=?", [$jumlah, $idBarang]);
        }
        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
}

function hapus_pembelian($id) {
    global $db;

    $db->beginTransaction();
    try {
        $header = q("SELECT id_jurnal FROM pembelian WHERE id_pembelian=?", [$id])[0] ?? null;
        if (!$header) {
            throw new Exception('Pembelian tidak ditemukan.');
        }

        // Take the purchased quantities back out of stock (only possible if they are still there)
        $items = q("
            SELECT d.id_barang, b.nama_barang, SUM(d.jumlah) jumlah
            FROM detail_pembelian d
            JOIN barang b ON b.id_barang = d.id_barang
            WHERE d.id_pembelian=?
            GROUP BY d.id_barang, b.nama_barang
        ", [$id]);
        foreach ($items as $it) {
            $stok = q("SELECT stok FROM barang WHERE id_barang=? FOR UPDATE", [$it['id_barang']])[0]['stok'];
            if ($stok < $it['jumlah']) {
                throw new Exception("Tidak bisa dihapus: stok {$it['nama_barang']} tinggal $stok, padahal pembelian ini menambah {$it['jumlah']}.");
            }
            q("UPDATE barang SET stok = stok - ? WHERE id_barang=?", [$it['jumlah'], $it['id_barang']]);
        }

        q("DELETE FROM pembelian WHERE id_pembelian=?", [$id]);              // detail_pembelian goes with it
        q("DELETE FROM jurnal WHERE id_jurnal=?", [$header['id_jurnal']]);   // detail_jurnal goes with it
        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
}

/* ---------- Handle the form ---------- */
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        if (isset($_POST['del'])) {
            hapus_pembelian($_POST['del']);
            flash('Pembelian dihapus. Stok dan jurnalnya ikut dibatalkan.');
        } else {
            simpan_pembelian();
            flash('Pembelian tersimpan dan jurnal dibuat otomatis.');
        }
    } catch (Exception $e) {
        flash($e->getMessage());
    }
    header('Location: ?p=pembelian');
    exit;
}

/* ---------- Data for the form ---------- */
$supplierOptions = '';
foreach (q("SELECT id_supplier, nama_supplier FROM supplier ORDER BY nama_supplier") as $s) {
    $supplierOptions .= '<option value="' . h($s['id_supplier']) . '">' . h($s['nama_supplier']) . '</option>';
}

// data-harga = the item's usual purchase price, filled in when the item is picked
$barangOptions = '';
foreach (q("SELECT id_barang, kode_barang, nama_barang, harga_beli FROM barang ORDER BY kode_barang") as $b) {
    $barangOptions .= '<option value="' . h($b['id_barang']) . '" data-harga="' . h($b['harga_beli']) . '">'
                    . h($b['kode_barang'] . ' ' . $b['nama_barang']) . '</option>';
}

// One blank item row (also reused by the "Tambah baris" button)
$rowHtml = "<tr>"
         . "<td><select name='barang[]' onchange='pilih(this)'><option value=''>- Pilih Barang -</option>$barangOptions</select></td>"
         . "<td><input type=number name='jumlah[]' class=jml min=1 step=1 value=1></td>"
         . "<td><input type=number name='harga[]' class=harga min=0 step=any></td>"
         . "</tr>";
?>

<?php if (!$supplierOptions): ?>
  <div class=msg>Belum ada supplier. <a href="?p=supplier">Tambah Supplier</a> Dulu.</div>
<?php endif ?>
<?php if (!$barangOptions): ?>
  <div class=msg>Belum Ada Barang. <a href="?p=barang">Tambah Barang</a> Dulu.</div>
<?php endif ?>

<form method=post class=card oninput="hitung()">
  <b>Tambah Pembelian</b>
  <input type=hidden name=simpan value=1>

  <div class=grid style="margin:8px 0">
    <label>Tanggal<input type=date name=tanggal value="<?=date('Y-m-d')?>" required></label>
    <label>Supplier
      <select name=id_supplier required>
        <option value="">- Pilih Supplier -</option>
        <?=$supplierOptions?>
      </select>
    </label>
    <label>Pembayaran<?=inp('pembayaran', ['', 'select', ['tunai' => 'Tunai', 'kredit' => 'Kredit (hutang)']])?></label>
  </div>

  <table>
    <thead><tr><th>Barang</th><th>Jumlah</th><th>Harga beli</th></tr></thead>
    <tbody id=rows><?=$rowHtml?></tbody>
    <tfoot><tr><th colspan=2>Total</th><th class=n id=total>0</th></tr></tfoot>
  </table>

  <p>
    <button type=button data-r="<?=h($rowHtml)?>"
            onclick="rows.insertAdjacentHTML('beforeend', this.dataset.r)">Tambah Baris</button>
    <button>Simpan Pembelian</button>
  </p>
  <small>Jurnal dibuat otomatis: Persediaan (debit) dan Kas atau Hutang Usaha (kredit). Stok bertambah.</small>
</form>

<script>
// Picking an item fills in its usual price
function pilih(sel) {
  var harga = sel.selectedOptions[0].dataset.harga;
  if (harga !== undefined) sel.closest('tr').querySelector('.harga').value = harga;
  hitung();
}
// Live total
function hitung() {
  var total = 0;
  document.querySelectorAll('#rows tr').forEach(function (r) {
    total += (+r.querySelector('.jml').value || 0) * (+r.querySelector('.harga').value || 0);
  });
  document.getElementById('total').textContent = total.toLocaleString('id-ID');
}
</script>

<?php
/* ---------- Purchase list for the selected period ---------- */
[$dari, $sampai] = rng();   // date filter, sets $dari and $sampai

$purchases = q("
    SELECT pb.id_pembelian, pb.tanggal, pb.total, pb.pembayaran, s.nama_supplier
    FROM pembelian pb
    JOIN supplier s ON s.id_supplier = pb.id_supplier
    WHERE pb.tanggal BETWEEN ? AND ?
    ORDER BY pb.tanggal DESC, pb.id_pembelian
", [$dari, $sampai]);

$itemsByPurchase = [];
$detailRows = q("
    SELECT d.id_pembelian, b.nama_barang, d.jumlah, d.harga_beli, d.subtotal
    FROM detail_pembelian d
    JOIN pembelian pb ON pb.id_pembelian = d.id_pembelian
    JOIN barang b     ON b.id_barang     = d.id_barang
    WHERE pb.tanggal BETWEEN ? AND ?
    ORDER BY b.nama_barang
", [$dari, $sampai]);
foreach ($detailRows as $d) {
    $itemsByPurchase[$d['id_pembelian']][] = $d;
}
$grandTotal = array_sum(array_column($purchases, 'total'));
?>

<div class=card>
  <table>
    <tr>
      <th>Tanggal</th><th>Supplier / Barang</th>
      <th class=n>Jumlah</th><th class=n>Harga</th><th class=n>Subtotal</th><th>Aksi</th>
    </tr>

    <?php foreach ($purchases as $buy): ?>
    <tr class=hd>
      <td><?=h($buy['tanggal'])?></td>
      <td colspan=3><b><?=h($buy['nama_supplier'])?></b> <small><?=h(ucfirst($buy['pembayaran']))?></small></td>
      <td class=n><b><?=rp($buy['total'])?></b></td>
      <td>
        <form method=post style=display:inline
              onsubmit="return confirm('Hapus pembelian ini? Stok dan jurnalnya ikut dibatalkan.')">
          <button class=lnk name=del value="<?=h($buy['id_pembelian'])?>">Hapus</button>
        </form>
      </td>
    </tr>
      <?php foreach ($itemsByPurchase[$buy['id_pembelian']] ?? [] as $it): ?>
      <tr>
        <td></td>
        <td class=ind><?=h($it['nama_barang'])?></td>
        <td class=n><?=h($it['jumlah'])?></td>
        <td class=n><?=rp($it['harga_beli'])?></td>
        <td class=n><?=rp($it['subtotal'])?></td>
        <td></td>
      </tr>
      <?php endforeach ?>
    <?php endforeach ?>

    <?php if (!$purchases): ?>
    <tr><td colspan=6>Belum ada pembelian pada periode ini</td></tr>
    <?php endif ?>

    <tr>
      <th colspan=4>Total Pembelian</th>
      <th class=n><?=rp($grandTotal)?></th>
      <th></th>
    </tr>
  </table>
</div>