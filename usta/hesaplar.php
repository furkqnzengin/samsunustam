<?php
// Kasa & bankalar: hesap bakiyeleri, hesap hareketleri, hesaplar arası virman
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
$u = aktif_usta();
$uid = (int)$u['id'];
varsayilan_hesap($uid);

if (is_post()) {
    csrf_check();
    $islem = post('islem');
    $hid = (int)post('id');
    if ($islem === 'virman') {
        $a = hesap_dogrula($uid, (int)post('kaynak')); $b = hesap_dogrula($uid, (int)post('hedef'));
        $t = para_oku(post('tutar'));
        $tarih = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('tarih')) ? post('tarih') : date('Y-m-d');
        if ($a === $b) flash('Farklı iki hesap seçin.', 'err');
        elseif ($t <= 0) flash('Tutarı yazın.', 'err');
        else {
            $not = mb_substr(post('aciklama') ?: 'Hesaplar arası transfer', 0, 200);
            q("INSERT INTO kasa (usta_id, tur, kategori, tutar, tarih, aciklama, hesap_id) VALUES (?, 'gider', ?, ?, ?, ?, ?)", [$uid, VIRMAN, $t, $tarih, $not, $a]);
            q("INSERT INTO kasa (usta_id, tur, kategori, tutar, tarih, aciklama, hesap_id) VALUES (?, 'gelir', ?, ?, ?, ?, ?)", [$uid, VIRMAN, $t, $tarih, $not, $b]);
            flash(para($t) . ' transfer edildi.');
        }
        redirect('usta/hesaplar.php');
    }
    if ($islem === 'sil' && $hid) {
        $kullanim = (int)val('SELECT COUNT(*) FROM kasa WHERE hesap_id = ?', [$hid]) + (int)val('SELECT COUNT(*) FROM servis_odemeleri WHERE hesap_id = ?', [$hid]);
        if ($kullanim) { q('UPDATE hesaplar SET aktif = 0 WHERE id = ? AND usta_id = ?', [$hid, $uid]); flash('Hesapta hareket olduğu için silinmedi, pasif yapıldı.', 'info'); }
        else { q('DELETE FROM hesaplar WHERE id = ? AND usta_id = ?', [$hid, $uid]); flash('Hesap silindi.', 'info'); }
        redirect('usta/hesaplar.php');
    }
    $ad = mb_substr(trim(post('ad')), 0, 80);
    $tur = isset(HESAP_TURLERI[post('tur')]) ? post('tur') : 'kasa';
    $iban = mb_substr(preg_replace('/\s+/', ' ', tr_upper(post('iban'))), 0, 40) ?: null;
    $acilis = para_oku(ltrim(trim(post('acilis')), '-')) * (str_starts_with(trim(post('acilis')), '-') ? -1 : 1);
    if (mb_strlen($ad) < 2) flash('Hesap adını yazın.', 'err');
    elseif ($hid) { q('UPDATE hesaplar SET ad = ?, tur = ?, iban = ?, acilis = ?, aktif = ? WHERE id = ? AND usta_id = ?', [$ad, $tur, $iban, $acilis, post('aktif') ? 1 : 0, $hid, $uid]); flash('Hesap güncellendi.'); }
    else { q('INSERT INTO hesaplar (usta_id, ad, tur, iban, acilis) VALUES (?,?,?,?,?)', [$uid, $ad, $tur, $iban, $acilis]); flash('Hesap eklendi.'); }
    redirect('usta/hesaplar.php');
}

$hesaplar = hesap_listesi($uid, false);
$aktif = array_values(array_filter($hesaplar, fn($h) => $h['aktif']));
$sec = (int)get('id');
$secili = null;
foreach ($hesaplar as $h) if ((int)$h['id'] === $sec) $secili = $h;
$duz = (int)get('duzenle');
$d = null;
foreach ($hesaplar as $h) if ((int)$h['id'] === $duz) $d = $h;
$toplam = array_sum(array_column($aktif, 'bakiye'));

