<?php
require 'config.php';

/* ---------- setup & logout ---------- */
if(!q("SELECT 1 FROM user LIMIT 1"))q("INSERT INTO user VALUES(?,?,?,?,?)",['U001','admin','Administrator',password_hash('admin123',PASSWORD_DEFAULT),'admin']);
if(isset($_GET['out'])){session_destroy();header('Location: index.php');exit;}

/* ---------- login ---------- */
$err='';
if(!isset($_SESSION['u'])&&isset($_POST['username'])){
  $r=q("SELECT * FROM user WHERE username=?",[$_POST['username']])[0]??null;
  if($r&&password_verify($_POST['password'],$r['password'])){$_SESSION['u']=$r['id_user'];header('Location: index.php');exit;}
  $err='Username atau password salah.';
}
if(!isset($_SESSION['u'])):
?>
<!doctype html>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="style.css">
<title>Masuk</title>

<main style="max-width:360px;margin:12vh auto">
  <h1>Masuk ke Akuntansi</h1>
  <?php if($err): ?><div class="msg"><?=h($err)?></div><?php endif ?>
  <form method="post" class="card grid" style="flex-direction:column;align-items:stretch">
    <label>Username<input name="username" required></label>
    <label>Password<input type="password" name="password" required></label>
    <button>Masuk</button>
  </form>
</main>
<?php exit; endif;

/* ---------- routing ---------- */
$T=['dashboard'=>'Dashboard',
// 'hutang'=>'Daftar Hutang','piutang'=>'Daftar Piutang',
    'akun'=>'Daftar Akun','jurnal'=>'Jurnal Umum','bukubesar'=>'Buku Besar', 'neraca_awal'=>'Neraca Saldo',
    'posisi'=>'Laporan Posisi Keuangan','labarugi'=>'Laporan Laba Rugi',
     'barang'=>'Data Barang','kategori'=>'Jenis Barang','merek'=>'Merek Barang','supplier'=>'Supplier','laporan_persediaan'=>'Laporan Persediaan',
    'pembelian'=>'Pembelian','penjualan'=>'Penjualan'];
$p=$_GET['p']??'dashboard';if(!isset($T[$p]))$p='dashboard';
$_GET['p']=$p;$jenis=$p;$mode=$p=='neraca_akhir'?'akhir':'awal';
$file=['hutang'=>'hp','piutang'=>'hp','neraca_awal'=>'neraca','neraca_akhir'=>'neraca'][$p]??$p;
function on($k){global $p;return $k==$p?' class="on"':'';}
?>
<!doctype html>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="style.css">
<title><?=h($T[$p])?></title>

<nav>   
  <h2>Sistem Akuntansi</h2>
  <a href="?p=dashboard"<?=on('dashboard')?>>Dashboard</a>
 
  <small>Transaksi</small>
  <a href="?p=pembelian"<?=on('pembelian')?>>Pembelian</a>
  <a href="?p=penjualan"<?=on('penjualan')?>>Penjualan</a>

  <small>Akuntansi</small>
  <a href="?p=akun"<?=on('akun')?>>Daftar Akun</a>
  <a href="?p=jurnal"<?=on('jurnal')?>>Jurnal Umum</a>
  <a href="?p=bukubesar"<?=on('bukubesar')?>>Buku Besar</a>
  
  <small>Laporan</small>
  <a href="?p=neraca_awal"<?=on('neraca_awal')?>>Neraca Saldo</a>
  <a href="?p=posisi"<?=on('posisi')?>>Laporan Keuangan</a>
  <a href="?p=labarugi"<?=on('labarugi')?>>Laporan Laba Rugi</a>

  <small>Persediaan</small>
  <a href="?p=barang"<?=on('barang')?>>Data Barang</a>
  <a href="?p=kategori"<?=on('kategori')?>>Jenis Barang</a>
  <a href="?p=merek"<?=on('merek')?>>Merek Barang</a>
  <a href="?p=supplier"<?=on('supplier')?>>Supplier</a>
  <a href="?p=laporan_persediaan"<?=on('laporan_persediaan')?>>Laporan Persediaan</a>

  <small>&nbsp;</small>
  <a href="?out=1">Keluar</a>
</nav>

<main>
  <h1><?=h($T[$p])?></h1>
  <?php if($m=flash()): ?><div class="msg"><?=h($m)?></div><?php endif ?>
  <?php include "pages/$file.php"; ?>
</main>