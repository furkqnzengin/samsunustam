<?php
// Eski verileri yükle: başka programdan alınan Excel / CSV ile müşteri, araç, bakiye ve ürün/stok aktarımı
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
require __DIR__ . '/../inc/kabul.php';
require __DIR__ . '/../inc/aktar.php';
$u = aktif_usta();
$uid = (int)$u['id'];
$sektor = usta_sektor($u);

// Örnek şablonlar
if (get('sablon') === 'cari') csv_gonder('musteri-arac-sablonu.csv',
    ['Ad Soyad', 'Ünvan', 'Telefon', 'E-posta', 'TC / Vergi No', 'Vergi Dairesi', 'Adres', 'İlçe', 'İl', 'Grup', 'Plaka', 'Marka', 'Model', 'Model Yılı', 'Şasi No', 'Muayene Bitiş', 'Bakiye', 'Açıklama'], [
        ['Ahmet Yılmaz', '', '0532 111 22 33', 'ahmet@ornek.com', '', '', 'Çiftlik Mah. 12. Sk. No:4', 'İlkadım', 'Samsun', 'Bireysel', '55 ABC 123', 'Fiat', 'Egea 1.3 Multijet', '2019', 'ZFA35600006123456', '15.03.2027', '1.250,00', 'Borç: B / Alacak: A diye ayrı sütunda da olabilir'],
        ['Veli Kaya', 'Kaya Nakliyat Ltd. Şti.', '0533 444 55 66', '', '1234567890', 'Canik', 'Sanayi Sitesi 5. Blok', 'Tekkeköy', 'Samsun', 'Filo', '55 KN 789', 'Ford', 'Transit', '2021', '', '', '-300,00', 'Eksi bakiye: biz borçluyuz (avans vb.)'],
    ]);
if (get('sablon') === 'urun') csv_gonder('urun-stok-sablonu.csv',
    ['Stok Kodu', 'Ürün Adı', 'Kategori', 'Birim', 'Stok Miktarı', 'Kritik Stok', 'Alış Fiyatı', 'Satış Fiyatı', 'KDV', 'Barkod', 'Raf'], [
        ['YAG-5W30', 'Motor Yağı 5W-30 (1 Lt)', 'Yağlar', 'Lt', '48', '10', '210,00', '320,00', '20', '8690000000011', 'A-1'],
        ['FLT-HAVA-01', 'Hava Filtresi', 'Filtreler', 'Adet', '12', '3', '150,00', '260,00', '20', '', 'B-3'],
        ['ISC-BAKIM', 'Periyodik bakım işçiliği', 'İşçilik', 'Hizmet', '', '', '', '900,00', '20', '', ''],
    ]);

/** Aktarımı çalıştırır (tek işlem; hata olursa hiçbir şey eklenmez). Dönüş: [aktarım id, özet] */
function aktarimi_calistir(int $uid, array $veri): array
{
    $satirlar = array_slice($veri['satirlar'], $veri['bs'] + 1, null, true);
    db()->beginTransaction();
    try {
        q('INSERT INTO aktarimlar (usta_id, tur, dosya, satir) VALUES (?,?,?,?)', [$uid, $veri['tur'], $veri['adi'], count($satirlar)]);
        $aid = (int)db()->lastInsertId();
        $fn = ['cari' => 'aktar_cari', 'urun' => 'aktar_urun', 'servis' => 'aktar_servis'][$veri['tur']];
        $oz = $fn($uid, $satirlar, $veri['esles'], $veri['ops'], true, $aid);
        $onceki = $oz['onceki']; unset($oz['onceki'], $oz['ornek']);
        $oz['esles'] = array_map(fn($i, $a) => [(string)($veri['bs'] >= 0 ? ($veri['satirlar'][$veri['bs']][$i] ?? '') : '') ?: 'Sütun ' . ($i + 1), aktar_alanlari($veri['tur'])[$a][0]], array_keys($veri['esles']), $veri['esles']);
        q('UPDATE aktarimlar SET ozet = ?, onceki = ? WHERE id = ?', [json_encode($oz, JSON_UNESCAPED_UNICODE), json_encode($onceki), $aid]);
        db()->commit();
        return [$aid, $oz];
    } catch (Throwable $ex) {
        db()->rollBack();
        error_log('Aktarım hatası: ' . $ex->getMessage());
        throw new RuntimeException('Aktarım sırasında hata oluştu, hiçbir kayıt eklenmedi. (' . mb_substr($ex->getMessage(), 0, 120) . ')');
    }
}

