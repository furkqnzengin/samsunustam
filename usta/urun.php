<?php
// Ürün / hizmet kartı: bilgiler, fiyatlar, stok hareketleri, stok sayımı
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
$u = aktif_usta();
$uid = (int)$u['id'];
$id = (int)get('id');
$r = $id ? row('SELECT u.*, ' . stok_sql() . ' AS stok FROM urunler u WHERE u.id = ? AND u.usta_id = ?', [$id, $uid]) : null;
if ($id && !$r) { flash('Ürün bulunamadı.', 'err'); redirect('usta/urunler.php'); }

if (is_post()) {
    csrf_check();
    $islem = post('islem');
    if ($r && $islem === 'sil') {
        q('UPDATE servis_kalemleri SET urun_id = NULL WHERE urun_id = ?', [$id]);
        q('UPDATE belge_kalemleri SET urun_id = NULL WHERE urun_id = ?', [$id]);
        q('DELETE FROM urunler WHERE id = ?', [$id]);
        flash('Ürün silindi. Geçmiş kayıtlardaki satırlar duruyor.', 'info');
        redirect('usta/urunler.php');
    }
    if ($r && $islem === 'sayim') {
        $sayim = (float)str_replace(',', '.', post('sayim'));
        $fark = round($sayim - (float)$r['stok'], 2);
        if (abs($fark) >= 0.01) {
            q("INSERT INTO stok_hareketleri (usta_id, urun_id, miktar, kaynak, tarih, aciklama) VALUES (?,?,?, 'sayim', CURDATE(), ?)", [$uid, $id, $fark, mb_substr(post('sayim_not'), 0, 200) ?: 'Stok sayımı']);
            flash('Stok ' . miktar_fmt($sayim) . ' ' . $r['birim'] . ' olarak güncellendi (' . ($fark > 0 ? '+' : '') . miktar_fmt($fark) . ').');
        } else flash('Stok zaten ' . miktar_fmt($sayim) . '.', 'info');
        redirect('usta/urun.php?id=' . $id);
    }
    $ad = mb_substr(preg_replace('/\s+/u', ' ', post('ad')), 0, 150);
    $kdv = (int)post('kdv');
    $v = [
        post('tur') === 'hizmet' ? 'hizmet' : 'urun', mb_substr(post('kod'), 0, 40) ?: null, mb_substr(post('barkod'), 0, 40) ?: null, $ad,
        mb_substr(post('kategori'), 0, 60) ?: null, in_array(post('birim'), KALEM_BIRIMLERI, true) ? post('birim') : 'Adet',
        para_oku(post('alis_fiyat')), para_oku(post('satis_fiyat')), in_array($kdv, KDV_ORANLARI, true) ? $kdv : 20,
        post('stok_takip') ? 1 : 0, post('kritik_stok') !== '' ? (float)str_replace(',', '.', post('kritik_stok')) : null,
        mb_substr(post('raf'), 0, 40) ?: null, mb_substr(post('aciklama'), 0, 255) ?: null, post('aktif') || !$r ? 1 : 0,
    ];
    if (mb_strlen($ad) < 2) { flash('Ürün / hizmet adını yazın.', 'err'); redirect('usta/urun.php' . ($id ? '?id=' . $id : '')); }
    if ($v[1] && val('SELECT id FROM urunler WHERE usta_id = ? AND kod = ? AND id <> ?', [$uid, $v[1], $id])) { flash('Bu stok kodu başka bir üründe kullanılıyor.', 'err'); redirect('usta/urun.php' . ($id ? '?id=' . $id : '')); }
    if ($r) {
        q('UPDATE urunler SET tur=?, kod=?, barkod=?, ad=?, kategori=?, birim=?, alis_fiyat=?, satis_fiyat=?, kdv=?, stok_takip=?, kritik_stok=?, raf=?, aciklama=?, aktif=? WHERE id = ?', [...$v, $id]);
        flash('Kaydedildi.');
    } else {
        q('INSERT INTO urunler (tur, kod, barkod, ad, kategori, birim, alis_fiyat, satis_fiyat, kdv, stok_takip, kritik_stok, raf, aciklama, aktif, usta_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$v, $uid]);
        $id = (int)db()->lastInsertId();
        $acilis = (float)str_replace(',', '.', post('acilis_stok'));
        if ($acilis != 0 && $v[0] === 'urun') q("INSERT INTO stok_hareketleri (usta_id, urun_id, miktar, kaynak, tarih, aciklama) VALUES (?,?,?, 'acilis', CURDATE(), 'Açılış stoğu')", [$uid, $id, $acilis]);
        flash('Ürün eklendi.');
        if (post('yeni')) redirect('usta/urun.php');
    }
    redirect('usta/urun.php?id=' . $id);
}

$hareket = $r ? rows('SELECT * FROM stok_hareketleri WHERE urun_id = ? ORDER BY tarih DESC, id DESC LIMIT 200', [$id]) : [];
$kategoriler = array_unique(array_merge(array_column(rows('SELECT DISTINCT kategori FROM urunler WHERE usta_id = ? AND kategori IS NOT NULL', [$uid]), 'kategori'), URUN_KATEGORI_ORNEK));
$v = fn($k, $d = '') => e((string)($r[$k] ?? $d));
$fmt = fn($n) => number_format((float)$n, 2, ',', '.');
$kaynakAd = ['acilis' => 'Açılış', 'sayim' => 'Sayım', 'alis' => 'Alış', 'satis' => 'Satış', 'servis' => 'Servis'];

panel_basla('usta', 'urunler.php', $r ? $r['ad'] : 'Yeni ürün / hizmet', $r && $r['tur'] === 'urun' && $r['stok_takip'] ? 'Stok: <b class="' . ($r['stok'] <= 0 ? 'down' : '') . '">' . miktar_fmt($r['stok']) . ' ' . e($r['birim']) . '</b>' : '');
?>
<div class="row">
  <form method="post" class="kutu" id="uform"><?= csrf_field() ?>
    <h3>🏷️ Ürün / Hizmet Bilgileri</h3>
    <div class="ic"><div class="fgrid">
      <div class="frow wide"><span>Tür</span><span class="seg" style="margin:0;max-width:320px">
        <label><input type="radio" name="tur" value="urun" <?= ($r['tur'] ?? 'urun') === 'urun' ? 'checked' : '' ?>><span>📦 Ürün</span></label>
        <label><input type="radio" name="tur" value="hizmet" <?= ($r['tur'] ?? '') === 'hizmet' ? 'checked' : '' ?>><span>🛠️ Hizmet</span></label></span></div>
      <label class="frow wide"><span>Ad *</span><input class="inp" name="ad" required maxlength="150" value="<?= $v('ad') ?>" placeholder="Örn: Motul 5W-30 Motor Yağı"></label>
      <label class="frow"><span>Stok kodu</span><input class="inp" name="kod" maxlength="40" value="<?= $v('kod') ?>"></label>
      <label class="frow"><span>Barkod</span><input class="inp" name="barkod" maxlength="40" value="<?= $v('barkod') ?>"></label>
      <label class="frow"><span>Kategori</span><input class="inp" name="kategori" maxlength="60" list="dl-kat" value="<?= $v('kategori') ?>"></label>
      <label class="frow"><span>Birim</span><select class="inp" name="birim"><?php foreach (KALEM_BIRIMLERI as $b): ?><option <?= ($r['birim'] ?? 'Adet') === $b ? 'selected' : '' ?>><?= $b ?></option><?php endforeach; ?></select></label>
      <label class="frow"><span>Alış fiyatı (KDV hariç)</span><input class="inp num" name="alis_fiyat" inputmode="decimal" value="<?= $r ? $fmt($r['alis_fiyat']) : '' ?>" placeholder="0,00"></label>
      <label class="frow"><span>Satış fiyatı (KDV hariç)</span><input class="inp num" name="satis_fiyat" inputmode="decimal" value="<?= $r ? $fmt($r['satis_fiyat']) : '' ?>" placeholder="0,00"></label>
      <label class="frow"><span>KDV</span><select class="inp" name="kdv"><?php foreach (KDV_ORANLARI as $k): ?><option value="<?= $k ?>" <?= (int)($r['kdv'] ?? ($u['kdv_varsayilan'] ?: 20)) === $k ? 'selected' : '' ?>>%<?= $k ?></option><?php endforeach; ?></select></label>
      <div class="frow"><span>KDV dahil satış</span><b id="kdvli" style="padding-top:10px">—</b></div>
      <label class="frow urun-alan"><span>Stok takibi</span><span><label class="chk"><input type="checkbox" name="stok_takip" value="1" <?= ($r['stok_takip'] ?? 1) ? 'checked' : '' ?>> Stok miktarını takip et</label></span></label>
      <label class="frow urun-alan"><span>Kritik stok</span><input class="inp num" name="kritik_stok" inputmode="decimal" value="<?= $r && $r['kritik_stok'] !== null ? miktar_fmt($r['kritik_stok']) : '' ?>" placeholder="Bu miktara düşünce uyar"></label>
      <?php if (!$r): ?><label class="frow urun-alan"><span>Mevcut stok</span><input class="inp num" name="acilis_stok" inputmode="decimal" placeholder="0"></label><?php endif; ?>
      <label class="frow urun-alan"><span>Raf / yer</span><input class="inp" name="raf" maxlength="40" value="<?= $v('raf') ?>"></label>
      <label class="frow wide"><span>Açıklama</span><input class="inp" name="aciklama" maxlength="255" value="<?= $v('aciklama') ?>"></label>
      <?php if ($r): ?><label class="frow"><span>Durum</span><span><label class="chk"><input type="checkbox" name="aktif" value="1" <?= $r['aktif'] ? 'checked' : '' ?>> Aktif (listelerde görünsün)</label></span></label><?php endif; ?>
    </div></div>
    <div class="alt"><a class="btn btn-ghost" href="urunler.php">← Liste</a>
      <span><?php if (!$r): ?><button class="btn btn-ghost" name="yeni" value="1">Kaydet ve yeni ekle</button> <?php endif; ?><button class="btn btn-main">Kaydet</button></span></div>
  </form>
  <?php if ($r && $r['tur'] === 'urun' && $r['stok_takip']): ?>
  <div>
    <form method="post" class="kutu"><?= csrf_field() ?><input type="hidden" name="islem" value="sayim">
      <h3>🔢 Stok sayımı</h3>
      <div class="ic"><p class="muted" style="margin:0 0 12px">Sistemdeki stok: <b><?= miktar_fmt($r['stok']) ?> <?= e($r['birim']) ?></b>. Raftaki gerçek miktarı yazarsan fark otomatik düzeltilir.</p>
        <div class="fgrid" style="grid-template-columns:1fr"><label class="frow"><span>Sayılan miktar</span><input class="inp num" name="sayim" inputmode="decimal" required></label>
        <label class="frow"><span>Not</span><input class="inp" name="sayim_not" maxlength="200" placeholder="Örn: Yıl sonu sayımı"></label></div></div>
      <div class="alt"><span></span><button class="btn btn-main">Stoğu güncelle</button></div>
    </form>
    <div class="card"><h2>Stok hareketleri</h2>
      <?php if ($hareket): ?><div class="list"><?php foreach ($hareket as $h): $link = $h['servis_id'] ? 'servis-kayit.php?id=' . $h['servis_id'] : ($h['belge_id'] ? 'belge.php?id=' . $h['belge_id'] : ''); ?>
        <div class="li"><div class="kico <?= $h['miktar'] >= 0 ? 'gelir' : 'gider' ?>"><?= $h['miktar'] >= 0 ? '+' : '−' ?></div>
          <div class="grow"><b><?= $kaynakAd[$h['kaynak']] ?></b> <small class="muted">· <?= date('d.m.Y', strtotime($h['tarih'])) ?></small><br><small class="muted"><?= $link ? '<a class="link" href="' . $link . '">' . e((string)$h['aciklama']) . '</a>' : e((string)$h['aciklama']) ?></small></div>
          <b class="<?= $h['miktar'] >= 0 ? 'up' : 'down' ?>"><?= $h['miktar'] > 0 ? '+' : '' ?><?= miktar_fmt($h['miktar']) ?></b></div>
      <?php endforeach; ?></div><?php else: ?><p class="muted">Henüz hareket yok.</p><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php if ($r): ?><form method="post" class="card" style="display:flex;justify-content:space-between;align-items:center" onsubmit="return confirm('Ürün silinsin mi? Stok hareketleri de silinir.')"><?= csrf_field() ?><input type="hidden" name="islem" value="sil"><span class="muted">Ürünü tamamen silmek istersen (kullanmayacaksan pasif yapman yeterli):</span><button class="btn btn-red">Sil</button></form><?php endif; ?>
<datalist id="dl-kat"><?php foreach ($kategoriler as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?></datalist>
<script>
(function () {
  const f = document.getElementById('uform'), oku = s => { s = (s || '').replace(/[₺\s]/g, ''); if (s.includes(',')) s = s.replace(/\./g, '').replace(',', '.'); const n = parseFloat(s); return isNaN(n) ? 0 : n; };
  function g() {
    const sat = oku(f.satis_fiyat.value), k = parseInt(f.kdv.value, 10) || 0;
    document.getElementById('kdvli').textContent = (sat * (1 + k / 100)).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
    const urun = f.querySelector('[name=tur]:checked').value === 'urun';
    f.querySelectorAll('.urun-alan').forEach(x => x.style.display = urun ? '' : 'none');
  }
  f.addEventListener('input', g); f.addEventListener('change', g); g();
})();
</script>
<?php panel_bitir();
