<?php
declare(strict_types=1);

require_once __DIR__ . '/site.php';

function panel_basla(string $rol, string $aktif, string $baslik, string $alt = ''): void
{
    $k = kullanici();
    if ($rol === 'usta') {
        $usta = aktif_usta();
        $pers = aktif_personel();
        if (!function_exists('sektorler')) require_once __DIR__ . '/servis.php';
        $stanim = sektorler()[usta_sektor($usta)];
        $yeni = (int)val("SELECT COUNT(*) FROM talepler WHERE usta_id = ? AND durum = 'yeni'", [$usta['id']]);
        $basvuru = 0; $dsay = []; $bugunRandevu = $kritik = 0;
        try { $bugunRandevu = (int)val("SELECT COUNT(*) FROM randevular WHERE usta_id = ? AND DATE(tarih) = CURDATE() AND durum = 'bekliyor'", [$usta['id']]); } catch (Throwable) {}
        try { $kritik = (int)val('SELECT COUNT(*) FROM urunler u WHERE u.usta_id = ? AND u.aktif = 1 AND u.stok_takip = 1 AND u.tur = \'urun\' AND u.kritik_stok IS NOT NULL AND ' . stok_sql() . ' <= u.kritik_stok', [$usta['id']]); } catch (Throwable) {}
        try { foreach (rows("SELECT durum, COUNT(*) n FROM servisler WHERE usta_id = ? AND (durum NOT IN ('teslim','iptal') OR DATE(teslim_tarihi) = CURDATE()) GROUP BY durum", [$usta['id']]) as $r) $dsay[$r['durum']] = (int)$r['n']; } catch (Throwable) {}
        try { $basvuru = (int)val("SELECT COUNT(*) FROM ilan_basvurulari b JOIN ilanlar l ON l.id = b.ilan_id WHERE l.usta_id = ? AND b.durum = 'yeni'", [$usta['id']]); } catch (Throwable) {}
        $servisAlt = [];
        foreach (servis_durumlari() as $dk => [$dad]) if ($dk !== 'iptal') $servisAlt[] = ['serviste.php?durum=' . $dk, '·', $dad, $dsay[$dk] ?? 0, 'alt2'];
        $menu = [
            ['Servis', array_merge([
                ['kabul-kart.php?yeni=1', '➕', 'Servis Kabul', 0, '', 'kabul'],
                ['serviste.php', '🔧', 'Serviste Bugün', array_sum($dsay) - ($dsay['teslim'] ?? 0)],
            ], $servisAlt, [
                ['randevular.php', '📅', 'Randevular', $bugunRandevu],
                ['servis.php', '🕘', 'Servis Geçmişi', 0],
            ])],
            ['Kartlar', [
                ['musteriler.php', '👥', 'Müşteri Kartları', 0],
                ['kartlar.php', $stanim['ikon'], $stanim['kartlar'] ?? 'Kartlar', 0],
            ]],
            ['Alış - Satış', [
                ['urunler.php', '🏷️', 'Ürün & Hizmetler', $kritik],
                ['belgeler.php?tur=satis', '🧾', 'Satışlar', 0],
                ['belgeler.php?tur=alis', '📦', 'Alışlar', 0],
                ['belgeler.php?tur=teklif', '📝', 'Teklifler', 0],
            ]],
            ['Muhasebe', [
                ['tahsilat.php', '💸', 'Tahsilat & Ödemeler', 0],
                ['hesaplar.php', '🏦', 'Kasa & Bankalar', 0],
                ['masraflar.php', '🧮', 'Masraflar', 0],
                ['kasa.php', '💰', 'Gelir - Gider', 0],
                ['raporlar.php', '📊', 'Raporlar', 0],
            ]],
            ['Samsun Ustam', [
                ['index.php', '🏠', 'Panelim', 0],
                ['profil.php', '👤', 'Profilim', 0],
                ['fotograflar.php', '🖼️', 'İş Fotoğraflarım', 0],
                ['talepler.php', '💬', 'İş Talepleri', $yeni],
                ['yorumlar.php', '⭐', 'Yorumlarım', 0],
                ['ilanlar.php', '📢', 'Eleman Arıyorum', $basvuru],
            ]],
            ['Ayarlar', [
                ['firma.php', '🏢', 'Firma Ayarları', 0],
                ['personel.php', '🧑‍🔧', 'Personel & Kullanıcılar', 0],
                ['aktar.php', '📥', 'Eski Verileri Yükle', 0],
                ['uyelik.php', '🎫', 'Üyeliğim', 0],
                ['ayarlar.php', '⚙️', 'Hesap Ayarları', 0],
            ]],
        ];
        // Personel yalnızca yetkili olduğu sayfaları görür
        if ($pers) {
            foreach ($menu as $i => [$g, $items]) {
                $menu[$i][1] = array_values(array_filter($items, fn($it) => sayfa_izinli($it[0])));
                if (!$menu[$i][1]) unset($menu[$i]);
            }
            $menu = array_values($menu);
        }
        $alt_link = ['../usta.php?u=' . $usta['slug'], '↗ Profilimi Görüntüle'];
        $tab = [['index.php', '🏠', 'Panel'], ['serviste.php', '🔧', 'Serviste'], ['kabul-kart.php?yeni=1', '➕', 'Kabul', 'kabul'], ['tahsilat.php', '💸', 'Tahsilat']];
        if ($pers) $tab = array_values(array_filter($tab, fn($t) => $t[0] !== 'index.php' && sayfa_izinli($t[0])));
        $avatar = $usta['foto'] && !$pers ? '<img class="av" src="' . e(upload_url($usta['foto'])) . '" alt="">' : '<div class="av">' . e(initials($pers['ad'] ?? $usta['ad_soyad'])) . '</div>';
        $isim = $pers ? $pers['ad'] . ' · ' . ($usta['firma_unvan'] ?: $usta['ad_soyad']) : $usta['ad_soyad'];
        if ($pers) $alt_link = [url(), '↗ Samsun Ustam'];
    } else {
        $bek = (int)val("SELECT COUNT(*) FROM ustalar WHERE durum = 'beklemede'");
        $yor = (int)val("SELECT COUNT(*) FROM yorumlar WHERE durum = 'beklemede'");
        $ara = 0;
        try { $ara = (int)val("SELECT COUNT(*) FROM is_arayanlar WHERE durum = 'beklemede'"); } catch (Throwable) {}
        $menu = [
            ['Yönetim', [
                ['index.php', '📊', 'Genel Bakış', 0],
                ['ustalar.php?durum=beklemede', '⏳', 'Onay Bekleyenler', $bek],
                ['ustalar.php', '👷', 'Ustalar', 0],
                ['yorumlar.php', '⭐', 'Yorumlar', $yor],
                ['talepler.php', '💬', 'İş Talepleri', 0],
                ['ilanlar.php', '📢', 'İş İlanları', $ara],
            ]],
            ['İçerik', [
                ['kategoriler.php', '🗂️', 'Kategoriler & Hizmetler', 0],
                ['paketler.php', '💎', 'Premium & Paketler', 0],
                ['ayarlar.php', '⚙️', 'Site Ayarları', 0],
            ]],
        ];
        $alt_link = ['../', '↗ Siteyi Görüntüle'];
        $tab = [['index.php', '📊', 'Özet'], ['ustalar.php?durum=beklemede', '⏳', 'Onay'], ['ustalar.php', '👷', 'Ustalar'], ['yorumlar.php', '⭐', 'Yorumlar']];
        $avatar = '<div class="av">' . e(initials($k['ad'])) . '</div>';
        $isim = $k['ad'];
    }
    $cikis = url('cikis.php?csrf=' . csrf_token());
    ?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($baslik) ?> – <?= $rol === 'usta' ? 'Usta Paneli' : 'Yönetim' ?> – Samsun Ustam</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" href="<?= url('assets/marka/favicon.svg') ?>" type="image/svg+xml">
<link rel="icon" href="<?= url('assets/marka/favicon-32.png') ?>" sizes="32x32">
<link rel="apple-touch-icon" href="<?= url('assets/marka/apple-touch-icon.png') ?>">
<meta name="theme-color" content="#852FFF">
<link rel="stylesheet" href="<?= asset('assets/panel.css') ?>">
</head>
<body>
<div class="mobilebar"><a class="logo" href="index.php"><img class="brandlogo" src="<?= url('assets/marka/logo-yatay-beyaz.svg') ?>" alt="Samsun Ustam"><?= $rol === 'admin' ? '<span class="rolbadge">Yönetim</span>' : '' ?></a><a href="<?= e($cikis) ?>" class="mlogout" title="Çıkış">🚪</a></div>
<div class="app">
  <aside class="side">
    <a class="logo" href="<?= url() ?>"><img class="brandlogo" src="<?= url('assets/marka/logo-yatay-beyaz.svg') ?>" alt="Samsun Ustam"></a>
    <span class="rolbadge side-rol"><?= $rol === 'admin' ? 'Yönetim Paneli' : 'Usta Paneli' ?></span>
    <?php foreach ($menu as [$grup, $items]): ?>
      <div class="tag"><?= e($grup) ?></div>
      <?php foreach ($items as $it): ?><?= menu_link($it, $aktif) ?><?php endforeach; ?>
    <?php endforeach; ?>
    <div class="bottom"><a href="<?= e($alt_link[0]) ?>" target="_blank"><?= e($alt_link[1]) ?></a><a href="<?= e($cikis) ?>">🚪 Çıkış Yap</a></div>
  </aside>
  <main>
    <div class="topbar">
      <div><h1><?= e($baslik) ?></h1><?php if ($alt): ?><p><?= $alt ?></p><?php endif; ?></div>
      <div class="tright"><div class="me"><?= $avatar ?><span><?= e($isim) ?></span></div></div>
    </div>
    <?php if ($rol === 'usta' && ($ud = uyelik_durum($usta)) && ($ud['bitti'] || $ud['yaklasiyor'])): $GLOBALS['__kilitli'] = $ud['bitti']; ?>
      <div class="uyelik-uyari <?= $ud['bitti'] ? 'bitti' : 'yakin' ?>"><span class="ic"><?= $ud['bitti'] ? '⛔' : '⏳' ?></span>
        <div class="grow"><b><?= $ud['bitti'] ? 'Üyelik süren doldu (' . date('d.m.Y', strtotime($ud['bitis'])) . ')' : ($ud['kalan'] === 0 ? 'Üyeliğin bugün bitiyor' : 'Üyeliğinin bitmesine ' . $ud['kalan'] . ' gün kaldı') ?></b>
          <small><?= $ud['bitti'] ? 'Kayıtlarını görebilirsin ama yeni servis, satış, ödeme gibi hiçbir işlem yapamazsın. Devam etmek için üyeliğini yenile.' : 'Bitiş tarihi ' . date('d.m.Y', strtotime($ud['bitis'])) . '. Kesintisiz kullanmak için üyeliğini yenile.' ?></small></div>
        <a class="btn <?= $ud['bitti'] ? 'btn-red' : 'btn-main' ?>" href="uyelik.php">Üyeliği yenile</a></div>
    <?php endif; ?>
    <?= flash_html() ?>
<?php
    $GLOBALS['__tabbar'] = [$tab, $aktif, $menu, $alt_link, $cikis];
}