function aktarim_mesaji(string $tur, array $oz): string
{
    if ($tur === 'servis') return "Aktarım tamamlandı: {$oz['yeni_servis']} servis kaydı, {$oz['yeni_musteri']} yeni müşteri, {$oz['yeni_kart']} yeni araç kartı eklendi." . ($oz['tekrar'] ? " {$oz['tekrar']} kayıt zaten vardı, tekrar eklenmedi." : '');
    return $tur === 'cari'
        ? "Aktarım tamamlandı: {$oz['yeni_musteri']} yeni müşteri, {$oz['guncel_musteri']} kayıtlı müşteri güncellendi, {$oz['yeni_kart']} yeni araç/cihaz kartı."
        : "Aktarım tamamlandı: {$oz['yeni_urun']} yeni ürün, {$oz['guncel_urun']} ürün güncellendi.";
}

$token = preg_replace('/[^a-f0-9]/', '', get('k'));
$veri = null;
if ($token) {
    $dosya = aktar_dosya($uid, $token);
    $veri = is_file($dosya) ? json_decode((string)file_get_contents($dosya), true) : null;
    if (!$veri) { flash('Yükleme süresi doldu, dosyayı tekrar seçin.', 'err'); redirect('usta/aktar.php'); }
}

if (is_post()) {
    csrf_check();
    @set_time_limit(300);
    $islem = post('islem');
    if ($islem === 'yukle') {
        $tur = get('tur') === 'urun' ? 'urun' : 'cari';
        $f = $_FILES['dosya'] ?? null;
        try {
            if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Bir dosya seçin.');
            if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Dosya yüklenemedi (kod ' . $f['error'] . '). Dosya çok büyük olabilir.');
            if ($f['size'] > AKTAR_MAKS_MB * 1048576) throw new RuntimeException('Dosya ' . AKTAR_MAKS_MB . ' MB\'tan büyük olamaz.');
            if (!in_array(strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)), ['xlsx', 'xls', 'csv', 'txt', 'xml', 'htm', 'html', 'ods'], true)) throw new RuntimeException('Excel (.xlsx, .xls) ya da CSV dosyası seçin.');
            $satirlar = tablo_oku($f['tmp_name'], $f['name']);
            $satirlar = array_values(array_filter($satirlar, fn($r) => is_array($r)));
            if (count(array_filter($satirlar, fn($r) => array_filter($r, fn($x) => trim((string)$x) !== ''))) < 2) throw new RuntimeException('Dosyada aktarılacak satır bulunamadı.');
            if (count($satirlar) > AKTAR_MAKS_SATIR) throw new RuntimeException('En fazla ' . AKTAR_MAKS_SATIR . ' satır aktarılabilir. Dosyayı bölüp parça parça yükleyin.');
            aktar_temizle();
            $token = bin2hex(random_bytes(12));
            // Tür, başlık satırı ve sütunlar otomatik bulunur; ad sütunu bulunduysa hemen aktarılır
            $oto = aktar_otomatik($satirlar, $f['name'], get('tur'));
            $oto['ops']['sektor'] = $sektor;
            if ($oto['tur'] === 'urun') $oto['ops']['kdv'] = (int)($u['kdv_varsayilan'] ?: 20);
            $veri = ['adi' => mb_substr(basename($f['name']), 0, 150), 'tur' => $oto['tur'], 'satirlar' => $satirlar, 'bs' => $oto['bs'], 'esles' => $oto['ad_var'] ? $oto['esles'] : null, 'ops' => $oto['ops']];
            if (!$oto['ad_var']) {
                $veri['esles'] = $oto['esles'];
                file_put_contents(aktar_dosya($uid, $token), json_encode($veri, JSON_UNESCAPED_UNICODE));
                flash($oto['tur'] !== 'urun' ? 'Müşteri adının hangi sütunda olduğunu bulamadık. Lütfen aşağıdan "Ad soyad" sütununu seçin.' : 'Ürün adının hangi sütunda olduğunu bulamadık. Lütfen aşağıdan seçin.', 'info');
                redirect('usta/aktar.php?k=' . $token . '&elle=1');
            }
            file_put_contents(aktar_dosya($uid, $token), json_encode($veri, JSON_UNESCAPED_UNICODE));
            [$aid, $oz] = aktarimi_calistir($uid, $veri);
            flash(aktarim_mesaji($veri['tur'], $oz));
            redirect('usta/aktar.php?sonuc=' . $aid . '&k=' . $token);
        } catch (RuntimeException $ex) {
            flash($ex->getMessage(), 'err');
            redirect('usta/aktar.php?tur=' . $tur);
        }
    }
    if ($islem === 'geri_al') {
        $a = row('SELECT * FROM aktarimlar WHERE id = ? AND usta_id = ? AND geri_alindi = 0', [(int)post('id'), $uid]);
        if ($a) {
            db()->beginTransaction();
            [$sil, $kal] = aktarim_geri_al($a);
            db()->commit();
            flash("Aktarım geri alındı: $sil kayıt silindi" . ($kal ? ", $kal kayıt kullanıldığı için bırakıldı" : '') . '. Değişen bakiye ve fiyatlar eski haline döndü.', 'info');
        }
        redirect('usta/aktar.php');
    }
    if (!$veri) redirect('usta/aktar.php');
    $tur = $veri['tur'];
    if ($islem === 'duzelt') {
        $a = row('SELECT * FROM aktarimlar WHERE id = ? AND usta_id = ? AND geri_alindi = 0', [(int)post('id'), $uid]);
        if ($a) { db()->beginTransaction(); aktarim_geri_al($a); db()->commit(); }
        flash('Aktarım geri alındı. Sütunları kontrol edip tekrar aktar.', 'info');
        redirect('usta/aktar.php?k=' . $token . '&elle=1');
    }
    if ($islem === 'kontrol') {
        $alanlar = aktar_alanlari($tur);
        $esles = [];
        foreach ((array)($_POST['esles'] ?? []) as $i => $alan) if (isset($alanlar[$alan])) $esles[(int)$i] = $alan;
        $tekrar = array_diff_assoc($esles, array_unique($esles));
        $veri['bs'] = max(-1, min(count($veri['satirlar']) - 1, (int)post('bs') - 1));
        $veri['esles'] = $esles;
        $veri['ops'] = $tur !== 'urun'
            ? ['cari_tur' => post('cari_tur') === 'tedarikci' ? 'tedarikci' : 'musteri', 'isaret' => post('isaret') === 'ters' ? 'ters' : 'normal', 'bakiye_guncelle' => post('bakiye_guncelle') === '1', 'sektor' => $sektor]
            : ['kdv' => in_array((int)post('kdv'), KDV_ORANLARI, true) ? (int)post('kdv') : 20, 'kdv_dahil' => post('kdv_dahil') === '1'];
        file_put_contents(aktar_dosya($uid, $token), json_encode($veri, JSON_UNESCAPED_UNICODE));
        if ($tekrar) { flash('Aynı alan birden fazla sütuna seçilmiş: ' . implode(', ', array_map(fn($a) => $alanlar[$a][0], array_unique($tekrar))), 'err'); redirect('usta/aktar.php?k=' . $token); }
        $adVar = match ($tur) { 'cari' => (bool)array_intersect(['ad_soyad', 'unvan', 'plaka', 'seri_no'], $esles), 'servis' => in_array('giris', $esles, true) && (bool)array_intersect(['ad_soyad', 'plaka'], $esles), default => in_array('ad', $esles, true) };
        if (!$adVar) { flash($tur === 'servis' ? 'Servise giriş tarihi ve müşteri ya da plaka sütunlarını seçin.' : ($tur === 'cari' ? 'Müşteri adının olduğu sütunu "Ad soyad" ya da "Ticari ünvan" olarak seçin.' : 'Ürün adının olduğu sütunu "Ürün / hizmet adı" olarak seçin.'), 'err'); redirect('usta/aktar.php?k=' . $token); }
        redirect('usta/aktar.php?k=' . $token . '&adim=3');
    }
    if ($islem === 'aktar' && $veri['esles']) {
        try { [$aid, $oz] = aktarimi_calistir($uid, $veri); }
        catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); redirect('usta/aktar.php?k=' . $token . '&adim=3'); }
        flash(aktarim_mesaji($tur, $oz));
        redirect('usta/aktar.php?sonuc=' . $aid . '&k=' . $token);
    }
    redirect('usta/aktar.php');
}

