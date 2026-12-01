<?php
// Ürün & hizmet kartları: stok, kritik stok, fiyatlar, Excel
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
$u = aktif_usta();
$uid = (int)$u['id'];

$ara = mb_substr(get('q'), 0, 60);
$kat = mb_substr(get('kategori'), 0, 60);
$tur = get('tur');
$kritik = get('kritik') === '1';
$pasif = get('pasif') === '1';

$where = ['u.usta_id = ?', $pasif ? 'u.aktif = 0' : 'u.aktif = 1'];
$params = [$uid];
if ($ara !== '') { $where[] = '(u.ad LIKE ? OR u.kod LIKE ? OR u.barkod LIKE ?)'; array_push($params, "%$ara%", "%$ara%", "%$ara%"); }
if ($kat !== '') { $where[] = 'u.kategori = ?'; $params[] = $kat; }
if (in_array($tur, ['urun', 'hizmet'], true)) { $where[] = 'u.tur = ?'; $params[] = $tur; }
$st = stok_sql();
$sql = "SELECT * FROM (SELECT u.*, $st AS stok FROM urunler u WHERE " . implode(' AND ', $where) . ') x'
    . ($kritik ? " WHERE stok_takip = 1 AND tur = 'urun' AND kritik_stok IS NOT NULL AND stok <= kritik_stok" : '') . ' ORDER BY ad LIMIT 2000';
$liste = rows($sql, $params);

if (get('csv') === '1') {
    csv_gonder('urunler.csv', ['Kod', 'Barkod', 'Ad', 'Tür', 'Kategori', 'Birim', 'Stok', 'Kritik stok', 'Alış fiyatı', 'Satış fiyatı', 'KDV %', 'Raf'],
        array_map(fn($r) => [$r['kod'], $r['barkod'], $r['ad'], $r['tur'] === 'hizmet' ? 'Hizmet' : 'Ürün', $r['kategori'], $r['birim'],
            $r['stok_takip'] ? miktar_fmt($r['stok']) : '', $r['kritik_stok'] !== null ? miktar_fmt($r['kritik_stok']) : '',
            number_format((float)$r['alis_fiyat'], 2, ',', ''), number_format((float)$r['satis_fiyat'], 2, ',', ''), $r['kdv'], $r['raf']], $liste));
}

$kategoriler = array_column(rows('SELECT DISTINCT kategori FROM urunler WHERE usta_id = ? AND kategori IS NOT NULL ORDER BY kategori', [$uid]), 'kategori');
$deger = array_sum(array_map(fn($r) => $r['tur'] === 'urun' && $r['stok_takip'] && $r['stok'] > 0 ? $r['stok'] * $r['alis_fiyat'] : 0, $liste));
$kritikSay = count(array_filter($liste, fn($r) => $r['tur'] === 'urun' && $r['stok_takip'] && $r['kritik_stok'] !== null && $r['stok'] <= $r['kritik_stok']));
$qs = fn(array $ek) => '?' . http_build_query(array_filter(array_merge(['q' => $ara, 'kategori' => $kat, 'tur' => $tur, 'kritik' => $kritik ? '1' : '', 'pasif' => $pasif ? '1' : ''], $ek), 'strlen'));

panel_basla('usta', 'urunler.php', 'Ürün & Hizmetler', count($liste) . ' kayıt · Stok değeri (alış): <b>' . para($deger) . '</b>' . ($kritikSay ? ' · <span class="down">' . $kritikSay . ' ürün kritik stokta</span>' : ''));
?>
<div class="card">
  <form method="get" class="filtre2">
    <input class="inp grow" name="q" value="<?= e($ara) ?>" placeholder="Ürün adı, stok kodu, barkod…">
    <select class="inp" name="tur"><option value="">Ürün + hizmet</option><option value="urun" <?= $tur === 'urun' ? 'selected' : '' ?>>Sadece ürünler</option><option value="hizmet" <?= $tur === 'hizmet' ? 'selected' : '' ?>>Sadece hizmetler</option></select>
    <select class="inp" name="kategori"><option value="">Tüm kategoriler</option><?php foreach ($kategoriler as $k): ?><option <?= $k === $kat ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select>
    <label class="chk"><input type="checkbox" name="kritik" value="1" <?= $kritik ? 'checked' : '' ?>> Kritik stok</label>
    <label class="chk"><input type="checkbox" name="pasif" value="1" <?= $pasif ? 'checked' : '' ?>> Pasifler</label>
    <button class="btn btn-main">🔍 Filtrele</button>
  </form>
  <div class="filtre2" style="justify-content:flex-end">
    <?php if (!aktif_personel()): ?><a class="btn btn-ghost" href="aktar.php?tur=urun">📥 Eski verileri yükle</a><?php endif; ?>
    <a class="btn btn-soft" href="<?= e($qs(['csv' => '1'])) ?>">⬇ Excel</a>
    <a class="btn btn-main" href="urun.php">+ Yeni ürün / hizmet</a>
  </div>
  <?php if ($liste): ?><div class="scroll"><table class="tbl">
    <tr><th>Kod</th><th>Ürün / hizmet</th><th class="hide-m">Kategori</th><th>Stok</th><th class="hide-m">Alış</th><th>Satış</th><th class="hide-m">KDV</th></tr>
    <?php foreach ($liste as $r): $kr = $r['tur'] === 'urun' && $r['stok_takip'] && $r['kritik_stok'] !== null && $r['stok'] <= $r['kritik_stok']; ?>
      <tr onclick="location='urun.php?id=<?= $r['id'] ?>'" style="cursor:pointer">
        <td><small class="muted"><?= e($r['kod'] ?: '—') ?></small></td>
        <td><b><?= e($r['ad']) ?></b><?= $r['tur'] === 'hizmet' ? ' <span class="pill p-blue">Hizmet</span>' : '' ?><?= $r['raf'] ? '<small class="muted" style="display:block">Raf: ' . e($r['raf']) . '</small>' : '' ?></td>
        <td class="hide-m"><small><?= e($r['kategori'] ?: '—') ?></small></td>
        <td><?php if ($r['tur'] === 'urun' && $r['stok_takip']): ?><b class="<?= $kr || $r['stok'] < 0 ? 'down' : '' ?>"><?= miktar_fmt($r['stok']) ?></b> <small class="muted"><?= e($r['birim']) ?></small><?= $kr ? ' <span class="pill p-red">Kritik</span>' : '' ?><?php else: ?><span class="muted">—</span><?php endif; ?></td>
        <td class="hide-m"><?= para($r['alis_fiyat']) ?></td><td><?= para($r['satis_fiyat']) ?></td><td class="hide-m">%<?= (int)$r['kdv'] ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php else: ?><div class="emptybox"><div style="font-size:40px">🏷️</div><p>Henüz ürün ya da hizmet yok. Servis ve satışlarda listeden seçip stok takibi yapmak için ekle.</p>
    <p><a class="btn btn-main" href="urun.php">+ Yeni ürün / hizmet</a> <?php if (!aktif_personel()): ?><a class="btn btn-ghost" href="aktar.php?tur=urun">📥 Excel'den yükle</a><?php endif; ?></p></div><?php endif; ?>
</div>
<?php panel_bitir();
