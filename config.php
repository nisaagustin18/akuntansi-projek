<?php
session_start();

// =====================================================================
// DATABASE
// =====================================================================
$db = new PDO(
    'mysql:host=localhost;dbname=db_akuntansi;charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);


// helper
// Escape for HTML output
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

// Format to rupiah
function rp($n) {
    return number_format((float)$n, 0, ',', '.');
}

// Random 10-character ID
function nid($prefix) {
    $randomLength = 10 - strlen($prefix);
    return $prefix . substr(bin2hex(random_bytes(5)), 0, $randomLength);
}

// Run query + return all rows
function q($sql, $params = []) {
    global $db;
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// flash('text')
function flash($message = null) {
    if ($message) {
        $_SESSION['f'] = $message;
        return;
    }
    $text = $_SESSION['f'] ?? '';
    unset($_SESSION['f']);
    return $text;
}

// Build a [value => label] list for <select> from a table
function opt($table, $valueCol, $labelCol) {
    $options = [];
    foreach (q("SELECT $valueCol,$labelCol FROM $table ORDER BY $labelCol") as $row) {
        $options[$row[$valueCol]] = $row[$labelCol];
    }
    return $options;
}

// list
function lst($values) {
    return array_combine($values, $values);
}

 
// =====================================================================
// FORM FIELDS
//  
// A field is: [label, type, options (for select), flags]
//  flags: 'v' = virtual (not saved to the table, only passed to 'post')
//         'o' = optional (not required)
// ===================================================================== */

function has_flag($field, $flag) {
    return strpos($field[3] ?? '', $flag) !== false;
}

function inp($name, $field, $value = '') {
    $type     = $field[1];
    $required = has_flag($field, 'o') ? '' : ' required';

    if ($type == 'select') {
        $html = "<select name=$name$required>";
        if (!$required) {
            $html .= '<option value="">-</option>';
        }
        foreach ($field[2] as $key => $label) {
            $selected = ((string)$key === (string)$value) ? ' selected' : '';
            $html .= '<option value="' . h($key) . '"' . $selected . '>' . h($label) . '</option>';
        }
        return $html . '</select>';
    }

    $step = ($type == 'number') ? ' step=any' : '';
    return "<input name=$name type=$type value=\"" . h($value) . "\"$step$required>";
}


// =====================================================================
// GENERIC CRUD
// 
// $c keys:
//   t     table            pk    primary key column     p     ID prefix
//   title form title       f     fields (see above)     show  [column => header]
//   rp    columns shown as rupiah                       w     WHERE clause
//   sql   custom list query (overrides w)               fix   fixed values on insert
//   pre   fn($data) -> $data, runs before save
//   post  fn($id, $virtualValues, $data), runs after insert
// ===================================================================== */

function crud($c) {
    $page = h($_GET['p']);

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        if (isset($_POST['del'])) {
            crud_delete($c);
        } else {
            crud_save($c);
        }
        header("Location: ?p=$page");
        exit;
    }

    $editing = [];
    if (isset($_GET['edit'])) {
        $editing = q("SELECT * FROM {$c['t']} WHERE {$c['pk']}=?", [$_GET['edit']])[0] ?? [];
    }

    crud_form($c, $page, $editing);
    crud_table($c, $page);
}

function crud_delete($c) {
    try {
        q("DELETE FROM {$c['t']} WHERE {$c['pk']}=?", [$_POST['del']]);
        flash('Data dihapus.');
    } catch (Exception $e) {
        flash('Tidak bisa dihapus: data masih dipakai tabel lain.');
    }
}

function crud_save($c) {
    $table = $c['t'];
    $pk    = $c['pk'];

    // Split posted values into ($data) and ($virtual)
    $data    = [];
    $virtual = [];
    foreach ($c['f'] as $name => $field) {
        $value = trim($_POST[$name] ?? '');
        if (has_flag($field, 'v')) {
            $virtual[$name] = $value;
        } else {
            $data[$name] = ($value === '') ? null : $value;
        }
    }

    if (isset($c['pre'])) {
        $data = $c['pre']($data);
    }

    if (!empty($_POST['id'])) {
        // UPDATE
        $set = implode(',', array_map(fn($col) => "$col=?", array_keys($data)));
        q("UPDATE $table SET $set WHERE $pk=?", [...array_values($data), $_POST['id']]);
    } else {
        // INSERT
        $id   = nid($c['p']);
        $data = [$pk => $id] + ($c['fix'] ?? []) + $data;

        $columns      = implode(',', array_keys($data));
        $placeholders = implode(',', array_fill(0, count($data), '?'));
        q("INSERT INTO $table($columns) VALUES($placeholders)", array_values($data));

        if (isset($c['post'])) {
            $c['post']($id, $virtual, $data);
        }
    }

    flash('Data tersimpan.');
}

function crud_form($c, $page, $editing) {
    $pk    = $c['pk'];
    $title = ($editing ? 'Edit ' : 'Tambah ') . h($c['title']);
    ?>
    <div class=card>
      <b><?=$title?></b>
      <form method=post class=grid style="margin-top:8px">
        <?php if ($editing): ?>
          <input type=hidden name=id value="<?=h($editing[$pk])?>">
        <?php endif ?>

        <?php foreach ($c['f'] as $name => $field): ?>
          <?php if ($editing && has_flag($field, 'v')) continue; ?>
          <label><?=$field[0]?><?=inp($name, $field, $editing[$name] ?? '')?></label>
        <?php endforeach ?>

        <button>Simpan</button>
        <?php if ($editing): ?><a class=btn href="?p=<?=$page?>">Batal</a><?php endif ?>
      </form>
    </div>
    <?php
}

function crud_table($c, $page) {
    $pk     = $c['pk'];
    $rpCols = $c['rp'] ?? [];
    $rows   = q($c['sql'] ?? "SELECT * FROM {$c['t']} WHERE " . ($c['w'] ?? '1'));
    ?>
    <div class=card>
      <table>
        <tr>
          <th>No</th>
          <?php foreach ($c['show'] as $label): ?><th><?=$label?></th><?php endforeach ?>
          <th>Aksi</th>
        </tr>

        <?php foreach ($rows as $i => $row): ?>
        <tr>
          <td><?=$i + 1?></td>
          <?php foreach ($c['show'] as $col => $label): ?>
            <?php if (in_array($col, $rpCols)): ?>
              <td class=n><?=rp($row[$col])?></td>
            <?php else: ?>
              <td><?=h($row[$col])?></td>
            <?php endif ?>
          <?php endforeach ?>
          <td>
            <a href="?p=<?=$page?>&edit=<?=urlencode($row[$pk])?>">Edit</a>
            <form method=post style=display:inline onsubmit="return confirm('Hapus data ini?')">
              <button class=lnk name=del value="<?=h($row[$pk])?>">Hapus</button>
            </form>
          </td>
        </tr>
        <?php endforeach ?>
      </table>
    </div>
    <?php
}


// =====================================================================
//  REPORT HELPERS
//  =====================================================================

// Date-range filter
function rng() {
    $dari   = $_GET['dari']   ?? date('Y-01-01');
    $sampai = $_GET['sampai'] ?? date('Y-12-31');
    ?>
    <form class="card grid">
      <input type=hidden name=p value="<?=h($_GET['p'])?>">
      <label>Dari tanggal   <input type=date name=dari   value="<?=h($dari)?>"></label>
      <label>Sampai tanggal <input type=date name=sampai value="<?=h($sampai)?>"></label>
      <button>Tampilkan</button>
    </form>
    <?php
    return [$dari, $sampai];
}

//  Trial balance: every account with total debit (d) and credit (k) in the period.
//  Pass $includeAdjustments=false to leave out 'penyesuaian' journals.
function tb($from, $to, $includeAdjustments = true) {
    $filter = $includeAdjustments ? '' : " AND j.jenis_jurnal<>'penyesuaian'";

    return q("
        SELECT a.*, COALESCE(SUM(x.debit),0) d, COALESCE(SUM(x.kredit),0) k
        FROM akun a
        LEFT JOIN (
            SELECT dj.id_akun, dj.debit, dj.kredit
            FROM detail_jurnal dj
            JOIN jurnal j ON j.id_jurnal = dj.id_jurnal
            WHERE j.tanggal BETWEEN ? AND ? $filter
        ) x ON x.id_akun = a.id_akun
        GROUP BY a.id_akun
        ORDER BY a.kode_akun
    ", [$from, $to]);
}

// Account balance
function sal($row) {
    return $row['saldo_normal'] == 'debit'
        ? $row['d'] - $row['k']
        : $row['k'] - $row['d'];
}

// Blok for table
function blok($title, $items) {
    $total = 0;
    ?>
    <div class=card>
      <b><?=$title?></b>
      <table>
        <?php foreach ($items as [$label, $amount]): $total += $amount; ?>
          <tr><td><?=h($label)?></td><td class=n><?=rp($amount)?></td></tr>
        <?php endforeach ?>
        <tr><th>Total</th><th class=n><?=rp($total)?></th></tr>
      </table>
    </div>
    <?php
    return $total;
}


// =====================================================================
//  JOURNAL POSTING (UNFINISHED)
//  =====================================================================

// Find period
function periode_for($date) {
    $found = q(
        "SELECT id_periode FROM periode WHERE ? BETWEEN tanggal_mulai AND tanggal_selesai LIMIT 1",
        [$date]
    )[0]['id_periode'] ?? null;

    if ($found) {
        return $found;
    }

    $id = 'P' . date('Ym', strtotime($date));
    if (!q("SELECT 1 FROM periode WHERE id_periode=?", [$id])) {
        q("INSERT INTO periode VALUES(?,?,?,?,'terbuka')", [
            $id,
            date('F Y', strtotime($date)),
            date('Y-m-01', strtotime($date)),
            date('Y-m-t', strtotime($date)),
        ]);
    }
    return $id;
}

//  Save journal
function post_jurnal($date, $description, $jenis, $lines) {
    global $db;

    $totalDebit  = array_sum(array_column($lines, 0));
    $totalKredit = array_sum(array_column($lines, 1));
    if ($totalDebit <= 0 || abs($totalDebit - $totalKredit) > 0.001) {
        throw new Exception('Total debit dan kredit harus sama dan lebih dari 0.');
    }

    $id = nid('J');

    $ownTransaction = !$db->inTransaction();
    if ($ownTransaction) {
        $db->beginTransaction();
    }
    try {
        q("INSERT INTO jurnal(id_jurnal,tanggal,jenis_jurnal,keterangan) VALUES(?,?,?,?)",
          [$id, $date, $jenis, $description]);

        // Column order of detail_jurnal: id_detail_jurnal, id_jurnal, debit, kredit, id_akun
        foreach ($lines as [$debit, $kredit, $akun]) {
            q("INSERT INTO detail_jurnal VALUES(?,?,?,?,?)",
              [nid('D'), $id, $debit, $kredit, $akun]);
        }
        if ($ownTransaction) {
            $db->commit();
        }
        return $id;
    } catch (Exception $e) {
        if ($ownTransaction) {
            $db->rollBack();
        }
        throw $e;
    }
}

const AKUN_KAS        = '1-100';   // Kas
const AKUN_PIUTANG    = '1-110';   // Piutang Usaha
const AKUN_PERSEDIAAN = '1-120';   // Persediaan Barang Dagang
const AKUN_HUTANG     = '2-100';   // Hutang Usaha
const AKUN_PENJUALAN  = '4-100';   // Pendapatan Penjualan
const AKUN_HPP        = '5-100';   // Harga Pokok Penjualan

/** id_akun for a kode_akun, or a clear error if that account does not exist. */
function akun_id($kode) {
    $id = q("SELECT id_akun FROM akun WHERE kode_akun=? LIMIT 1", [$kode])[0]['id_akun'] ?? null;
    if (!$id) {
        throw new Exception("Akun dengan kode $kode tidak ditemukan di Daftar Akun.");
    }
    return $id;
}

function baca_item() {
    $items = [];
    foreach ($_POST['barang'] ?? [] as $i => $idBarang) {
        $jumlah = (int)($_POST['jumlah'][$i] ?? 0);
        $harga  = (float)($_POST['harga'][$i] ?? 0);
        if ($idBarang === '' || $jumlah <= 0) {
            continue;
        }
        if ($harga < 0) {
            throw new Exception('Harga tidak boleh negatif.');
        }
        $items[] = [$idBarang, $jumlah, $harga];
    }
    if (!$items) {
        throw new Exception('Tambahkan minimal satu barang.');
    }
    return $items;
}