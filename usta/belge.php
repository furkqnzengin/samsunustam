<?php
// Satış / alış / teklif belgesi: cari, kalemler (ürün seçimi + stok), ödemeler, yazdırma, tekliften satışa çevirme
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
require __DIR__ . '/../inc/kabul.php';
$u = aktif_usta();
$uid = (int)$u['id'];
$id = (int)get('id');
$b = $id ? row('SELECT * FROM belgeler WHERE id = ? AND usta_id = ?', [$id, $uid]) : null;
if ($id && !$b) { flash('Belge bulunamadı.', 'err'); redirect('usta/belgeler.php?tur=satis'); }
$tur = $b['tur'] ?? (isset(BELGE_TURLERI[get('tur')]) ? get('tur') : 'satis');
[$turAd, $turCogul, $turIkon] = BELGE_TURLERI[$tur];
$liste = 'usta/belgeler.php?tur=' . $tur;

/** Belgeye ödeme / tahsilat ekler (kasa hareketi olarak). */
function belge_odeme_ekle(array $b, int $uid, float $tutar, string $yontem, int $hesap, string $tarih, string $aciklama = ''): void
{
    $gelir = $b['tur'] === 'satis';
    q('INSERT INTO kasa (usta_id, tur, kategori, tutar, tarih, aciklama, hesap_id, musteri_id, belge_id, yontem) VALUES (?,?,?,?,?,?,?,?,?,?)', [
        $uid, $gelir ? 'gelir' : 'gider', $gelir ? 'Satış tahsilatı' : 'Malzeme / parça alımı', $tutar, $tarih,
        mb_substr($aciklama ?: BELGE_TURLERI[$b['tur']][0] . ' #' . $b['no'] . ($b['musteri_ad'] ? ' · ' . $b['musteri_ad'] : ''), 0, 200),
        hesap_dogrula($uid, $hesap), $b['musteri_id'], $b['id'], isset(ODEME_YONTEMLERI[$yontem]) ? $yontem : 'nakit',
    ]);
}

