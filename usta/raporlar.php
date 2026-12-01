<?php
// Raporlar: ciro, tahsilat, masraf, tahmini kâr, en çok satanlar, personel ve müşteri bazında
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
$u = aktif_usta();
$uid = (int)$u['id'];

$donem = get('d', 'ay');
[$t0, $t1] = donem_araligi($donem, get('bas'), get('bit'));
$t0 ??= '2000-01-01'; $t1 ??= '2999-12-31';
$st = servis_tutar_sql(); $bt = belge_tutar_sql();

$servisCiro = (float)val("SELECT COALESCE(SUM($st), 0) FROM servisler s WHERE s.usta_id = ? AND s.durum <> 'iptal' AND DATE(s.giris_tarihi) BETWEEN ? AND ?", [$uid, $t0, $t1]);
$servisSay = (int)val("SELECT COUNT(*) FROM servisler s WHERE s.usta_id = ? AND s.durum <> 'iptal' AND DATE(s.giris_tarihi) BETWEEN ? AND ?", [$uid, $t0, $t1]);
$satisCiro = (float)val("SELECT COALESCE(SUM($bt), 0) FROM belgeler b WHERE b.usta_id = ? AND b.tur = 'satis' AND b.tarih BETWEEN ? AND ?", [$uid, $t0, $t1]);
$alislar = (float)val("SELECT COALESCE(SUM($bt), 0) FROM belgeler b WHERE b.usta_id = ? AND b.tur = 'alis' AND b.tarih BETWEEN ? AND ?", [$uid, $t0, $t1]);
$tahsilat = (float)val('SELECT COALESCE(SUM(o.tutar), 0) FROM servis_odemeleri o JOIN servisler s ON s.id = o.servis_id WHERE s.usta_id = ? AND o.tarih BETWEEN ? AND ?', [$uid, $t0, $t1])
    + (float)val("SELECT COALESCE(SUM(tutar), 0) FROM kasa WHERE usta_id = ? AND tur = 'gelir' AND kategori <> ? AND tarih BETWEEN ? AND ?", [$uid, VIRMAN, $t0, $t1]);
$masraf = (float)val("SELECT COALESCE(SUM(tutar), 0) FROM kasa WHERE usta_id = ? AND tur = 'gider' AND musteri_id IS NULL AND belge_id IS NULL AND kategori <> ? AND tarih BETWEEN ? AND ?", [$uid, VIRMAN, $t0, $t1]);
// Satılan ürünlerin alış maliyeti (ürün kartındaki alış fiyatıyla)
$maliyet = (float)val("SELECT COALESCE(SUM(k.adet * u.alis_fiyat), 0) FROM servis_kalemleri k JOIN servisler s ON s.id = k.servis_id JOIN urunler u ON u.id = k.urun_id WHERE s.usta_id = ? AND s.durum <> 'iptal' AND DATE(s.giris_tarihi) BETWEEN ? AND ?", [$uid, $t0, $t1])
    + (float)val("SELECT COALESCE(SUM(k.adet * u.alis_fiyat), 0) FROM belge_kalemleri k JOIN belgeler b ON b.id = k.belge_id JOIN urunler u ON u.id = k.urun_id WHERE b.usta_id = ? AND b.tur = 'satis' AND b.tarih BETWEEN ? AND ?", [$uid, $t0, $t1]);
$kdvsizCiro = (float)val("SELECT COALESCE(SUM(k.adet * k.birim_fiyat), 0) FROM servis_kalemleri k JOIN servisler s ON s.id = k.servis_id WHERE s.usta_id = ? AND s.durum <> 'iptal' AND DATE(s.giris_tarihi) BETWEEN ? AND ?", [$uid, $t0, $t1])
    + (float)val("SELECT COALESCE(SUM(k.adet * k.birim_fiyat), 0) FROM belge_kalemleri k JOIN belgeler b ON b.id = k.belge_id WHERE b.usta_id = ? AND b.tur = 'satis' AND b.tarih BETWEEN ? AND ?", [$uid, $t0, $t1]);
$kar = $kdvsizCiro - $maliyet - $masraf;

$enCok = rows("SELECT ad, SUM(adet) adet, SUM(net) net, MAX(birim) birim FROM (
    SELECT k.aciklama ad, k.adet, k.adet * k.birim_fiyat net, k.birim FROM servis_kalemleri k JOIN servisler s ON s.id = k.servis_id WHERE s.usta_id = ? AND s.durum <> 'iptal' AND DATE(s.giris_tarihi) BETWEEN ? AND ?
    UNION ALL SELECT k.aciklama, k.adet, k.adet * k.birim_fiyat, k.birim FROM belge_kalemleri k JOIN belgeler b ON b.id = k.belge_id WHERE b.usta_id = ? AND b.tur = 'satis' AND b.tarih BETWEEN ? AND ?
  ) x GROUP BY ad ORDER BY net DESC LIMIT 15", [$uid, $t0, $t1, $uid, $t0, $t1]);