$gecmis = rows('SELECT * FROM aktarimlar WHERE usta_id = ? ORDER BY id DESC LIMIT 20', [$uid]);
$turSec = get('tur') === 'urun' ? 'urun' : 'cari';
panel_basla('usta', 'aktar.php', 'Eski Verileri Yükle', 'Daha önce kullandığın programdan aldığın Excel / CSV dosyasıyla müşterilerini, araçlarını, borç-alacak bakiyelerini ve ürünlerini tek seferde aktar.');

/* ---------- Sonuç ---------- */
if (get('sonuc')):
    $a = row('SELECT * FROM aktarimlar WHERE id = ? AND usta_id = ?', [(int)get('sonuc'), $uid]);
    $oz = json_decode((string)($a['ozet'] ?? ''), true) ?: [];
    ?>
  <div class="card" style="text-align:center;padding:36px">
    <div style="font-size:52px">✅</div><h2 style="justify-content:center">Aktarım tamamlandı</h2>
    <p class="muted"><?= e((string)($a['dosya'] ?? '')) ?> · <?= (int)($oz['satir'] ?? 0) ?> satır işlendi</p>
    <?php if (($a['tur'] ?? '') === 'servis'): ?>
      <div class="stats" style="margin-top:18px"><div class="stat"><div class="ic">🛠️</div><div><small>Servis kaydı</small><b><?= (int)$oz['yeni_servis'] ?></b><?= $oz['tekrar'] ? '<small>' . (int)$oz['tekrar'] . ' kayıt zaten vardı</small>' : '' ?></div></div>
        <div class="stat"><div class="ic">👤</div><div><small>Yeni müşteri</small><b><?= (int)$oz['yeni_musteri'] ?></b><small><?= (int)$oz['guncel_musteri'] ?> kayıtlı müşteriye bağlandı</small></div></div>
        <div class="stat"><div class="ic">🚛</div><div><small>Yeni araç kartı</small><b><?= (int)$oz['yeni_kart'] ?></b><small><?= (int)$oz['bagli_kart'] ?> kayıtlı araca bağlandı</small></div></div>
        <div class="stat"><div class="ic">💰</div><div><small>Toplam ciro</small><b><?= para($oz['ciro']) ?></b><small>Açık alacak: <?= para($oz['acik_alacak']) ?></small></div></div></div>
      <?php if ($oz['odendi_kabul']): ?><div class="notice n-amber" style="text-align:left">Dosyada ödeme bilgisi olmadığı için <b>teslim edilmiş <?= (int)$oz['odendi_kabul'] ?> servis ödenmiş kabul edildi</b>; müşteriler borçlu görünmez. Bu ödemeler kasa / banka bakiyene eklenmedi. Gerçek borç-alacak bakiyelerini müşteri listesiyle ayrıca yükleyebilir ya da müşteri kartından açılış bakiyesi girebilirsin.</div><?php endif; ?>
      <p><a class="btn btn-main" href="servis.php?d=tumu">Servis geçmişine git →</a> <a class="btn btn-soft" href="musteriler.php">Müşteri kartları</a> <a class="btn btn-ghost" href="kartlar.php">Araç kartları</a> <a class="btn btn-ghost" href="raporlar.php?d=tumu">Raporlar</a></p>
    <?php elseif (($a['tur'] ?? '') === 'cari'): ?>
      <div class="stats" style="margin-top:18px"><div class="stat"><div class="ic">👤</div><div><small>Yeni müşteri</small><b><?= (int)$oz['yeni_musteri'] ?></b></div></div><div class="stat"><div class="ic">🔄</div><div><small>Güncellenen müşteri</small><b><?= (int)$oz['guncel_musteri'] ?></b></div></div>
        <div class="stat"><div class="ic">🚗</div><div><small>Yeni araç / cihaz</small><b><?= (int)$oz['yeni_kart'] ?></b><small><?= (int)$oz['bagli_kart'] ?> kayıtlı karta bağlandı</small></div></div><div class="stat"><div class="ic">📒</div><div><small>Aktarılan alacak</small><b class="down"><?= para($oz['alacak']) ?></b><small>Borç: <?= para($oz['borc']) ?></small></div></div></div>
      <p><a class="btn btn-main" href="musteriler.php">Müşteri kartlarına git →</a> <a class="btn btn-soft" href="musteriler.php?bakiye=borclu">Borçlu müşteriler</a> <a class="btn btn-ghost" href="kartlar.php">Araç kartları</a></p>
    <?php else: ?>
      <div class="stats" style="margin-top:18px"><div class="stat"><div class="ic">🏷️</div><div><small>Yeni ürün</small><b><?= (int)$oz['yeni_urun'] ?></b></div></div><div class="stat"><div class="ic">🔄</div><div><small>Güncellenen ürün</small><b><?= (int)$oz['guncel_urun'] ?></b></div></div><div class="stat"><div class="ic">📦</div><div><small>Stok değeri (alış)</small><b><?= para($oz['stok_deger']) ?></b></div></div><div class="stat"><div class="ic">⚠️</div><div><small>Atlanan satır</small><b><?= (int)$oz['atlanan'] ?></b></div></div></div>
      <p><a class="btn btn-main" href="urunler.php">Ürünlere git →</a></p>
    <?php endif; ?>
    <?php if (!empty($oz['hatalar'])): ?><details style="text-align:left;margin-top:14px"><summary class="link">Atlanan satırlar (<?= count($oz['hatalar']) ?>)</summary><ul class="muted small"><?php foreach ($oz['hatalar'] as $h): ?><li><?= e($h) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
    <?php if (!empty($oz['esles'])): ?><div style="margin-top:16px;text-align:left"><p class="muted small" style="margin-bottom:6px">Sistem sütunları şöyle eşleştirdi:</p><div class="hasarliste"><?php foreach ($oz['esles'] as [$sb, $al]): ?><span style="border-color:var(--g300)"><?= e($sb) ?> → <b><?= e($al) ?></b></span><?php endforeach; ?></div></div><?php endif; ?>
    <?php if ($veri && !$a['geri_alindi']): ?><form method="post" action="?k=<?= e($token) ?>" style="margin-top:14px" onsubmit="return confirm('Bu aktarım geri alınacak ve sütunları kendin seçebileceğin ekran açılacak. Devam edilsin mi?')"><?= csrf_field() ?><input type="hidden" name="islem" value="duzelt"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
      <span class="muted small">Bir sütun yanlış mı eşleşti?</span> <button class="btn btn-ghost">↩ Geri al ve sütunları kendim seçeyim</button></form>
    <?php else: ?><p class="muted small" style="margin-top:14px">Yanlış bir şey olduysa aşağıdaki geçmişten bu aktarımı <b>geri alabilirsin</b>.</p><?php endif; ?>
  </div>