$hareket = [];
if ($secili) {
    $hareket = rows("SELECT * FROM (SELECT k.tarih, k.id, k.tur, k.kategori, k.tutar, k.aciklama, k.musteri_id, k.belge_id, NULL servis_id FROM kasa k WHERE k.hesap_id = ?
        UNION ALL SELECT o.tarih, o.id, 'gelir', CONCAT('Servis #', s.no), o.tutar, s.musteri_ad, s.musteri_id, NULL, s.id FROM servis_odemeleri o JOIN servisler s ON s.id = o.servis_id WHERE o.hesap_id = ?) x ORDER BY tarih, id", [$sec, $sec]);
    $b = (float)$secili['acilis'];
    foreach ($hareket as &$r) { $b += $r['tur'] === 'gelir' ? (float)$r['tutar'] : -(float)$r['tutar']; $r['bakiye'] = $b; }
    unset($r);
    $hareket = array_reverse($hareket);
}

panel_basla('usta', 'hesaplar.php', $secili ? $secili['ad'] : 'Kasa & Bankalar', $secili ? 'Bakiye: <b>' . para($secili['bakiye']) . '</b>' : 'Toplam: <b>' . para($toplam) . '</b>');
?>
<?php if ($secili): ?>
<div class="card">
  <div class="filtre2"><a class="btn btn-ghost" href="hesaplar.php">← Tüm hesaplar</a><a class="btn btn-soft" href="?duzenle=<?= $secili['id'] ?>">Düzenle</a></div>
  <?php if ($hareket): ?><div class="scroll"><table class="tbl">
    <tr><th>Tarih</th><th>İşlem</th><th class="hide-m">Açıklama</th><th class="r">Giriş</th><th class="r">Çıkış</th><th class="r">Bakiye</th></tr>
    <?php foreach ($hareket as $r): $link = $r['servis_id'] ? 'servis-kayit.php?id=' . $r['servis_id'] : ($r['belge_id'] ? 'belge.php?id=' . $r['belge_id'] : ($r['musteri_id'] ? 'musteri.php?id=' . $r['musteri_id'] : '')); ?>
      <tr><td><small><?= date('d.m.Y', strtotime($r['tarih'])) ?></small></td><td><?= $link ? '<a class="link" href="' . $link . '">' . e($r['kategori']) . '</a>' : e($r['kategori']) ?></td><td class="hide-m"><small class="muted"><?= e((string)$r['aciklama']) ?></small></td>
        <td class="r up"><?= $r['tur'] === 'gelir' ? para($r['tutar']) : '' ?></td><td class="r down"><?= $r['tur'] === 'gider' ? para($r['tutar']) : '' ?></td><td class="r"><b><?= para($r['bakiye']) ?></b></td></tr>
    <?php endforeach; ?>
    <tr><td colspan="5"><small class="muted">Açılış bakiyesi</small></td><td class="r"><?= para($secili['acilis']) ?></td></tr>
  </table></div><?php else: ?><p class="muted">Bu hesapta hareket yok.</p><?php endif; ?>
</div>
<?php else: ?>
<div class="stats">
  <?php foreach ($aktif as $h): ?><a class="stat" href="?id=<?= $h['id'] ?>"><div class="ic"><?= HESAP_TURLERI[$h['tur']][1] ?></div><div><small><?= e($h['ad']) ?></small><b class="<?= $h['bakiye'] < 0 ? 'down' : '' ?>"><?= para($h['bakiye']) ?></b><?= $h['iban'] ? '<small>' . e($h['iban']) . '</small>' : '' ?></div></a><?php endforeach; ?>
