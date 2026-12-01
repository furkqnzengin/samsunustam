<?php
// Randevular: bugün / yarın / bu hafta / gelecek hafta; servise alma, WhatsApp hatırlatma
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
require __DIR__ . '/../inc/kabul.php';
$u = aktif_usta();
$uid = (int)$u['id'];
$tanim = sektorler()[usta_sektor($u)];
$anahtarAlan = current(array_filter($tanim['alanlar'], fn($a) => !empty($a[5]))) ?: null;

if (is_post()) {
    csrf_check();
    $rid = (int)post('id');
    $r = $rid ? row('SELECT * FROM randevular WHERE id = ? AND usta_id = ?', [$rid, $uid]) : null;
    $islem = post('islem');
    if ($r && $islem === 'sil') { q('DELETE FROM randevular WHERE id = ?', [$rid]); flash('Randevu silindi.', 'info'); redirect('usta/randevular.php'); }
    if ($r && isset(RANDEVU_DURUMLARI[$islem])) { q('UPDATE randevular SET durum = ? WHERE id = ?', [$islem, $rid]); flash('Randevu: ' . RANDEVU_DURUMLARI[$islem][0]); redirect('usta/randevular.php?' . http_build_query(['g' => get('g', 'bugun')])); }
    if ($r && $islem === 'servis') {
        q("UPDATE randevular SET durum = 'geldi' WHERE id = ?", [$rid]);
        $kart = $r['kart_id'] ? row('SELECT * FROM kartlar WHERE id = ? AND usta_id = ?', [$r['kart_id'], $uid]) : null;
        if (!$kart && $r['plaka']) $kart = row('SELECT * FROM kartlar WHERE usta_id = ? AND anahtar = ? ORDER BY id DESC LIMIT 1', [$uid, anahtar_norm($r['plaka'])]);
        $_SESSION['kabul'] = ['kart_id' => $kart ? (int)$kart['id'] : null, 'musteri_id' => $r['musteri_id'] ? (int)$r['musteri_id'] : ($kart['musteri_id'] ?? null)];
        redirect(!$kart && $r['plaka'] ? 'usta/kabul-kart.php?ara=' . urlencode($r['plaka']) : 'usta/kabul-kart.php');
    }
    // Kaydet
    $m = cari_dogrula($uid, (int)post('musteri_id'));
    $ad = $m ? ($m['unvan'] ?: $m['ad_soyad']) : mb_substr(trim(post('ad')), 0, 100);
    $tel = $m && $m['telefon'] ? $m['telefon'] : (post('telefon') !== '' ? tel_temizle(post('telefon')) : null);
    $tarih = post('tarih') . ' ' . (preg_match('/^\d{2}:\d{2}$/', post('saat')) ? post('saat') : '09:00') . ':00';
    $plaka = mb_substr(tr_upper(trim(post('plaka'))), 0, 40) ?: null;
    $kartId = $plaka ? (int)val('SELECT id FROM kartlar WHERE usta_id = ? AND anahtar = ? ORDER BY id DESC LIMIT 1', [$uid, anahtar_norm($plaka)]) ?: null : null;
    if (mb_strlen($ad) < 2) flash('Müşteri seçin ya da adını yazın.', 'err');
    elseif (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:00$/', $tarih)) flash('Tarih ve saat seçin.', 'err');
    elseif ($tel && !tel_gecerli($tel)) flash('Telefon numarası geçersiz.', 'err');
    else {
        $v = [$m['id'] ?? null, $kartId, $ad, $tel, mb_substr(post('konu'), 0, 200) ?: null, $plaka, $tarih, max(15, min(600, (int)post('sure_dk') ?: 60)), mb_substr(post('personel'), 0, 100) ?: null, mb_substr(post('notlar'), 0, 500) ?: null];
        if ($r) q('UPDATE randevular SET musteri_id=?, kart_id=?, ad=?, telefon=?, konu=?, plaka=?, tarih=?, sure_dk=?, personel=?, notlar=? WHERE id = ?', [...$v, $rid]);
        else { q('INSERT INTO randevular (musteri_id, kart_id, ad, telefon, konu, plaka, tarih, sure_dk, personel, notlar, usta_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [...$v, $uid]); $rid = (int)db()->lastInsertId(); }
        $cakisma = (int)val("SELECT COUNT(*) FROM randevular WHERE usta_id = ? AND durum = 'bekliyor' AND id <> ? AND tarih < ? + INTERVAL ? MINUTE AND tarih + INTERVAL sure_dk MINUTE > ?" . ($v[8] ? ' AND (personel = ? OR personel IS NULL)' : ''),
            array_merge([$uid, $rid, $tarih, $v[7], $tarih], $v[8] ? [$v[8]] : []));
        flash(($r ? 'Randevu güncellendi.' : 'Randevu eklendi: ' . date('d.m.Y H:i', strtotime($tarih))) . ($cakisma ? " Dikkat: aynı saatte $cakisma randevu daha var." : ''), $cakisma ? 'info' : 'ok');
        redirect('usta/randevular.php?g=' . (substr($tarih, 0, 10) === date('Y-m-d') ? 'bugun' : 'tumu'));
    }
    redirect('usta/randevular.php');
}

$g = get('g', 'bugun');
$pzt = strtotime('monday this week');
[$t0, $t1] = match ($g) {
    'yarin' => [date('Y-m-d', strtotime('+1 day')), date('Y-m-d', strtotime('+1 day'))],
    'hafta' => [date('Y-m-d', $pzt), date('Y-m-d', strtotime('+6 day', $pzt))],
    'gelecek' => [date('Y-m-d', strtotime('+7 day', $pzt)), date('Y-m-d', strtotime('+13 day', $pzt))],
    'tumu' => [date('Y-m-d'), null],
    'gecmis' => [null, date('Y-m-d', strtotime('-1 day'))],
    default => [date('Y-m-d'), date('Y-m-d')],
};
$where = ['usta_id = ?']; $params = [$uid];
if ($t0) { $where[] = 'DATE(tarih) >= ?'; $params[] = $t0; }
if ($t1) { $where[] = 'DATE(tarih) <= ?'; $params[] = $t1; }
$liste = rows('SELECT * FROM randevular WHERE ' . implode(' AND ', $where) . ' ORDER BY tarih ' . ($g === 'gecmis' ? 'DESC' : 'ASC') . ' LIMIT 500', $params);
$gunler = [];
foreach ($liste as $r) $gunler[substr($r['tarih'], 0, 10)][] = $r;
$say = [];
foreach (['bugun' => [date('Y-m-d'), date('Y-m-d')], 'yarin' => [date('Y-m-d', strtotime('+1 day')), date('Y-m-d', strtotime('+1 day'))], 'hafta' => [date('Y-m-d', $pzt), date('Y-m-d', strtotime('+6 day', $pzt))], 'gelecek' => [date('Y-m-d', strtotime('+7 day', $pzt)), date('Y-m-d', strtotime('+13 day', $pzt))]] as $k => [$a, $b])
    $say[$k] = (int)val("SELECT COUNT(*) FROM randevular WHERE usta_id = ? AND durum = 'bekliyor' AND DATE(tarih) BETWEEN ? AND ?", [$uid, $a, $b]);
$duz = (int)get('duzenle');
$d = $duz ? row('SELECT * FROM randevular WHERE id = ? AND usta_id = ?', [$duz, $uid]) : null;
$dm = $d && $d['musteri_id'] ? row('SELECT * FROM musteriler WHERE id = ?', [$d['musteri_id']]) : (get('m') ? cari_dogrula($uid, (int)get('m')) : null);
$gunAd = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
$ayAd = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
$gunBaslik = function (string $t) use ($gunAd, $ayAd) { $ts = strtotime($t); $ek = $t === date('Y-m-d') ? ' · Bugün' : ($t === date('Y-m-d', strtotime('+1 day')) ? ' · Yarın' : ''); return (int)date('j', $ts) . ' ' . $ayAd[(int)date('n', $ts)] . ' ' . $gunAd[(int)date('w', $ts)] . $ek; };
$firma = $u['firma_unvan'] ?: $u['ad_soyad'];

panel_basla('usta', 'randevular.php', 'Randevular', count($liste) . ' randevu');
?>
<div class="durumlar">
  <?php foreach (['bugun' => 'Bugün', 'yarin' => 'Yarın', 'hafta' => 'Bu hafta', 'gelecek' => 'Gelecek hafta', 'tumu' => 'Tüm yaklaşanlar', 'gecmis' => 'Geçmiş'] as $k => $ad): ?>
    <a class="<?= $g === $k ? 'on' : '' ?>" href="?g=<?= $k ?>"><?= $ad ?><?= isset($say[$k]) ? ' <b>' . $say[$k] . '</b>' : '' ?></a>
  <?php endforeach; ?>
</div>
<div class="row" style="grid-template-columns:minmax(0,1.6fr) minmax(0,1fr)">
  <div class="card">
    <?php if ($gunler): foreach ($gunler as $gun => $rs): ?>
      <h3 class="gunbaslik"><?= e($gunBaslik($gun)) ?> <small class="muted"><?= count($rs) ?> randevu</small></h3>
      <div class="list"><?php foreach ($rs as $r): $bek = $r['durum'] === 'bekliyor'; ?>
        <div class="li randevu <?= $bek ? '' : 'soluk' ?>"><div class="saat"><?= date('H:i', strtotime($r['tarih'])) ?><small><?= (int)$r['sure_dk'] ?> dk</small></div>
          <div class="grow"><b><?= e($r['ad']) ?></b> <?= $r['plaka'] ? plaka_rozet($r['plaka'], 'k') : '' ?> <span class="pill <?= RANDEVU_DURUMLARI[$r['durum']][1] ?>"><?= RANDEVU_DURUMLARI[$r['durum']][0] ?></span><br>
            <small class="muted"><?= e(trim(($r['konu'] ?: '') . ($r['personel'] ? ' · 🔧 ' . $r['personel'] : '') . ($r['telefon'] ? ' · ' . tel_goster($r['telefon']) : ''), ' ·')) ?></small><?= $r['notlar'] ? '<br><small class="muted">📝 ' . e($r['notlar']) . '</small>' : '' ?></div>
          <div class="acts">
            <?php if ($bek): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-main" name="islem" value="servis" title="Servis kabulünü başlat">➕ Servise al</button></form><?php endif; ?>
            <?php if ($r['telefon'] && $bek): ?><a class="btn btn-soft" target="_blank" rel="noopener" title="WhatsApp ile hatırlat" href="<?= e(wa_link($r['telefon'], "Merhaba {$r['ad']}, " . date('d.m.Y', strtotime($r['tarih'])) . ' ' . ($gunAd[(int)date('w', strtotime($r['tarih']))]) . ' saat ' . date('H:i', strtotime($r['tarih'])) . " randevunuzu hatırlatırız." . ($r['plaka'] ? " ({$r['plaka']})" : '') . "\n$firma" . ($u['adres'] ? "\n📍 {$u['adres']}" : ''))) ?>">💬</a><?php endif; ?>
            <details class="menu3"><summary class="btn btn-ghost">⋯</summary><div>
              <a href="?g=<?= e($g) ?>&duzenle=<?= $r['id'] ?>">✏️ Düzenle</a>
              <?php foreach (['geldi' => '✓ Geldi', 'gelmedi' => '✕ Gelmedi', 'iptal' => '⊘ İptal', 'bekliyor' => '↺ Bekleniyor'] as $k => $ad): if ($k === $r['durum']) continue; ?>
                <form method="post" action="?g=<?= e($g) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button name="islem" value="<?= $k ?>"><?= $ad ?></button></form><?php endforeach; ?>
              <form method="post" onsubmit="return confirm('Randevu silinsin mi?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button name="islem" value="sil" class="down">🗑 Sil</button></form>
            </div></details>
          </div></div>
      <?php endforeach; ?></div>
    <?php endforeach; else: ?><div class="emptybox"><div style="font-size:40px">📅</div><p>Bu aralıkta randevu yok.</p></div><?php endif; ?>
  </div>
  <form method="post" class="kutu" id="rform"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $d['id'] ?? '' ?>">
    <h3><?= $d ? '✏️ Randevuyu düzenle' : '📅 Yeni randevu' ?></h3>
    <div class="ic"><div class="fgrid" style="grid-template-columns:1fr">
      <div class="frow"><span>Kayıtlı müşteri</span><span><?= cari_sec($dm, 'Müşteri') ?></span></div>
      <label class="frow yenimus"><span>ya da ad soyad</span><input class="inp" name="ad" maxlength="100" value="<?= e(!$dm ? ($d['ad'] ?? '') : '') ?>"></label>
      <label class="frow yenimus"><span>Telefon</span><input class="inp" name="telefon" type="tel" value="<?= e(!$dm && !empty($d['telefon']) ? tel_goster($d['telefon']) : '') ?>" placeholder="05xx xxx xx xx"></label>
      <?php if ($anahtarAlan): ?><label class="frow"><span><?= e($anahtarAlan[1]) ?></span><input class="inp upper" name="plaka" maxlength="40" value="<?= e((string)($d['plaka'] ?? '')) ?>"></label><?php endif; ?>
      <label class="frow"><span>Konu</span><input class="inp" name="konu" maxlength="200" list="dl-konu" value="<?= e((string)($d['konu'] ?? '')) ?>" placeholder="Örn: Periyodik bakım"></label>
      <label class="frow"><span>Tarih</span><input class="inp" type="date" name="tarih" required value="<?= e($d ? substr($d['tarih'], 0, 10) : ($g === 'yarin' ? date('Y-m-d', strtotime('+1 day')) : date('Y-m-d'))) ?>"></label>
      <label class="frow"><span>Saat</span><input class="inp" type="time" name="saat" required step="900" value="<?= e($d ? substr($d['tarih'], 11, 5) : '10:00') ?>"></label>
      <label class="frow"><span>Süre</span><select class="inp" name="sure_dk"><?php foreach ([15 => '15 dk', 30 => '30 dk', 60 => '1 saat', 90 => '1,5 saat', 120 => '2 saat', 180 => '3 saat', 240 => '4 saat', 480 => 'Tam gün'] as $k => $ad): ?><option value="<?= $k ?>" <?= (int)($d['sure_dk'] ?? 60) === $k ? 'selected' : '' ?>><?= $ad ?></option><?php endforeach; ?></select></label>
      <label class="frow"><span>Personel</span><?= personel_sec('personel', $u, 'teknisyen', $d['personel'] ?? null) ?></label>
      <label class="frow"><span>Not</span><input class="inp" name="notlar" maxlength="500" value="<?= e((string)($d['notlar'] ?? '')) ?>"></label>
    </div></div>
    <div class="alt"><?php if ($d): ?><a class="btn btn-ghost" href="randevular.php?g=<?= e($g) ?>">Vazgeç</a><?php else: ?><span></span><?php endif; ?><button class="btn btn-main"><?= $d ? 'Kaydet' : 'Randevu ekle' ?></button></div>
  </form>
</div>
<datalist id="dl-konu"><?php foreach (array_slice(array_column($tanim['hizli'], 1), 0, 12) as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?></datalist>
<script>
(function () {
  const f = document.getElementById('rform'), h = f.querySelector('[name=musteri_id]'), y = f.querySelectorAll('.yenimus');
  const g = () => y.forEach(x => x.style.display = h.value ? 'none' : '');
  f.addEventListener('cariSecildi', g); f.querySelector('[data-ara]').addEventListener('input', () => setTimeout(g, 0)); g();
})();
</script>
<?php panel_bitir();