$personel = rows("SELECT ad, COUNT(*) n, SUM(t) ciro FROM (SELECT COALESCE(NULLIF(s.teknisyen, ''), 'Atanmamış') ad, $st t FROM servisler s WHERE s.usta_id = ? AND s.durum <> 'iptal' AND DATE(s.giris_tarihi) BETWEEN ? AND ?) x GROUP BY ad ORDER BY ciro DESC", [$uid, $t0, $t1]);
$musteriler = rows("SELECT ad, SUM(t) ciro, SUM(n) n FROM (
    SELECT COALESCE(s.musteri_ad, '—') ad, $st t, 1 n FROM servisler s WHERE s.usta_id = ? AND s.durum <> 'iptal' AND DATE(s.giris_tarihi) BETWEEN ? AND ?
    UNION ALL SELECT COALESCE(b.musteri_ad, 'Perakende'), $bt, 1 FROM belgeler b WHERE b.usta_id = ? AND b.tur = 'satis' AND b.tarih BETWEEN ? AND ?
  ) x GROUP BY ad ORDER BY ciro DESC LIMIT 10", [$uid, $t0, $t1, $uid, $t0, $t1]);

// Son 12 ay: ciro ve gider
$aylar = [];
for ($i = 11; $i >= 0; $i--) $aylar[date('Y-m', strtotime("first day of -$i month"))] = ['c' => 0.0, 'g' => 0.0];
$ilk = array_key_first($aylar) . '-01';
foreach (rows("SELECT DATE_FORMAT(s.giris_tarihi, '%Y-%m') ay, SUM($st) n FROM servisler s WHERE s.usta_id = ? AND s.durum <> 'iptal' AND s.giris_tarihi >= ? GROUP BY DATE_FORMAT(s.giris_tarihi, '%Y-%m')", [$uid, $ilk]) as $r) if (isset($aylar[$r['ay']])) $aylar[$r['ay']]['c'] += (float)$r['n'];
foreach (rows("SELECT DATE_FORMAT(b.tarih, '%Y-%m') ay, SUM($bt) n FROM belgeler b WHERE b.usta_id = ? AND b.tur = 'satis' AND b.tarih >= ? GROUP BY DATE_FORMAT(b.tarih, '%Y-%m')", [$uid, $ilk]) as $r) if (isset($aylar[$r['ay']])) $aylar[$r['ay']]['c'] += (float)$r['n'];
foreach (rows("SELECT DATE_FORMAT(tarih, '%Y-%m') ay, SUM(tutar) n FROM kasa WHERE usta_id = ? AND tur = 'gider' AND kategori <> ? AND tarih >= ? GROUP BY DATE_FORMAT(tarih, '%Y-%m')", [$uid, VIRMAN, $ilk]) as $r) if (isset($aylar[$r['ay']])) $aylar[$r['ay']]['g'] += (float)$r['n'];
$max = max(1, ...array_map(fn($a) => max($a['c'], $a['g']), array_values($aylar)));
$ayKisa = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

$alacak = (float)val('SELECT COALESCE(SUM(b), 0) FROM (SELECT ' . cari_bakiye_sql() . ' b FROM musteriler m WHERE m.usta_id = ?) x WHERE b > 0', [$uid]);
$borc = -(float)val('SELECT COALESCE(SUM(b), 0) FROM (SELECT ' . cari_bakiye_sql() . ' b FROM musteriler m WHERE m.usta_id = ?) x WHERE b < 0', [$uid]);
$kasaToplam = array_sum(array_column(hesap_listesi($uid), 'bakiye'));
$stokDeger = (float)val("SELECT COALESCE(SUM(GREATEST(" . stok_sql() . ", 0) * u.alis_fiyat), 0) FROM urunler u WHERE u.usta_id = ? AND u.aktif = 1 AND u.stok_takip = 1 AND u.tur = 'urun'", [$uid]);
$qs = fn(array $ek) => '?' . http_build_query(array_filter(array_merge(['d' => $donem, 'bas' => get('bas'), 'bit' => get('bit')], $ek), 'strlen'));
$bar = fn(float $v, float $m, string $renk = '') => '<div class="track"><div class="fill" style="width:' . ($m > 0 ? round($v / $m * 100) : 0) . '%' . ($renk ? ';background:' . $renk : '') . '"></div></div>';

