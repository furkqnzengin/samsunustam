<?php
// Tahsilat & ödemeler: müşteriden alınan / tedarikçiye yapılan ödemeler (cari bakiyeye işler)
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
require __DIR__ . '/../inc/kabul.php';
$u = aktif_usta();
$uid = (int)$u['id'];
$hesaplar = hesap_listesi($uid);

if (is_post()) {
    csrf_check();
    if (post('islem') === 'sil') {
        q('DELETE FROM kasa WHERE id = ? AND usta_id = ? AND (musteri_id IS NOT NULL OR belge_id IS NOT NULL)', [(int)post('id'), $uid]);
        flash('Hareket silindi.', 'info');
        redirect('usta/tahsilat.php');
    }
    $m = cari_dogrula($uid, (int)post('musteri_id'));
    $tutar = para_oku(post('tutar'));
    $gelir = post('tur') !== 'odeme';
    if (!$m) flash('Müşteri / tedarikçi seçin.', 'err');
    elseif ($tutar <= 0) flash('Tutarı yazın.', 'err');
    else {
        $tarih = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('tarih')) ? post('tarih') : date('Y-m-d');
        $ad = $m['unvan'] ?: $m['ad_soyad'];
        q('INSERT INTO kasa (usta_id, tur, kategori, tutar, tarih, aciklama, hesap_id, musteri_id, yontem) VALUES (?,?,?,?,?,?,?,?,?)', [
            $uid, $gelir ? 'gelir' : 'gider', $gelir ? 'Cari tahsilat' : 'Cari ödeme', $tutar, $tarih,
            mb_substr(post('aciklama') ?: $ad, 0, 200), hesap_dogrula($uid, (int)post('hesap_id')), $m['id'], isset(ODEME_YONTEMLERI[post('yontem')]) ? post('yontem') : 'nakit',
        ]);
        flash($ad . ': ' . para($tutar) . ($gelir ? ' tahsilat alındı.' : ' ödeme yapıldı.') . ' Yeni bakiye: ' . strip_tags(bakiye_goster(musteri_bakiye((int)$m['id']))));
        if (post('geri') === 'musteri') redirect('usta/musteri.php?id=' . $m['id'] . '#ekstre');
    }
    redirect('usta/tahsilat.php');
}

$donem = get('d', 'ay');
[$t0, $t1] = donem_araligi($donem, get('bas'), get('bit'));
$turF = get('t');
$hesapF = (int)get('h');
$tarihK = fn($a) => ($t0 ? " AND $a >= " . db()->quote($t0) : '') . ($t1 ? " AND $a <= " . db()->quote($t1) : '');
$hareket = rows("SELECT * FROM (
    SELECT 'kasa' AS kaynak, k.id, IF(k.tur = 'gelir', 'tahsilat', 'odeme') AS yon, k.tutar, k.tarih, k.yontem, k.hesap_id, k.aciklama, k.musteri_id, k.belge_id, NULL AS servis_id, NULL AS servis_no
      FROM kasa k WHERE k.usta_id = ? AND (k.musteri_id IS NOT NULL OR k.belge_id IS NOT NULL)" . $tarihK('k.tarih') . "
    UNION ALL
    SELECT 'servis', o.id, 'tahsilat', o.tutar, o.tarih, o.yontem, o.hesap_id, s.musteri_ad, s.musteri_id, NULL, s.id, s.no
      FROM servis_odemeleri o JOIN servisler s ON s.id = o.servis_id WHERE s.usta_id = ?" . $tarihK('o.tarih') . "
  ) x WHERE 1=1" . ($turF === 'tahsilat' || $turF === 'odeme' ? ' AND yon = ' . db()->quote($turF) : '') . ($hesapF ? ' AND hesap_id = ' . $hesapF : '') . ' ORDER BY tarih DESC, id DESC LIMIT 1000', [$uid, $uid]);