/** Menü bağlantısı: [href, ikon, ad, sayı, sınıf, aktif anahtarı] */
function menu_link(array $it, string $aktif): string
{
    [$href, $ic, $ad, $cnt] = $it;
    $cls = trim(($it[4] ?? '') . ($aktif === ($it[5] ?? $href) ? ' on' : ''));
    return '<a class="' . $cls . '" href="' . e($href) . '">' . $ic . ' ' . e($ad) . ($cnt ? '<span class="cnt">' . $cnt . '</span>' : '') . '</a>';
}

function panel_bitir(): void
{
    [$tab, $aktif, $menu, $alt_link, $cikis] = $GLOBALS['__tabbar'];
    ?>
  </main>
</div>
<nav class="tabbar"><?php foreach ($tab as $t): [$href, $ic, $ad] = $t; ?><a class="<?= $aktif === ($t[3] ?? $href) || ($aktif !== $href && str_starts_with($aktif, $href . '?') && $href !== 'index.php') ? 'on' : '' ?>" href="<?= e($href) ?>"><span><?= $ic ?></span><?= e($ad) ?></a><?php endforeach; ?>
  <a href="#" onclick="document.body.classList.toggle('msheet-acik');return false"><span>☰</span>Menü</a></nav>
<div class="msheet" style="display:none" onclick="if(event.target===this)document.body.classList.remove('msheet-acik')"><div class="msheet-in">
  <?php foreach ($menu as [$grup, $items]): ?><div class="tag"><?= e($grup) ?></div><?php foreach ($items as $it): ?><?= menu_link($it, $aktif) ?><?php endforeach; ?><?php endforeach; ?>
  <div class="tag">Diğer</div><a href="<?= e($alt_link[0]) ?>" target="_blank"><?= e($alt_link[1]) ?></a><a href="<?= e($cikis) ?>">🚪 Çıkış Yap</a>
</div></div>
<?php if (!empty($GLOBALS['__kilitli'])): ?><script>
// Üyelik dolduğunda formlar kilitlenir (sunucu da tüm işlemleri reddeder)
document.querySelectorAll('form[method=post] button, form[method=post] input[type=submit], button[form]').forEach(b => { b.disabled = true; b.title = 'Üyelik süren doldu'; });
document.querySelectorAll('form[method=post]').forEach(f => f.addEventListener('submit', e => { e.preventDefault(); location = 'uyelik.php'; }));
</script><?php endif; ?>
<script>
// Panel açık kaldıkça oturumu canlı tut (5 dakikada bir)
setInterval(() => { fetch('<?= url('canli.php') ?>', { credentials: 'same-origin', cache: 'no-store' }).catch(() => {}); }, 5 * 60 * 1000);
</script>
</body>
</html>
<?php
}