<?php $veri = null; endif;

/* ---------- 1. adım: dosya seç ---------- */
if (!$veri): ?>
<form method="post" action="?<?= $turSec === 'urun' ? 'tur=urun' : '' ?>" enctype="multipart/form-data" class="kutu" id="yform"><?= csrf_field() ?><input type="hidden" name="islem" value="yukle">
  <h3>📥 Dosyanı yükle, gerisini sistem halletsin</h3>
  <div class="ic">
    <label class="yukle-kutu" style="display:block;cursor:pointer">
      <div style="font-size:44px">📄</div>
      <p style="font-size:17px"><b>Excel ya da CSV dosyanı seç</b></p>
      <input type="file" name="dosya" required accept=".xlsx,.xls,.csv,.txt,.xml,.htm,.html" onchange="if(this.files.length){document.getElementById('ybekle').hidden=false;this.form.submit();}">
      <p id="ybekle" hidden style="margin-top:12px;font-weight:700;color:var(--g600)">⏳ Dosya okunuyor ve aktarılıyor, lütfen bekle…</p>
      <p class="muted small" style="margin-top:10px">Müşteri listesi, araç listesi, servis geçmişi ya da ürün / stok listesi olabilir; hangi sütunda ne olduğunu sistem kendisi anlar ve aktarır.
        Aynı müşteriler tekrar açılmaz. En fazla <?= AKTAR_MAKS_MB ?> MB, <?= sayi(AKTAR_MAKS_SATIR) ?> satır.</p>
    </label>
  </div>
  <div class="alt"><span class="muted small">Örnek dosya: <a class="link" href="?sablon=cari">müşteri + araç</a> · <a class="link" href="?sablon=urun">ürün + stok</a></span><button class="btn btn-main">Yükle ve aktar →</button></div>