$musteriAd = [];
if ($ids = array_filter(array_unique(array_column($hareket, 'musteri_id')))) foreach (rows('SELECT id, ad_soyad, unvan FROM musteriler WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')') as $r) $musteriAd[$r['id']] = $r['unvan'] ?: $r['ad_soyad'];
$hesapAd = array_column($hesaplar, 'ad', 'id');

if (get('csv') === '1') {
    csv_gonder('tahsilat-odemeler.csv', ['Tarih', 'Tür', 'Cari', 'Açıklama', 'Ödeme şekli', 'Hesap', 'Tutar'], array_map(fn($r) => [date('d.m.Y', strtotime($r['tarih'])), $r['yon'] === 'tahsilat' ? 'Tahsilat' : 'Ödeme',
        $musteriAd[$r['musteri_id']] ?? '', $r['servis_no'] ? 'Servis #' . $r['servis_no'] : (string)$r['aciklama'], ODEME_YONTEMLERI[$r['yontem']] ?? '', $hesapAd[$r['hesap_id']] ?? '',
        ($r['yon'] === 'odeme' ? '-' : '') . number_format((float)$r['tutar'], 2, ',', '')], $hareket));
}
$topT = array_sum(array_map(fn($r) => $r['yon'] === 'tahsilat' ? (float)$r['tutar'] : 0, $hareket));
$topO = array_sum(array_map(fn($r) => $r['yon'] === 'odeme' ? (float)$r['tutar'] : 0, $hareket));
$m = get('m') ? cari_dogrula($uid, (int)get('m')) : null;
$qs = fn(array $ek) => '?' . http_build_query(array_filter(array_merge(['d' => $donem, 'bas' => get('bas'), 'bit' => get('bit'), 't' => $turF, 'h' => $hesapF ?: ''], $ek), 'strlen'));
$alacak = (float)val('SELECT COALESCE(SUM(b), 0) FROM (SELECT ' . cari_bakiye_sql() . ' b FROM musteriler m WHERE m.usta_id = ?) x WHERE b > 0', [$uid]);
$borc = (float)val('SELECT COALESCE(SUM(b), 0) FROM (SELECT ' . cari_bakiye_sql() . ' b FROM musteriler m WHERE m.usta_id = ?) x WHERE b < 0', [$uid]);

panel_basla('usta', 'tahsilat.php', 'Tahsilat & Ödemeler', 'Müşterilerden alacağın: <b class="down">' . para($alacak) . '</b> · Tedarikçilere borcun: <b>' . para(-$borc) . '</b>');
?>
<div class="row">
  <form method="post" class="kutu" id="tform"><?= csrf_field() ?>
    <h3>💸 Yeni tahsilat / ödeme</h3>
    <div class="ic">
      <div class="seg"><label><input type="radio" name="tur" value="tahsilat" checked><span>⬇ Tahsilat al</span></label><label><input type="radio" name="tur" value="odeme"><span>⬆ Ödeme yap</span></label></div>
      <div class="fgrid" style="grid-template-columns:1fr">
        <div class="frow"><span>Müşteri / tedarikçi</span><span><?= cari_sec($m, 'Müşteri / tedarikçi', true) ?><small id="bakiyebilgi" class="muted"><?= $m ? 'Bakiye: ' . bakiye_goster(musteri_bakiye((int)$m['id'])) : '' ?></small></span></div>
        <label class="frow"><span>Tutar (₺)</span><input class="inp num" name="tutar" inputmode="decimal" required placeholder="0,00"></label>
        <label class="frow"><span>Ödeme şekli</span><select class="inp" name="yontem"><?php foreach (ODEME_YONTEMLERI as $k => $ad): ?><option value="<?= $k ?>"><?= $ad ?></option><?php endforeach; ?></select></label>
        <label class="frow"><span>Kasa / banka</span><?= hesap_sec('hesap_id', $hesaplar) ?></label>
        <label class="frow"><span>Tarih</span><input class="inp" type="date" name="tarih" value="<?= date('Y-m-d') ?>"></label>
        <label class="frow"><span>Açıklama</span><input class="inp" name="aciklama" maxlength="200" placeholder="İsteğe bağlı"></label>
      </div>
    </div>
    <div class="alt"><span></span><button class="btn btn-main">Kaydet</button></div>
  </form>
  <div class="card"><h2>Bu dönem</h2>
    <div class="odeme-ozet"><span>Tahsilat <b class="up"><?= para($topT) ?></b></span><span>Ödeme <b class="down"><?= para($topO) ?></b></span><span>Net <b><?= para($topT - $topO) ?></b></span></div>
    <p class="muted small" style="margin-top:12px">Servis kayıtlarından alınan tahsilatlar ve satış/alış belgelerindeki ödemeler de burada listelenir. Borçlu müşterileri görmek için <a class="link" href="musteriler.php?bakiye=borclu">Müşteri Kartları → Borçlu olanlar</a>.</p>
  </div>
</div>
<div class="card">
  <div class="filtre2"><?= donem_linkleri($donem, $qs) ?></div>
  <form method="get" class="filtre2"><input type="hidden" name="d" value="aralik">
    <input class="inp" type="date" name="bas" value="<?= e($t0 ?? '') ?>"> – <input class="inp" type="date" name="bit" value="<?= e($t1 ?? '') ?>">
    <select class="inp" name="t"><option value="">Tahsilat + ödeme</option><option value="tahsilat" <?= $turF === 'tahsilat' ? 'selected' : '' ?>>Sadece tahsilatlar</option><option value="odeme" <?= $turF === 'odeme' ? 'selected' : '' ?>>Sadece ödemeler</option></select>
    <select class="inp" name="h"><option value="">Tüm hesaplar</option><?php foreach ($hesaplar as $x): ?><option value="<?= $x['id'] ?>" <?= $hesapF === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['ad']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-main">🔍 Filtrele</button><a class="btn btn-soft" href="<?= e($qs(['csv' => '1'])) ?>">⬇ Excel</a>
  </form>
  <?php if ($hareket): ?><div class="list"><?php foreach ($hareket as $r): $link = $r['servis_id'] ? 'servis-kayit.php?id=' . $r['servis_id'] : ($r['belge_id'] ? 'belge.php?id=' . $r['belge_id'] : ($r['musteri_id'] ? 'musteri.php?id=' . $r['musteri_id'] : '')); ?>
    <div class="li"><div class="kico <?= $r['yon'] === 'tahsilat' ? 'gelir' : 'gider' ?>"><?= $r['yon'] === 'tahsilat' ? '+' : '−' ?></div>
      <div class="grow"><b><?= e($musteriAd[$r['musteri_id']] ?? ($r['aciklama'] ?: 'Perakende')) ?></b> <small class="muted">· <?= date('d.m.Y', strtotime($r['tarih'])) ?> · <?= ODEME_YONTEMLERI[$r['yontem']] ?? '' ?> · <?= e($hesapAd[$r['hesap_id']] ?? '') ?></small><br>
        <small class="muted"><?= $link ? '<a class="link" href="' . $link . '">' : '' ?><?= $r['servis_no'] ? 'Servis #' . (int)$r['servis_no'] : e((string)$r['aciklama']) ?><?= $link ? '</a>' : '' ?></small></div>
      <b class="<?= $r['yon'] === 'tahsilat' ? 'up' : 'down' ?>" style="white-space:nowrap"><?= $r['yon'] === 'tahsilat' ? '+' : '−' ?><?= para($r['tutar']) ?></b>
      <?php if ($r['kaynak'] === 'kasa' && !$r['belge_id']): ?><form method="post" onsubmit="return confirm('Silinsin mi?')"><?= csrf_field() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="kdel" title="Sil">✕</button></form><?php endif; ?></div>
  <?php endforeach; ?></div><?php else: ?><p class="muted">Bu dönemde hareket yok.</p><?php endif; ?>
</div>
<?= hesap_yontem_js('yontem', 'hesap_id') ?>
<?php panel_bitir();