/** Son N günün günlük sayılarını [tarih => adet] olarak döndürür. */
function gunluk(string $sql, array $params, int $gun = 7): array
{
    $out = [];
    for ($i = $gun - 1; $i >= 0; $i--) $out[date('Y-m-d', strtotime("-$i day"))] = 0;
    foreach (rows($sql, $params) as $r) if (isset($out[$r['tarih']])) $out[$r['tarih']] = (int)$r['n'];
    return $out;
}

function grafik(array $gunluk): string
{
    $gunler = ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'];
    $max = max(1, ...array_values($gunluk));
    $enYuksek = array_search(max($gunluk), $gunluk, true);
    $bars = $labels = '';
    foreach ($gunluk as $t => $n) {
        $h = $n ? max(6, round($n / $max * 100)) : 3;
        $bars .= '<div class="' . ($t === $enYuksek && $n ? 'hi' : '') . '" style="height:' . $h . '%" title="' . $n . '"><span>' . $n . '</span></div>';
        $labels .= '<span>' . $gunler[(int)date('w', strtotime($t))] . '</span>';
    }
    return '<div class="chart">' . $bars . '</div><div class="xlab">' . $labels . '</div>';
}

function degisim(int $simdi, int $once): string
{
    if ($once === 0) return $simdi ? '<span class="up">yeni</span>' : '<span class="muted">—</span>';
    $d = (int)round(($simdi - $once) / $once * 100);
    return $d >= 0 ? '<span class="up">▲ %' . $d . '</span>' : '<span class="down">▼ %' . abs($d) . '</span>';
}

function durum_pill(string $d): string
{
    $map = [
        'beklemede' => ['p-amber', 'Onay bekliyor'], 'aktif' => ['p-green', 'Aktif'], 'askida' => ['p-red', 'Askıda'], 'reddedildi' => ['p-red', 'Reddedildi'],
        'yayinda' => ['p-green', 'Yayında'], 'gizli' => ['p-red', 'Gizli'],
        'yeni' => ['p-amber', 'Yeni'], 'goruldu' => ['p-blue', 'Görüldü'], 'yanitlandi' => ['p-green', 'Yanıtlandı'], 'gorusuldu' => ['p-green', 'Görüşüldü'],
    ];
    [$c, $t] = $map[$d] ?? ['p-blue', $d];
    return '<span class="pill ' . $c . '">' . $t . '</span>';
}