</form>
<div class="row">
  <div class="card"><h2>💡 Eski programdan veri nasıl alınır?</h2>
    <ol class="muted" style="line-height:1.8;padding-left:18px;margin:0">
      <li>Eski programında <b>Cari hesaplar / Müşteriler</b> listesini aç.</li>
      <li><b>Excel'e aktar</b> (ya da Dışa aktar / Rapor → Excel) butonuna bas.</li>
      <li>Araç listesi ayrı bir dosyadaysa onu da aynı şekilde al; plaka ve müşteri adı/telefonu olan her dosya olur.</li>
      <li>Dosyayı buraya yükle; sütunları sistem kendisi tanır ve hemen aktarır. Aynı telefon / TC / isimdeki müşteriler <b>tekrar açılmaz</b>, var olanla birleştirilir.</li>
      <li>Bakiye sütunu varsa her müşterinin <b>açılış (devir) bakiyesi</b> olarak yazılır; ekstrede "Devir" satırı olarak görünür.</li>
    </ol>
  </div>
  <div class="card"><h2>🕘 Aktarım geçmişi</h2>
    <?php if ($gecmis): ?><div class="list"><?php foreach ($gecmis as $a): $oz = json_decode((string)$a['ozet'], true) ?: []; ?>
      <div class="li" style="<?= $a['geri_alindi'] ? 'opacity:.55' : '' ?>"><div class="av sm"><?= ['cari' => '👥', 'urun' => '🏷️', 'servis' => '🛠️'][$a['tur']] ?></div>
        <div class="grow"><b><?= e($a['dosya']) ?></b><br><small class="muted"><?= date('d.m.Y H:i', strtotime($a['olusturma'])) ?> · <?= match ($a['tur']) { 'servis' => (int)($oz['yeni_servis'] ?? 0) . ' servis kaydı, ' . (int)($oz['yeni_musteri'] ?? 0) . ' müşteri, ' . (int)($oz['yeni_kart'] ?? 0) . ' araç', 'cari' => (int)($oz['yeni_musteri'] ?? 0) . ' yeni müşteri, ' . (int)($oz['yeni_kart'] ?? 0) . ' araç', default => (int)($oz['yeni_urun'] ?? 0) . ' yeni ürün' } ?><?= $a['geri_alindi'] ? ' · geri alındı' : '' ?></small></div>
        <?php if (!$a['geri_alindi']): ?><form method="post" onsubmit="return confirm('Bu aktarım geri alınsın mı? Aktarımla eklenen ve henüz kullanılmamış kayıtlar silinir, değişen bakiyeler eski haline döner.')"><?= csrf_field() ?><input type="hidden" name="islem" value="geri_al"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-ghost">↩ Geri al</button></form><?php endif; ?></div>
    <?php endforeach; ?></div><?php else: ?><p class="muted">Henüz aktarım yapılmadı.</p><?php endif; ?>
  </div>