if (is_post()) {
    csrf_check();
    $islem = post('islem');
    if ($b && $islem === 'sil' && aktif_personel()) { flash('Belge silme yetkisi sadece işletme sahibindedir.', 'err'); redirect('usta/belge.php?id=' . $id); }
    if ($b && $islem === 'sil') {
        q('DELETE FROM kasa WHERE belge_id = ? AND usta_id = ?', [$id, $uid]);
        q('DELETE FROM stok_hareketleri WHERE belge_id = ?', [$id]);
        q('DELETE FROM belgeler WHERE id = ?', [$id]);
        flash($turAd . ' #' . $b['no'] . ' silindi.', 'info');
        redirect($liste);
    }
    if ($b && $islem === 'odeme_sil') {
        q('DELETE FROM kasa WHERE id = ? AND belge_id = ? AND usta_id = ?', [(int)post('kid'), $id, $uid]);
        flash('Ödeme silindi.', 'info');
        redirect('usta/belge.php?id=' . $id . '#odeme');
    }
    if ($b && $tur === 'teklif' && $islem === 'satisa_cevir') {
        $yeni = belge_sonraki_no($uid, 'satis');
        q("INSERT INTO belgeler (usta_id, tur, no, musteri_id, musteri_ad, tarih, iskonto, aciklama, kaynak_id) VALUES (?, 'satis', ?, ?, ?, CURDATE(), ?, ?, ?)",
            [$uid, $yeni, $b['musteri_id'], $b['musteri_ad'], $b['iskonto'], $b['aciklama'], $id]);
        $sid = (int)db()->lastInsertId();
        kalemleri_kaydet($sid, rows('SELECT tur, aciklama, adet, birim_fiyat, birim, kdv, urun_id FROM belge_kalemleri WHERE belge_id = ? ORDER BY sira, id', [$id]), 'belge_kalemleri');
        q("UPDATE belgeler SET durum = 'donustu' WHERE id = ?", [$id]);
        flash('Teklif #' . $b['no'] . ' satışa çevrildi: Satış #' . $yeni . '. Stok düşüldü.');
        redirect('usta/belge.php?id=' . $sid);
    }
    // Kaydet
    $m = cari_dogrula($uid, (int)post('musteri_id'));
    $tarih = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('tarih')) ? post('tarih') : date('Y-m-d');
    $vade = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('vade')) ? post('vade') : null;
    $durum = $tur === 'teklif' ? (isset(TEKLIF_DURUMLARI[post('durum')]) ? post('durum') : 'bekliyor') : null;
    $musteriAd = $m ? ($m['unvan'] ?: $m['ad_soyad']) : (mb_substr(post('musteri_ad'), 0, 150) ?: null);
    $kalemler = kalemleri_oku();
    if (!$kalemler) { flash('En az bir satır (ürün ya da hizmet) ekleyin.', 'err'); redirect($b ? 'usta/belge.php?id=' . $id : 'usta/belge.php?tur=' . $tur); }
    $v = [$m['id'] ?? null, $musteriAd, $tarih, $vade, mb_substr(post('belge_no'), 0, 40) ?: null, $durum, para_oku(post('iskonto')), mb_substr(post('aciklama'), 0, 2000) ?: null];
    if ($b) {
        q('UPDATE belgeler SET musteri_id=?, musteri_ad=?, tarih=?, vade=?, belge_no=?, durum=?, iskonto=?, aciklama=? WHERE id = ?', [...$v, $id]);
        q('UPDATE kasa SET musteri_id = ? WHERE belge_id = ?', [$m['id'] ?? null, $id]);
    } else {
        q('INSERT INTO belgeler (musteri_id, musteri_ad, tarih, vade, belge_no, durum, iskonto, aciklama, usta_id, tur, no, token) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [...$v, $uid, $tur, belge_sonraki_no($uid, $tur), bin2hex(random_bytes(12))]);
        $id = (int)db()->lastInsertId();
    }
    kalemleri_kaydet($id, $kalemler, 'belge_kalemleri');
    $b = row('SELECT * FROM belgeler WHERE id = ?', [$id]);
    $odenen = (float)val('SELECT COALESCE(SUM(tutar),0) FROM kasa WHERE belge_id = ?', [$id]);
    $toplam = belge_hesap($b, rows('SELECT * FROM belge_kalemleri WHERE belge_id = ?', [$id]), [])['toplam'];
    if ($tur !== 'teklif' && post('pesin') && $toplam - $odenen > 0.009) {
        belge_odeme_ekle($b, $uid, round($toplam - $odenen, 2), post('p_yontem'), (int)post('p_hesap'), $tarih);
        flash($turAd . ' kaydedildi, ' . para($toplam - $odenen) . ($tur === 'alis' ? ' ödeme' : ' tahsilat') . ' işlendi.');
    } elseif (post('odeme_ekle') && $tur !== 'teklif') {
        $t = para_oku(post('o_tutar'));
        if ($t > 0) { belge_odeme_ekle($b, $uid, $t, post('o_yontem'), (int)post('o_hesap'), preg_match('/^\d{4}-\d{2}-\d{2}$/', post('o_tarih')) ? post('o_tarih') : date('Y-m-d'), post('o_aciklama')); flash(para($t) . ($tur === 'alis' ? ' ödeme eklendi.' : ' tahsilat eklendi.')); }
        else flash('Tutar yazın.', 'err');
    } else flash($turAd . ' #' . $b['no'] . ' kaydedildi.');
    redirect('usta/belge.php?id=' . $id . (post('odeme_ekle') ? '#odeme' : ''));
}

$kalemler = $b ? rows('SELECT * FROM belge_kalemleri WHERE belge_id = ? ORDER BY sira, id', [$id]) : [];
$odemeler = $b ? rows('SELECT k.*, h.ad AS hesap_ad FROM kasa k LEFT JOIN hesaplar h ON h.id = k.hesap_id WHERE k.belge_id = ? ORDER BY k.tarih, k.id', [$id]) : [];
$h = $b ? belge_hesap($b, $kalemler, $odemeler) : ['toplam' => 0, 'odenen' => 0, 'kalan' => 0];
$m = $b && $b['musteri_id'] ? row('SELECT * FROM musteriler WHERE id = ?', [$b['musteri_id']]) : (get('m') ? cari_dogrula($uid, (int)get('m')) : null);
$hesaplar = hesap_listesi($uid);
$fmt = fn($n) => number_format((float)$n, 2, ',', '.');
$kdvVars = (int)($u['kdv_varsayilan'] ?: 20);
$baslikMetin = ['satis' => 'SATIŞ BELGESİ', 'alis' => 'ALIŞ BELGESİ', 'teklif' => 'FİYAT TEKLİFİ'][$tur];