</div>
<?php endif; ?>
<div class="row">
  <form method="post" class="kutu"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $d['id'] ?? '' ?>">
    <h3><?= $d ? 'Hesabı düzenle' : '+ Yeni kasa / banka hesabı' ?></h3>
    <div class="ic"><div class="fgrid" style="grid-template-columns:1fr">
      <label class="frow"><span>Hesap adı</span><input class="inp" name="ad" required maxlength="80" value="<?= e($d['ad'] ?? '') ?>" placeholder="Örn: Ziraat Bankası, Garanti POS"></label>
      <label class="frow"><span>Tür</span><select class="inp" name="tur"><?php foreach (HESAP_TURLERI as $k => [$ad, $ic]): ?><option value="<?= $k ?>" <?= ($d['tur'] ?? 'banka') === $k ? 'selected' : '' ?>><?= $ic ?> <?= $ad ?></option><?php endforeach; ?></select></label>
      <label class="frow"><span>IBAN</span><input class="inp" name="iban" maxlength="40" value="<?= e($d['iban'] ?? '') ?>" placeholder="TR.."></label>
      <label class="frow"><span>Açılış bakiyesi</span><input class="inp num" name="acilis" inputmode="decimal" value="<?= $d ? number_format((float)$d['acilis'], 2, ',', '') : '' ?>" placeholder="0,00"></label>
      <?php if ($d): ?><label class="frow"><span>Durum</span><span><label class="chk"><input type="checkbox" name="aktif" value="1" <?= $d['aktif'] ? 'checked' : '' ?>> Aktif</label></span></label><?php endif; ?>
    </div></div>
    <div class="alt"><?php if ($d): ?><a class="btn btn-ghost" href="hesaplar.php">Vazgeç</a><?php else: ?><span></span><?php endif; ?><button class="btn btn-main"><?= $d ? 'Kaydet' : 'Ekle' ?></button></div>
  </form>
  <?php if (count($aktif) > 1): ?><form method="post" class="kutu"><?= csrf_field() ?><input type="hidden" name="islem" value="virman">
    <h3>🔁 Hesaplar arası transfer (virman)</h3>
    <div class="ic"><div class="fgrid" style="grid-template-columns:1fr">
      <label class="frow"><span>Nereden</span><?= hesap_sec('kaynak', $aktif) ?></label>
      <label class="frow"><span>Nereye</span><?= hesap_sec('hedef', $aktif, (int)($aktif[1]['id'] ?? 0)) ?></label>
      <label class="frow"><span>Tutar</span><input class="inp num" name="tutar" inputmode="decimal" required placeholder="0,00"></label>
      <label class="frow"><span>Tarih</span><input class="inp" type="date" name="tarih" value="<?= date('Y-m-d') ?>"></label>
      <label class="frow"><span>Açıklama</span><input class="inp" name="aciklama" maxlength="200" placeholder="Örn: Kasadan bankaya yatırılan"></label>
    </div><small class="muted">Transferler gelir-gider hesabına girmez.</small></div>
    <div class="alt"><span></span><button class="btn btn-main">Transfer et</button></div>
  </form><?php endif; ?>
</div>
<?php if (!$secili): ?><div class="card"><h2>Tüm hesaplar</h2><div class="list"><?php foreach ($hesaplar as $h): ?>
  <div class="li" style="<?= $h['aktif'] ? '' : 'opacity:.55' ?>"><div class="av sm"><?= HESAP_TURLERI[$h['tur']][1] ?></div><div class="grow"><a class="link" href="?id=<?= $h['id'] ?>"><b><?= e($h['ad']) ?></b></a> <small class="muted">· <?= HESAP_TURLERI[$h['tur']][0] ?><?= $h['aktif'] ? '' : ' · pasif' ?></small></div>
    <b><?= para($h['bakiye']) ?></b><a class="btn btn-soft" href="?duzenle=<?= $h['id'] ?>">Düzenle</a>
    <form method="post" onsubmit="return confirm('Hesap silinsin mi? Hareketi varsa pasif yapılır.')"><?= csrf_field() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= $h['id'] ?>"><button class="kdel" title="Sil">✕</button></form></div>
<?php endforeach; ?></div></div><?php endif; ?>
<?php panel_bitir();