</div>
<?php panel_bitir(); exit; endif;

/* ---------- 2. adım: eşleştirme ---------- */
$tur = $veri['tur'];
$alanlar = aktar_alanlari($tur);
$basliklar = $veri['satirlar'][$veri['bs']] ?? [];
$govde = array_slice($veri['satirlar'], $veri['bs'] + 1);
$sutunSay = max(array_map('count', array_slice($veri['satirlar'], max(0, $veri['bs']), 50)) ?: [0]);
$esles = $veri['esles'] ?? aktar_otomatik_eslestir($basliklar, $tur);
$ops = $veri['ops'] ?? ($tur !== 'urun' ? ['cari_tur' => 'musteri', 'isaret' => 'normal', 'bakiye_guncelle' => true] : ['kdv' => (int)($u['kdv_varsayilan'] ?: 20), 'kdv_dahil' => false]);
$ornek = function (int $i) use ($govde) { $o = []; foreach ($govde as $r) { if (isset($r[$i]) && trim((string)$r[$i]) !== '') $o[] = $r[$i]; if (count($o) >= 3) break; } return $o; };
$gruplar = [];
foreach ($alanlar as $k => [$ad, , $g]) $gruplar[$g][$k] = $ad;

if (get('adim') !== '3' || !$veri['esles']): ?>
<div class="adimno"><span>1. Dosya</span><span class="on">2. Sütunları kendin seç</span><span>3. Kontrol et ve aktar</span></div>
<form method="post" action="?k=<?= e($token) ?>" class="kutu"><?= csrf_field() ?><input type="hidden" name="islem" value="kontrol">
  <h3>🔗 Sütunları eşleştir <small><?= e($veri['adi']) ?> · <?= count($govde) ?> satır</small></h3>
  <div class="ic">
    <p class="muted" style="margin:0 0 12px">Sütun başlıklarını otomatik tanıdık. Yanlış olanları düzelt, aktarmak istemediğin sütunları <b>"— Aktarma"</b> olarak bırak.</p>
    <div class="scroll"><table class="eslestir">
      <?php for ($i = 0; $i < $sutunSay; $i++): $o = $ornek($i); if (trim((string)($basliklar[$i] ?? '')) === '' && !$o) continue; ?>
        <tr><td><?= e((string)($basliklar[$i] ?? '') ?: 'Sütun ' . ($i + 1)) ?></td>
          <td>→ <select class="inp" name="esles[<?= $i ?>]" style="min-width:230px;<?= isset($esles[$i]) ? 'border-color:var(--g500);background:var(--g50)' : '' ?>"><option value="">— Aktarma</option>
            <?php foreach ($gruplar as $g => $ls): ?><optgroup label="<?= e($g) ?>"><?php foreach ($ls as $k => $ad): ?><option value="<?= $k ?>" <?= ($esles[$i] ?? '') === $k ? 'selected' : '' ?>><?= e($ad) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></td>
          <td class="ornek" title="<?= e(implode(' | ', $o)) ?>"><?= e(implode(' · ', $o)) ?></td></tr>
      <?php endfor; ?>
    </table></div>
  </div>
  <h3>⚙️ Seçenekler</h3>
  <div class="ic"><div class="fgrid">
    <?php if ($tur === 'servis'): ?>
      <p class="muted" style="grid-column:1/-1;margin:0">Her satır bir servis kaydı olarak eklenir; müşteri ve araç kartları otomatik açılır ya da bulunur. Ödeme bilgisi yoksa teslim edilmiş kayıtlar ödenmiş kabul edilir.</p>
    <?php elseif ($tur === 'cari'): ?>
      <label class="frow"><span>Bu dosyadakiler</span><select class="inp" name="cari_tur"><option value="musteri">Müşteri</option><option value="tedarikci" <?= $ops['cari_tur'] === 'tedarikci' ? 'selected' : '' ?>>Tedarikçi (parça aldığım firmalar)</option></select></label>
      <label class="frow"><span>Bakiye işareti</span><select class="inp" name="isaret"><option value="normal">Artı (+) bakiye = müşteri bize borçlu</option><option value="ters" <?= $ops['isaret'] === 'ters' ? 'selected' : '' ?>>Artı (+) bakiye = biz borçluyuz</option></select></label>
      <div class="frow wide"><span>Var olan müşteriler</span><label class="chk"><input type="checkbox" name="bakiye_guncelle" value="1" <?= $ops['bakiye_guncelle'] ? 'checked' : '' ?>> Sistemde zaten kayıtlı müşterilerin açılış bakiyesini dosyadakiyle güncelle (boş bilgileri her zaman doldurulur)</label></div>
    <?php else: ?>
      <label class="frow"><span>KDV sütunu yoksa</span><select class="inp" name="kdv"><?php foreach (KDV_ORANLARI as $k): ?><option value="<?= $k ?>" <?= (int)$ops['kdv'] === $k ? 'selected' : '' ?>>%<?= $k ?></option><?php endforeach; ?></select></label>
      <div class="frow"><span>Fiyatlar</span><label class="chk"><input type="checkbox" name="kdv_dahil" value="1" <?= $ops['kdv_dahil'] ? 'checked' : '' ?>> Dosyadaki fiyatlar KDV dahil</label></div>
    <?php endif; ?>
    <label class="frow"><span>Başlık satırı (0 = başlık yok)</span><input class="inp num" type="number" name="bs" min="0" max="15" value="<?= (int)$veri['bs'] + 1 ?>" style="max-width:100px"></label>
  </div></div>
  <h3>👀 Dosyanın ilk satırları</h3>
  <div class="ic"><div class="scroll"><table class="tbl dar onizleme">
    <tr><?php for ($i = 0; $i < min($sutunSay, 14); $i++): ?><th><?= e((string)($basliklar[$i] ?? '')) ?></th><?php endfor; ?></tr>
    <?php foreach (array_slice($govde, 0, 6) as $r): ?><tr><?php for ($i = 0; $i < min($sutunSay, 14); $i++): ?><td><?= e((string)($r[$i] ?? '')) ?></td><?php endfor; ?></tr><?php endforeach; ?>
  </table></div></div>
  <div class="alt"><a class="btn btn-ghost" href="aktar.php">← Başka dosya</a><button class="btn btn-main">Kontrol et →</button></div>