// Yazdırılabilir görünüm
if ($b && get('g') === 'yazdir') {
    panel_basla('usta', 'belgeler.php?tur=' . $tur, $turAd . ' #' . $b['no'], e((string)$b['musteri_ad']));
    $eposta = (string)val('SELECT eposta FROM kullanicilar WHERE id = ?', [$u['kullanici_id']]);
    ?>
  <div class="yazdir-gizle" style="display:flex;justify-content:space-between;gap:8px;margin-bottom:14px;flex-wrap:wrap">
    <a class="btn btn-ghost" href="belge.php?id=<?= $id ?>">← Düzenle</a>
    <span><?php if ($m && $m['telefon']): ?><a class="btn btn-soft" target="_blank" rel="noopener" href="<?= e(wa_link($m['telefon'], "Merhaba {$b['musteri_ad']}, " . ($tur === 'teklif' ? "istediğiniz fiyat teklifimiz" : "#{$b['no']} numaralı " . tr_lower($turAd) . " belgeniz") . ": Genel toplam " . para($h['toplam']) . ($tur === 'teklif' && $b['vade'] ? " (geçerlilik: " . date('d.m.Y', strtotime($b['vade'])) . ")" : '') . ". PDF'i ekte gönderiyorum.\n" . ($u['firma_unvan'] ?: $u['ad_soyad']))) ?>">💬 WhatsApp</a> <?php endif; ?>
      <button class="btn btn-main" onclick="window.print()">🖨️ Yazdır / PDF</button></span>
  </div>
  <div class="belge adimgovde">
    <div class="belgebas"><div><h2 style="text-align:left"><?= $baslikMetin ?></h2><div class="muted" style="margin-top:6px">No: <b>#<?= (int)$b['no'] ?></b><?= $b['belge_no'] ? ' · Belge no: ' . e($b['belge_no']) : '' ?><br>Tarih: <b><?= date('d.m.Y', strtotime($b['tarih'])) ?></b>
      <?= $b['vade'] ? '<br>' . ($tur === 'teklif' ? 'Geçerlilik' : 'Vade') . ': <b>' . date('d.m.Y', strtotime($b['vade'])) . '</b>' : '' ?></div></div>
      <div></div>
      <div class="firma"><?= $u['firma_logo'] ? '<img src="' . e(upload_url($u['firma_logo'])) . '" alt="">' : '' ?><b><?= e($u['firma_unvan'] ?: $u['ad_soyad']) ?></b><?= e($u['meslek']) ?><br>📞 <?= e(tel_goster($u['telefon'])) ?><?= $eposta ? '<br>' . e($eposta) : '' ?><?= $u['adres'] ? '<br>' . e($u['adres']) : '' ?><?= $u['vergi_no'] ? '<br>' . e(trim($u['vergi_dairesi'] . ' V.D. · ' . $u['vergi_no'], ' ·')) : '' ?></div></div>
    <div class="kutu"><h3>👤 <?= $tur === 'alis' ? 'Tedarikçi' : 'Müşteri' ?></h3><div class="ic"><div class="dl2">
      <div><span><?= ($m['tip'] ?? '') === 'kurumsal' ? 'Ünvan' : 'Ad soyad' ?></span><b><?= e((string)$b['musteri_ad'] ?: '—') ?></b></div>
      <?= !empty($m['telefon']) ? '<div><span>Telefon</span><b>' . e(tel_goster($m['telefon'])) . '</b></div>' : '' ?>
      <?= !empty($m['tc_vkn']) ? '<div><span>TC / Vergi no</span><b>' . e(trim(($m['vergi_dairesi'] ? $m['vergi_dairesi'] . ' V.D. · ' : '') . $m['tc_vkn'])) . '</b></div>' : '' ?>
      <?= !empty($m['adres']) ? '<div><span>Adres</span><b>' . e(trim($m['adres'] . ' ' . $m['sehir'])) . '</b></div>' : '' ?>
    </div></div></div>
    <div class="kutu"><h3>🧾 Ürün ve Hizmetler</h3><div class="ic"><?= belge_kalemler(['kdv' => 0, 'iskonto' => $b['iskonto']], $kalemler, $odemeler, $tur !== 'teklif') ?></div></div>
    <?php if ($b['aciklama']): ?><div class="kutu"><h3>💬 Açıklama</h3><div class="ic metin"><?= e($b['aciklama']) ?></div></div><?php endif; ?>
    <?php if ($tur === 'teklif'): ?><div class="kutu"><div class="ic metin">Bu teklif <?= $b['vade'] ? date('d.m.Y', strtotime($b['vade'])) . ' tarihine kadar' : '15 gün' ?> geçerlidir. Fiyatlara KDV dahildir (genel toplam). <?= e((string)$u['rapor_notu']) ?></div></div><?php endif; ?>
  </div>
<?php panel_bitir(); exit; }