panel_basla('usta', 'raporlar.php', 'Raporlar', ($t0 === '2000-01-01' ? 'Tüm zamanlar' : date('d.m.Y', strtotime($t0)) . ' – ' . date('d.m.Y', strtotime(min($t1, date('Y-m-d'))))));
?>
<div class="card">
  <div class="filtre2"><?= donem_linkleri($donem, $qs) ?></div>
  <form method="get" class="filtre2"><input type="hidden" name="d" value="aralik"><input class="inp" type="date" name="bas" value="<?= e(get('bas')) ?>"> – <input class="inp" type="date" name="bit" value="<?= e(get('bit')) ?>"><button class="btn btn-main">Göster</button><button type="button" class="btn btn-ghost" onclick="print()">🖨️ Yazdır</button></form>
</div>
<div class="stats">
  <div class="stat"><div class="ic">🛠️</div><div><small>Servis cirosu (<?= $servisSay ?> kayıt)</small><b><?= para($servisCiro) ?></b></div></div>
  <div class="stat"><div class="ic">🧾</div><div><small>Satış cirosu</small><b><?= para($satisCiro) ?></b></div></div>
  <div class="stat"><div class="ic">💵</div><div><small>Tahsil edilen</small><b class="up"><?= para($tahsilat) ?></b></div></div>
  <div class="stat"><div class="ic" style="background:var(--red100)">🧮</div><div><small>Masraflar</small><b class="down"><?= para($masraf) ?></b></div></div>
</div>
<div class="stats">
  <div class="stat"><div class="ic">📦</div><div><small>Alışlar</small><b><?= para($alislar) ?></b></div></div>
  <div class="stat"><div class="ic">📈</div><div><small>Tahmini kâr <span title="KDV hariç ciro − satılan ürünlerin alış maliyeti − masraflar">ⓘ</span></small><b class="<?= $kar < 0 ? 'down' : 'up' ?>"><?= para($kar) ?></b></div></div>
  <div class="stat"><div class="ic">📥</div><div><small>Toplam alacak</small><b class="down"><?= para($alacak) ?></b><small>Borç: <?= para($borc) ?></small></div></div>
  <div class="stat"><div class="ic">🏦</div><div><small>Kasa + banka</small><b><?= para($kasaToplam) ?></b><small>Stok değeri: <?= para($stokDeger) ?></small></div></div>
</div>
<div class="card"><h2>Son 12 ay</h2>
  <div class="chart2"><?php foreach ($aylar as $ym => $a): ?><div class="col"><div class="bars2"><i class="g" style="height:<?= round($a['c'] / $max * 100) ?>%" title="Ciro <?= e(para($a['c'])) ?>"></i><i class="c" style="height:<?= round($a['g'] / $max * 100) ?>%" title="Gider <?= e(para($a['g'])) ?>"></i></div><span><?= $ayKisa[(int)substr($ym, 5) - 1] ?></span></div><?php endforeach; ?></div>
  <div class="legend"><span><i class="g"></i> Ciro (servis + satış)</span><span><i class="c"></i> Giderler (masraf + ödemeler)</span></div>
</div>
<div class="row">
  <div class="card"><h2>En çok kazandıran ürün / hizmetler</h2>
    <?php if ($enCok): $m = max(array_column($enCok, 'net')); ?><div class="bars"><?php foreach ($enCok as $r): ?><div class="bar"><span><?= e($r['ad']) ?> <small class="muted">(<?= miktar_fmt($r['adet']) ?> <?= e($r['birim']) ?>)</small></span><?= $bar((float)$r['net'], (float)$m) ?><span style="font-size:12px"><?= para($r['net']) ?></span></div><?php endforeach; ?></div>
    <small class="muted">Tutarlar KDV hariçtir.</small><?php else: ?><p class="muted">Bu dönemde satış yok.</p><?php endif; ?>
  </div>
  <div>
    <div class="card"><h2>Personel performansı</h2>
      <?php if ($personel): $m = max(array_column($personel, 'ciro')); ?><div class="bars"><?php foreach ($personel as $r): ?><div class="bar"><span><?= e($r['ad']) ?> <small class="muted">(<?= (int)$r['n'] ?> servis)</small></span><?= $bar((float)$r['ciro'], (float)$m, 'linear-gradient(90deg,#B58CFF,#852FFF)') ?><span style="font-size:12px"><?= para($r['ciro']) ?></span></div><?php endforeach; ?></div><?php else: ?><p class="muted">Veri yok.</p><?php endif; ?>
    </div>
    <div class="card"><h2>En iyi müşteriler</h2>
      <?php if ($musteriler): ?><div class="list"><?php foreach ($musteriler as $i => $r): ?><div class="li"><div class="av sm"><?= $i + 1 ?></div><div class="grow"><b><?= e($r['ad']) ?></b> <small class="muted">· <?= (int)$r['n'] ?> işlem</small></div><b><?= para($r['ciro']) ?></b></div><?php endforeach; ?></div><?php else: ?><p class="muted">Veri yok.</p><?php endif; ?>
    </div>
  </div>
</div>
<?php panel_bitir();
