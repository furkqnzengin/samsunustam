<?php
// Masraflar: işletme giderleri (kira, fatura, maaş, yakıt…) kategori ve hesap bazında
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
$u = aktif_usta();
$uid = (int)$u['id'];
$hesaplar = hesap_listesi($uid);

if (is_post()) {
    csrf_check();
    if (post('islem') === 'sil') {
        q("DELETE FROM kasa WHERE id = ? AND usta_id = ? AND tur = 'gider' AND musteri_id IS NULL AND belge_id IS NULL", [(int)post('id'), $uid]);
        flash('Masraf silindi.', 'info');
    } else {
        $t = para_oku(post('tutar'));
        if ($t <= 0) flash('Tutarı yazın.', 'err');
        else {
            q("INSERT INTO kasa (usta_id, tur, kategori, tutar, tarih, aciklama, hesap_id, yontem) VALUES (?, 'gider', ?, ?, ?, ?, ?, ?)", [$uid,
                mb_substr(post('kategori'), 0, 60) ?: 'Diğer', $t, preg_match('/^\d{4}-\d{2}-\d{2}$/', post('tarih')) ? post('tarih') : date('Y-m-d'),
                mb_substr(post('aciklama'), 0, 200) ?: null, hesap_dogrula($uid, (int)post('hesap_id')), isset(ODEME_YONTEMLERI[post('yontem')]) ? post('yontem') : 'nakit']);
            flash('Masraf eklendi: ' . para($t));
        }
    }
    redirect('usta/masraflar.php?' . http_build_query(['d' => get('d', 'ay')]));
}

$donem = get('d', 'ay');
[$t0, $t1] = donem_araligi($donem, get('bas'), get('bit'));
$kat = mb_substr(get('kategori'), 0, 60);
$where = ["k.usta_id = ?", "k.tur = 'gider'", 'k.musteri_id IS NULL', 'k.belge_id IS NULL', 'k.kategori <> ?'];
$params = [$uid, VIRMAN];
if ($t0) { $where[] = 'k.tarih >= ?'; $params[] = $t0; }
if ($t1) { $where[] = 'k.tarih <= ?'; $params[] = $t1; }
if ($kat !== '') { $where[] = 'k.kategori = ?'; $params[] = $kat; }
$liste = rows('SELECT k.*, h.ad AS hesap_ad FROM kasa k LEFT JOIN hesaplar h ON h.id = k.hesap_id WHERE ' . implode(' AND ', $where) . ' ORDER BY k.tarih DESC, k.id DESC LIMIT 1000', $params);
if (get('csv') === '1') csv_gonder('masraflar.csv', ['Tarih', 'Kategori', 'Açıklama', 'Hesap', 'Tutar'], array_map(fn($r) => [date('d.m.Y', strtotime($r['tarih'])), $r['kategori'], $r['aciklama'], $r['hesap_ad'], number_format((float)$r['tutar'], 2, ',', '')], $liste));
$katTop = [];
foreach ($liste as $r) $katTop[$r['kategori']] = ($katTop[$r['kategori']] ?? 0) + (float)$r['tutar'];
arsort($katTop);
$toplam = array_sum($katTop);
$kategoriler = array_unique(array_merge(GIDER_KATEGORILERI, array_column(rows("SELECT DISTINCT kategori FROM kasa WHERE usta_id = ? AND tur = 'gider' AND musteri_id IS NULL AND belge_id IS NULL AND kategori <> ?", [$uid, VIRMAN]), 'kategori')));
$qs = fn(array $ek) => '?' . http_build_query(array_filter(array_merge(['d' => $donem, 'bas' => get('bas'), 'bit' => get('bit'), 'kategori' => $kat], $ek), 'strlen'));

panel_basla('usta', 'masraflar.php', 'Masraflar', count($liste) . ' kayıt · Toplam <b class="down">' . para($toplam) . '</b>');
?>
<div class="row">
  <form method="post" class="kutu"><?= csrf_field() ?>
    <h3>🧮 Yeni masraf</h3>
    <div class="ic"><div class="fgrid" style="grid-template-columns:1fr">
      <label class="frow"><span>Kategori</span><input class="inp" name="kategori" list="dl-mkat" required placeholder="Seç ya da yaz" autocomplete="off"></label>
      <label class="frow"><span>Tutar (₺)</span><input class="inp num" name="tutar" inputmode="decimal" required placeholder="0,00"></label>
      <label class="frow"><span>Ödeme şekli</span><select class="inp" name="yontem"><?php foreach (ODEME_YONTEMLERI as $k => $ad): ?><option value="<?= $k ?>"><?= $ad ?></option><?php endforeach; ?></select></label>
      <label class="frow"><span>Kasa / banka</span><?= hesap_sec('hesap_id', $hesaplar) ?></label>
      <label class="frow"><span>Tarih</span><input class="inp" type="date" name="tarih" value="<?= date('Y-m-d') ?>"></label>
      <label class="frow"><span>Açıklama</span><input class="inp" name="aciklama" maxlength="200" placeholder="Örn: Kasım ayı dükkan kirası"></label>
    </div></div>
    <div class="alt"><span></span><button class="btn btn-main">Ekle</button></div>
  </form>
  <div class="card"><h2>Kategorilere göre</h2>
    <?php if ($katTop): ?><div class="bars"><?php foreach ($katTop as $k => $t): ?><div class="bar"><span><a class="link" href="<?= e($qs(['kategori' => $k])) ?>"><?= e($k) ?></a></span><div class="track"><div class="fill" style="width:<?= round($t / max($katTop) * 100) ?>%;background:linear-gradient(90deg,#FFB38A,#FF8431)"></div></div><span style="font-size:12px"><?= e(para($t)) ?></span></div><?php endforeach; ?></div>
    <?php else: ?><p class="muted">Bu dönemde masraf yok.</p><?php endif; ?>
  </div>
</div>
<div class="card">
  <div class="filtre2"><?= donem_linkleri($donem, $qs) ?></div>
  <form method="get" class="filtre2"><input type="hidden" name="d" value="aralik">
    <input class="inp" type="date" name="bas" value="<?= e($t0 ?? '') ?>"> – <input class="inp" type="date" name="bit" value="<?= e($t1 ?? '') ?>">
    <select class="inp" name="kategori"><option value="">Tüm kategoriler</option><?php foreach ($kategoriler as $k): ?><option <?= $k === $kat ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select>
    <button class="btn btn-main">🔍 Filtrele</button><a class="btn btn-soft" href="<?= e($qs(['csv' => '1'])) ?>">⬇ Excel</a>
  </form>
  <?php if ($liste): ?><div class="list"><?php foreach ($liste as $r): ?>
    <div class="li"><div class="kico gider">−</div><div class="grow"><b><?= e($r['kategori']) ?></b> <small class="muted">· <?= date('d.m.Y', strtotime($r['tarih'])) ?> · <?= e((string)$r['hesap_ad']) ?></small><?= $r['aciklama'] ? '<br><small class="muted">' . e($r['aciklama']) . '</small>' : '' ?></div>
      <b class="down" style="white-space:nowrap">−<?= para($r['tutar']) ?></b>
      <form method="post" onsubmit="return confirm('Silinsin mi?')"><?= csrf_field() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="kdel" title="Sil">✕</button></form></div>
  <?php endforeach; ?></div><?php else: ?><p class="muted">Kayıt yok.</p><?php endif; ?>
</div>
<datalist id="dl-mkat"><?php foreach ($kategoriler as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?></datalist>
<?= hesap_yontem_js('yontem', 'hesap_id') ?>
<?php panel_bitir();