panel_basla('usta', 'belgeler.php?tur=' . $tur, $b ? $turAd . ' #' . $b['no'] : 'Yeni ' . tr_lower($turAd), $b ? belge_durum_pill($b, $h['kalan']) . ($b['kaynak_id'] ? ' · <a class="link" href="belge.php?id=' . (int)$b['kaynak_id'] . '">Kaynak teklif</a>' : '') : '');
?>
<form method="post" class="adimgovde" id="sform" data-fiyat="<?= $tur === 'alis' ? 'alis' : 'satis' ?>" style="padding-top:20px"><?= csrf_field() ?>
  <?php if ($b): ?><div class="yazdir-gizle" style="display:flex;justify-content:flex-end;gap:8px;margin-bottom:14px;flex-wrap:wrap">
    <a class="btn btn-ghost" href="belge.php?id=<?= $id ?>&g=yazdir">🖨️ Yazdır / PDF</a>
    <?php if ($tur === 'teklif' && $b['durum'] !== 'donustu'): ?><button class="btn btn-soft" name="islem" value="satisa_cevir" formnovalidate onclick="return confirm('Teklif satışa çevrilsin mi? Kaydedilmemiş değişiklikler alınmaz.')">🧾 Satışa çevir</button><?php endif; ?>
  </div><?php endif; ?>
  <div class="kutu">
    <h3><?= $turIkon ?> <?= $turAd ?> Bilgileri</h3>
    <div class="ic"><div class="fgrid">
      <div class="frow wide"><span><?= $tur === 'alis' ? 'Tedarikçi' : 'Müşteri' ?></span><span><?= cari_sec($m, $tur === 'alis' ? 'Tedarikçi' : 'Müşteri') ?>
        <small class="muted" style="font-weight:400">Listede yoksa <a class="link" href="musteri.php?<?= $tur === 'alis' ? 'cari=tedarikci&' : '' ?>" target="_blank">yeni kart aç</a>. Cari seçilmezse bakiye takibi yapılmaz<?= $tur === 'satis' ? ' (perakende satış)' : '' ?>.</small></span></div>
      <?php if (!$m && $b && $b['musteri_ad']): ?><label class="frow"><span>Kayıtsız ad</span><input class="inp" name="musteri_ad" value="<?= e($b['musteri_ad']) ?>"></label><?php endif; ?>
      <label class="frow"><span>Tarih</span><input class="inp" type="date" name="tarih" value="<?= e($b['tarih'] ?? date('Y-m-d')) ?>"></label>
      <label class="frow"><span><?= $tur === 'teklif' ? 'Geçerlilik tarihi' : 'Vade tarihi' ?></span><input class="inp" type="date" name="vade" value="<?= e($b['vade'] ?? ($tur === 'teklif' ? date('Y-m-d', strtotime('+15 day')) : '')) ?>"></label>
      <?php if ($tur !== 'teklif'): ?><label class="frow"><span><?= $tur === 'alis' ? 'Fatura / irsaliye no' : 'Fatura / fiş no' ?></span><input class="inp" name="belge_no" maxlength="40" value="<?= e((string)($b['belge_no'] ?? '')) ?>"></label>
      <?php else: ?><label class="frow"><span>Teklif durumu</span><select class="inp" name="durum"><?php foreach (TEKLIF_DURUMLARI as $k => [$ad]): ?><option value="<?= $k ?>" <?= ($b['durum'] ?? 'bekliyor') === $k ? 'selected' : '' ?>><?= $ad ?></option><?php endforeach; ?></select></label><?php endif; ?>
      <label class="frow wide"><span>Açıklama</span><textarea class="inp" name="aciklama" rows="2" placeholder="<?= $tur === 'teklif' ? 'Örn: Fiyatlara montaj dahildir.' : '' ?>"><?= e((string)($b['aciklama'] ?? '')) ?></textarea></label>
    </div></div>
  </div>
  <div class="kutu">
    <h3>🧾 Ürün ve Hizmetler <small><?= $tur === 'alis' ? 'Alış fiyatları; stok artar' : ($tur === 'satis' ? 'Stok düşer' : 'Stoğu etkilemez') ?></small></h3>
    <div class="ic"><?= kalem_editoru($kalemler, ['hizli' => []], $kdvVars, 0, (float)($b['iskonto'] ?? 0)) ?></div>
    <?php if ($tur !== 'teklif' && (!$b || $h['kalan'] > 0.009)): ?><div class="ic" style="border-top:1px dashed var(--line)">
      <label class="chk"><input type="checkbox" name="pesin" value="1" id="pesin"> <?= $tur === 'alis' ? 'Kalan tutarın tamamı ödendi' : 'Kalan tutarın tamamı tahsil edildi' ?> (peşin)</label>
      <span id="pesinalan" style="display:none;gap:8px;margin-left:10px;vertical-align:middle"><select class="inp" name="p_yontem"><?php foreach (ODEME_YONTEMLERI as $k => $ad): ?><option value="<?= $k ?>"><?= $ad ?></option><?php endforeach; ?></select><?= hesap_sec('p_hesap', $hesaplar) ?></span>
    </div><?= hesap_yontem_js('p_yontem', 'p_hesap') ?><?php endif; ?>
    <div class="alt"><a class="btn btn-ghost" href="belgeler.php?tur=<?= $tur ?>">← <?= $turCogul ?></a><button class="btn btn-main">Kaydet</button></div>
  </div>