</form>
<?php panel_bitir(); exit; endif;

/* ---------- 3. adım: ön kontrol ve onay ---------- */
$satirlar = array_slice($veri['satirlar'], $veri['bs'] + 1, null, true);
$oz = ['cari' => 'aktar_cari', 'urun' => 'aktar_urun', 'servis' => 'aktar_servis'][$tur]($uid, $satirlar, $veri['esles'], $veri['ops'] + ['sektor' => $sektor], false);
?>
<div class="adimno"><span>1. Dosya</span><span>2. Sütunları kendin seç</span><span class="on">3. Kontrol et ve aktar</span></div>
<div class="kutu">
  <h3>✅ Aktarılacaklar <small><?= e($veri['adi']) ?></small></h3>
  <div class="ic">
    <?php if ($tur === 'servis'): ?>
      <div class="stats"><div class="stat"><div class="ic">🛠️</div><div><small>Servis kaydı</small><b><?= $oz['yeni_servis'] ?></b><small><?= $oz['tekrar'] ?> kayıt zaten var</small></div></div><div class="stat"><div class="ic">👤</div><div><small>Yeni müşteri</small><b><?= $oz['yeni_musteri'] ?></b></div></div>
        <div class="stat"><div class="ic">🚛</div><div><small>Yeni araç</small><b><?= $oz['yeni_kart'] ?></b></div></div><div class="stat"><div class="ic">💰</div><div><small>Toplam ciro</small><b><?= para($oz['ciro']) ?></b></div></div></div>
      <div class="scroll"><table class="tbl dar"><tr><th>Eski no</th><th>Giriş</th><th>Müşteri</th><th>Plaka</th><th>Teknisyen</th><th class="r">Tutar</th></tr>
        <?php foreach ($oz['ornek'] as $r): ?><tr><td><small><?= e((string)$r['no']) ?></small></td><td><small><?= date('d.m.Y H:i', strtotime($r['tarih'])) ?></small></td><td><b><?= e($r['ad']) ?></b></td><td><?= e($r['plaka']) ?></td><td><?= e($r['teknisyen']) ?></td><td class="r"><?= para($r['toplam']) ?></td></tr><?php endforeach; ?>
      </table></div>
    <?php elseif ($tur === 'cari'): ?>
      <div class="stats"><div class="stat"><div class="ic">👤</div><div><small>Yeni müşteri</small><b><?= $oz['yeni_musteri'] ?></b></div></div><div class="stat"><div class="ic">🔄</div><div><small>Zaten kayıtlı (birleşecek)</small><b><?= $oz['guncel_musteri'] ?></b></div></div>
        <div class="stat"><div class="ic">🚗</div><div><small>Yeni araç / cihaz</small><b><?= $oz['yeni_kart'] ?></b><small><?= $oz['bagli_kart'] ?> kayıtlı karta bağlanacak</small></div></div>
        <div class="stat"><div class="ic">📒</div><div><small>Açılış bakiyeleri</small><b class="down"><?= para($oz['alacak']) ?></b><small>alacak · <?= para($oz['borc']) ?> borç</small></div></div></div>
      <div class="scroll"><table class="tbl dar"><tr><th>Müşteri</th><th>Telefon</th><th>Araç / cihaz</th><th>Tür</th><th class="r">Açılış bakiyesi</th></tr>
        <?php foreach ($oz['ornek'] as $r): ?><tr><td><b><?= e($r['ad']) ?></b></td><td><?= $r['tel'] ? e(tel_goster($r['tel'])) : '<span class="muted">—</span>' ?></td><td><?= e($r['kart'] ?: '—') ?></td><td><?= $r['tur'] === 'tedarikci' ? 'Tedarikçi' : 'Müşteri' ?></td><td class="r"><?= $r['bakiye'] === null ? '<span class="muted">—</span>' : bakiye_goster((float)$r['bakiye']) ?></td></tr><?php endforeach; ?>
      </table></div>
    <?php else: ?>
      <div class="stats"><div class="stat"><div class="ic">🏷️</div><div><small>Yeni ürün</small><b><?= $oz['yeni_urun'] ?></b></div></div><div class="stat"><div class="ic">🔄</div><div><small>Kayıtlı (fiyat/stok güncellenecek)</small><b><?= $oz['guncel_urun'] ?></b></div></div><div class="stat"><div class="ic">📦</div><div><small>Stok değeri (alış)</small><b><?= para($oz['stok_deger']) ?></b></div></div><div class="stat"><div class="ic">⚠️</div><div><small>Atlanacak satır</small><b><?= $oz['atlanan'] ?></b></div></div></div>
      <div class="scroll"><table class="tbl dar"><tr><th>Kod</th><th>Ürün</th><th class="r">Stok</th><th class="r">Alış</th><th class="r">Satış</th><th class="r">KDV</th></tr>
        <?php foreach ($oz['ornek'] as $r): ?><tr><td><small><?= e((string)$r['kod']) ?></small></td><td><b><?= e($r['ad']) ?></b></td><td class="r"><?= $r['stok'] === null ? '—' : miktar_fmt($r['stok']) . ' ' . e($r['birim']) ?></td><td class="r"><?= $r['alis'] === null ? '—' : para($r['alis']) ?></td><td class="r"><?= $r['satis'] === null ? '—' : para($r['satis']) ?></td><td class="r">%<?= (int)$r['kdv'] ?></td></tr><?php endforeach; ?>
      </table></div>
    <?php endif; ?>
    <p class="muted small">İlk <?= count($oz['ornek']) ?> satır gösteriliyor · toplam <?= $oz['satir'] ?> dolu satır.</p>
    <?php if ($oz['hatalar']): ?><div class="notice n-amber"><b><?= $oz['atlanan'] ?> satır atlanacak:</b> <?= e(implode(' · ', array_slice($oz['hatalar'], 0, 8))) ?><?= count($oz['hatalar']) > 8 ? ' …' : '' ?></div><?php endif; ?>
  </div>
  <form method="post" action="?k=<?= e($token) ?>&adim=3" class="alt" onsubmit="this.querySelector('button[name=islem]').disabled=true;this.querySelector('button[name=islem]').textContent='Aktarılıyor…';"><?= csrf_field() ?><input type="hidden" name="islem" value="aktar">
    <a class="btn btn-ghost" href="?k=<?= e($token) ?>">← Eşleştirmeyi düzelt</a>
    <button class="btn btn-main" name="islem" value="aktar">📥 <?= $oz['satir'] - $oz['atlanan'] ?> kaydı aktar</button>
  </form>
</div>
<?php panel_bitir();