</form>
<?php if ($b && $tur !== 'teklif'): ?>
<div class="row">
  <div class="card" id="odeme"><h2><?= $tur === 'alis' ? '💸 Ödemeler' : '💵 Tahsilatlar' ?></h2>
    <div class="odeme-ozet" style="margin:10px 0"><span>Toplam <b><?= para($h['toplam']) ?></b></span><span><?= $tur === 'alis' ? 'Ödenen' : 'Alınan' ?> <b><?= para($h['odenen']) ?></b></span><span>Kalan <b class="<?= $h['kalan'] > 0.009 ? 'down' : 'up' ?>"><?= para(max(0, $h['kalan'])) ?></b></span></div>
    <?php foreach ($odemeler as $o): ?><div class="li"><div class="grow"><b><?= para($o['tutar']) ?></b> <small class="muted">· <?= ODEME_YONTEMLERI[$o['yontem']] ?? '' ?> · <?= e((string)$o['hesap_ad']) ?> · <?= date('d.m.Y', strtotime($o['tarih'])) ?></small></div>
      <form method="post" onsubmit="return confirm('Ödeme silinsin mi?')"><?= csrf_field() ?><input type="hidden" name="islem" value="odeme_sil"><input type="hidden" name="kid" value="<?= $o['id'] ?>"><button class="btn btn-red">Sil</button></form></div><?php endforeach; ?>
    <div class="form" style="margin-top:12px">
      <label>Tutar (₺)<input class="inp num" form="sform" name="o_tutar" inputmode="decimal" value="<?= $h['kalan'] > 0.009 ? $fmt($h['kalan']) : '' ?>"></label>
      <label>Ödeme şekli<select class="inp" form="sform" name="o_yontem"><?php foreach (ODEME_YONTEMLERI as $k => $ad): ?><option value="<?= $k ?>"><?= $ad ?></option><?php endforeach; ?></select></label>
      <label>Kasa / banka<?= hesap_sec('o_hesap', $hesaplar, null, 'sform') ?></label>
      <label>Tarih<input class="inp" type="date" form="sform" name="o_tarih" value="<?= date('Y-m-d') ?>"></label>
    </div><?= hesap_yontem_js('o_yontem', 'o_hesap') ?>
    <button class="btn btn-main" form="sform" name="odeme_ekle" value="1" style="margin-top:10px">+ <?= $tur === 'alis' ? 'Ödeme ekle' : 'Tahsilat ekle' ?></button>
  </div>
  <?php if ($m): ?><div class="card"><h2>👤 <?= e($m['unvan'] ?: $m['ad_soyad']) ?></h2><p>Cari bakiye: <?= bakiye_goster(musteri_bakiye((int)$m['id'])) ?></p><a class="btn btn-soft" href="musteri.php?id=<?= $m['id'] ?>#ekstre">Hesap ekstresi →</a></div><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($b): ?><form method="post" class="card" style="display:flex;justify-content:space-between;align-items:center" onsubmit="return confirm('Belge silinsin mi? Ödemeleri ve stok etkisi de silinir.')"><?= csrf_field() ?><input type="hidden" name="islem" value="sil"><span class="muted">Belgeyi tamamen silmek istersen:</span><button class="btn btn-red">Sil</button></form><?php endif; ?>
<?= kalem_js() ?>
<script>(function(){const c=document.getElementById('pesin'),a=document.getElementById('pesinalan');if(c)c.addEventListener('change',()=>a.style.display=c.checked?'inline-flex':'none');})();</script>
<?php panel_bitir();
