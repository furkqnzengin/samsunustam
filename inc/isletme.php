<?php
declare(strict_types=1);
// İşletme modülü: cari bakiye, kasa-banka, ürün/stok, alış-satış-teklif, randevu yardımcıları.
// inc/servis.php tarafından yüklenir.

const BELGE_TURLERI = [
    'satis' => ['Satış', 'Satışlar', '🧾'],
    'alis' => ['Alış', 'Alışlar', '📦'],
    'teklif' => ['Teklif', 'Teklifler', '📝'],
];
const TEKLIF_DURUMLARI = ['bekliyor' => ['Yanıt bekliyor', 'p-amber'], 'onaylandi' => ['Onaylandı', 'p-green'], 'reddedildi' => ['Reddedildi', 'p-red'], 'donustu' => ['Satışa/servise çevrildi', 'p-blue']];
const HESAP_TURLERI = ['kasa' => ['Nakit kasa', '💵'], 'banka' => ['Banka hesabı', '🏦'], 'pos' => ['POS / kredi kartı', '💳']];
const RANDEVU_DURUMLARI = ['bekliyor' => ['Bekleniyor', 'p-blue'], 'geldi' => ['Geldi', 'p-green'], 'gelmedi' => ['Gelmedi', 'p-red'], 'iptal' => ['İptal', 'p-red']];
const URUN_KATEGORI_ORNEK = ['Yağlar', 'Filtreler', 'Fren sistemi', 'Elektrik', 'Lastik', 'Akü', 'Yedek parça', 'Sarf malzeme', 'İşçilik'];
const VIRMAN = 'Virman';

/* ---------- Cari bakiye ----------
 * Pozitif bakiye = müşteri bize borçlu (alacağımız); negatif = biz borçluyuz (ör. tedarikçiye).
 * açılış (devir) + servisler − servis tahsilatları + satışlar − alışlar − cari tahsilatlar + cari ödemeler */
function cari_bakiye_sql(string $mid = 'm.id', string $acilis = 'm.acilis_bakiye'): string
{
    $st = servis_tutar_sql(); $so = servis_odenen_sql(); $bt = belge_tutar_sql();
    return "($acilis
        + COALESCE((SELECT SUM($st - $so) FROM servisler s WHERE s.musteri_id = $mid AND s.durum <> 'iptal'), 0)
        + COALESCE((SELECT SUM(IF(b.tur = 'satis', 1, -1) * $bt) FROM belgeler b WHERE b.musteri_id = $mid AND b.tur IN ('satis','alis')), 0)
        - COALESCE((SELECT SUM(IF(kh.tur = 'gelir', kh.tutar, -kh.tutar)) FROM kasa kh WHERE kh.musteri_id = $mid), 0))";
}

/** Bakiyeyi "Borçlu / Alacaklı" etiketiyle gösterir. */
function bakiye_goster(float $b, bool $kisa = false): string
{
    if (abs($b) < 0.01) return '<span class="muted">0,00 ₺</span>';
    return $b > 0 ? '<b class="down">' . para($b) . '</b>' . ($kisa ? '' : ' <small class="muted">borçlu</small>')
                  : '<b class="up">' . para(-$b) . '</b>' . ($kisa ? '' : ' <small class="muted">alacaklı</small>');
}

/** Müşterinin hesap ekstresi: tarih sıralı hareketler ve yürüyen bakiye. */
function cari_ekstre(array $m): array
{
    $mid = (int)$m['id'];
    $st = servis_tutar_sql(); $bt = belge_tutar_sql();
    $h = [];
    if (abs((float)$m['acilis_bakiye']) > 0.009) $h[] = ['tarih' => substr((string)$m['olusturma'], 0, 10), 'tur' => 'Devir (açılış bakiyesi)', 'link' => '', 'borc' => max(0, (float)$m['acilis_bakiye']), 'alacak' => max(0, -(float)$m['acilis_bakiye'])];
    foreach (rows("SELECT s.id, s.no, s.baslik, DATE(s.giris_tarihi) t, $st AS tutar FROM servisler s WHERE s.musteri_id = ? AND s.durum <> 'iptal'", [$mid]) as $r)
        $h[] = ['tarih' => $r['t'], 'tur' => 'Servis #' . $r['no'] . ' · ' . $r['baslik'], 'link' => 'servis-kayit.php?id=' . $r['id'], 'borc' => (float)$r['tutar'], 'alacak' => 0];
    foreach (rows("SELECT o.tutar, o.tarih, o.yontem, s.no, s.id FROM servis_odemeleri o JOIN servisler s ON s.id = o.servis_id WHERE s.musteri_id = ? AND s.durum <> 'iptal'", [$mid]) as $r)
        $h[] = ['tarih' => $r['tarih'], 'tur' => 'Tahsilat · Servis #' . $r['no'] . ' (' . (ODEME_YONTEMLERI[$r['yontem']] ?? '') . ')', 'link' => 'servis-kayit.php?id=' . $r['id'], 'borc' => 0, 'alacak' => (float)$r['tutar']];
    foreach (rows("SELECT b.id, b.tur, b.no, b.tarih, $bt AS tutar FROM belgeler b WHERE b.musteri_id = ? AND b.tur IN ('satis','alis')", [$mid]) as $r)
        $h[] = ['tarih' => $r['tarih'], 'tur' => BELGE_TURLERI[$r['tur']][0] . ' #' . $r['no'], 'link' => 'belge.php?id=' . $r['id'],
            'borc' => $r['tur'] === 'satis' ? (float)$r['tutar'] : 0, 'alacak' => $r['tur'] === 'alis' ? (float)$r['tutar'] : 0];
    foreach (rows('SELECT k.* FROM kasa k WHERE k.musteri_id = ?', [$mid]) as $r)
        $h[] = ['tarih' => $r['tarih'], 'tur' => ($r['tur'] === 'gelir' ? 'Tahsilat' : 'Ödeme') . ($r['aciklama'] ? ' · ' . $r['aciklama'] : ''), 'link' => $r['belge_id'] ? 'belge.php?id=' . $r['belge_id'] : '',
            'borc' => $r['tur'] === 'gider' ? (float)$r['tutar'] : 0, 'alacak' => $r['tur'] === 'gelir' ? (float)$r['tutar'] : 0];
    usort($h, fn($a, $b) => strcmp($a['tarih'], $b['tarih']));
    $b = 0.0;
    foreach ($h as &$r) { $b += $r['borc'] - $r['alacak']; $r['bakiye'] = round($b, 2); }
    return $h;
}

/* ---------- Kasa & bankalar ---------- */

/** Ustanın varsayılan nakit kasasını döndürür (yoksa oluşturur) ve hesabı boş eski hareketleri ona bağlar. */
function varsayilan_hesap(int $uid): int
{
    $id = (int)val("SELECT id FROM hesaplar WHERE usta_id = ? AND tur = 'kasa' ORDER BY aktif DESC, id LIMIT 1", [$uid]);
    if (!$id) {
        q("INSERT INTO hesaplar (usta_id, ad, tur) VALUES (?, 'Nakit Kasa', 'kasa')", [$uid]);
        $id = (int)db()->lastInsertId();
    }
    q('UPDATE kasa SET hesap_id = ? WHERE usta_id = ? AND hesap_id IS NULL', [$id, $uid]);
    q('UPDATE servis_odemeleri o JOIN servisler s ON s.id = o.servis_id SET o.hesap_id = ? WHERE s.usta_id = ? AND o.hesap_id IS NULL AND o.aktarim_id IS NULL', [$id, $uid]); // aktarılan eski ödemeler kasaya girmez
    return $id;
}

function hesap_listesi(int $uid, bool $sadeceAktif = true): array
{
    varsayilan_hesap($uid);
    return rows('SELECT h.*, ' . hesap_bakiye_sql() . ' AS bakiye FROM hesaplar h WHERE h.usta_id = ?' . ($sadeceAktif ? ' AND h.aktif = 1' : '') . " ORDER BY FIELD(h.tur,'kasa','banka','pos'), h.id", [$uid]);
}

function hesap_bakiye_sql(): string
{
    return "(h.acilis + COALESCE((SELECT SUM(IF(k.tur = 'gelir', k.tutar, -k.tutar)) FROM kasa k WHERE k.hesap_id = h.id), 0)
        + COALESCE((SELECT SUM(o.tutar) FROM servis_odemeleri o WHERE o.hesap_id = h.id), 0))";
}

/** Hesap seçimi kutusu. Ödeme yöntemine göre JS ile önerilen hesap seçilir. */
function hesap_sec(string $ad, array $hesaplar, ?int $secili = null, string $form = ''): string
{
    $h = '<select class="inp" name="' . e($ad) . '"' . ($form ? ' form="' . e($form) . '"' : '') . '>';
    foreach ($hesaplar as $x) $h .= '<option value="' . $x['id'] . '" data-tur="' . $x['tur'] . '"' . ((int)$x['id'] === $secili ? ' selected' : '') . '>' . HESAP_TURLERI[$x['tur']][1] . ' ' . e($x['ad']) . '</option>';
    return $h . '</select>';
}

function hesap_dogrula(int $uid, int $hid): int
{
    return $hid && val('SELECT id FROM hesaplar WHERE id = ? AND usta_id = ?', [$hid, $uid]) ? $hid : varsayilan_hesap($uid);
}

/** Ödeme yöntemi değişince uygun hesabı seçen küçük betik (yontem select'i ve hesap select'i adlarıyla). */
function hesap_yontem_js(string $yontem, string $hesap): string
{
    return '<script>(function(){const y=document.querySelector(\'[name="' . $yontem . '"]\'),h=document.querySelector(\'[name="' . $hesap . '"]\');if(!y||!h)return;'
        . 'y.addEventListener("change",()=>{const ist={nakit:"kasa",kart:"pos",havale:"banka"}[y.value];const o=[...h.options].find(o=>o.dataset.tur===ist);if(o)h.value=o.value;});})();</script>';
}

/* ---------- Alış / satış / teklif belgeleri ---------- */

function belge_tutar_sql(string $b = 'b'): string
{
    return "(SELECT ROUND(IF(SUM(k.adet * k.birim_fiyat) > 0, SUM(k.adet * k.birim_fiyat * (1 + COALESCE(k.kdv, 0) / 100)) * (SUM(k.adet * k.birim_fiyat) - LEAST(SUM(k.adet * k.birim_fiyat), $b.iskonto)) / SUM(k.adet * k.birim_fiyat), 0), 2) FROM belge_kalemleri k WHERE k.belge_id = $b.id)";
}

function belge_odenen_sql(string $b = 'b'): string
{
    return "(SELECT COALESCE(SUM(k.tutar), 0) FROM kasa k WHERE k.belge_id = $b.id)";
}

function belge_hesap(array $b, array $kalemler, array $odemeler): array
{
    return servis_hesap(['kdv' => 0, 'iskonto' => $b['iskonto']], $kalemler, $odemeler);
}

function belge_sonraki_no(int $uid, string $tur): int
{
    return (int)val('SELECT COALESCE(MAX(no), 0) + 1 FROM belgeler WHERE usta_id = ? AND tur = ?', [$uid, $tur]);
}

function belge_durum_pill(array $b, float $kalan = 0): string
{
    if ($b['tur'] === 'teklif') { [$ad, $c] = TEKLIF_DURUMLARI[$b['durum'] ?? 'bekliyor']; return '<span class="pill ' . $c . '">' . e($ad) . '</span>'; }
    if ($kalan > 0.009) return '<span class="pill p-amber">' . ($b['tur'] === 'alis' ? 'Ödenecek ' : 'Kalan ') . e(para($kalan)) . '</span>';
    return '<span class="pill p-green">' . ($b['tur'] === 'alis' ? 'Ödendi' : 'Tahsil edildi') . '</span>';
}

/* ---------- Ürün / stok ---------- */

function stok_sql(string $u = 'u'): string
{
    return "(SELECT COALESCE(SUM(sh.miktar), 0) FROM stok_hareketleri sh WHERE sh.urun_id = $u.id)";
}

/** Ürün seçimi için kalem editörüne verilen liste (ad, kod, fiyatlar, KDV, birim, stok). */
function urun_secim_listesi(int $uid): array
{
    return rows('SELECT u.id, u.ad, u.kod, u.tur, u.birim, u.alis_fiyat, u.satis_fiyat, u.kdv, u.stok_takip, ' . stok_sql() . ' AS stok FROM urunler u WHERE u.usta_id = ? AND u.aktif = 1 ORDER BY u.ad LIMIT 3000', [$uid]);
}

/** Kalemlerdeki ürün kimliklerini bu ustanın ürünleriyle sınırlar. */
function kalem_urunleri_dogrula(array $kalemler, int $uid): array
{
    $ids = array_filter(array_column($kalemler, 'urun_id'));
    $gecerli = $ids ? array_column(rows('SELECT id FROM urunler WHERE usta_id = ? AND id IN (' . implode(',', array_map('intval', $ids)) . ')', [$uid]), 'id') : [];
    foreach ($kalemler as &$k) if (!in_array((int)($k['urun_id'] ?? 0), array_map('intval', $gecerli), true)) $k['urun_id'] = null;
    return $kalemler;
}

/** Servisin parça kalemlerinden stok düşer (her kayıtta baştan hesaplanır). */
function stok_senkron_servis(int $sid): void
{
    q('DELETE FROM stok_hareketleri WHERE servis_id = ?', [$sid]);
    $s = row('SELECT usta_id, no, durum, DATE(giris_tarihi) t FROM servisler WHERE id = ?', [$sid]);
    if (!$s || $s['durum'] === 'iptal') return;
    foreach (rows('SELECT k.urun_id, SUM(k.adet) adet FROM servis_kalemleri k JOIN urunler u ON u.id = k.urun_id AND u.stok_takip = 1 WHERE k.servis_id = ? GROUP BY k.urun_id', [$sid]) as $k)
        q("INSERT INTO stok_hareketleri (usta_id, urun_id, miktar, kaynak, servis_id, tarih, aciklama) VALUES (?,?,?, 'servis', ?, ?, ?)", [$s['usta_id'], $k['urun_id'], -(float)$k['adet'], $sid, $s['t'], 'Servis #' . $s['no']]);
}

/** Satışta stok düşer, alışta artar; teklif stoğu etkilemez. */
function stok_senkron_belge(int $bid): void
{
    q('DELETE FROM stok_hareketleri WHERE belge_id = ?', [$bid]);
    $b = row('SELECT * FROM belgeler WHERE id = ?', [$bid]);
    if (!$b || $b['tur'] === 'teklif') return;
    $isaret = $b['tur'] === 'alis' ? 1 : -1;
    foreach (rows('SELECT k.urun_id, SUM(k.adet) adet FROM belge_kalemleri k JOIN urunler u ON u.id = k.urun_id AND u.stok_takip = 1 WHERE k.belge_id = ? GROUP BY k.urun_id', [$bid]) as $k)
        q('INSERT INTO stok_hareketleri (usta_id, urun_id, miktar, kaynak, belge_id, tarih, aciklama) VALUES (?,?,?,?,?,?,?)', [$b['usta_id'], $k['urun_id'], $isaret * (float)$k['adet'], $b['tur'], $bid, $b['tarih'], BELGE_TURLERI[$b['tur']][0] . ' #' . $b['no']]);
}

function miktar_fmt(float|string $n): string
{
    $n = (float)$n;
    return floor($n) == $n ? number_format($n, 0, ',', '.') : rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
}

/* ---------- Cari seçimi (müşteri / tedarikçi) ---------- */

/** Belgelerde ve tahsilatlarda müşteri arama kutusu (musteri-ara.php ile). */
function cari_sec(?array $m, string $etiket = 'Müşteri / tedarikçi', bool $zorunlu = false): string
{
    $id = 'cs' . bin2hex(random_bytes(3));
    $ad = $m ? ($m['unvan'] ?: $m['ad_soyad']) : '';
    return '<span class="carisec oneri" id="' . $id . '" style="position:relative;display:block">'
        . '<input type="hidden" name="musteri_id" value="' . ($m ? (int)$m['id'] : '') . '">'
        . '<input class="inp" data-ara placeholder="' . e($etiket) . ' ara: ad, ünvan, telefon…" autocomplete="off" value="' . e($ad) . '"' . ($zorunlu ? ' required' : '') . '>'
        . '<span class="oneri-liste" hidden></span></span>'
        . '<script>(function(){const k=document.getElementById("' . $id . '"),h=k.querySelector("[name=musteri_id]"),i=k.querySelector("[data-ara]"),l=k.querySelector(".oneri-liste");let z;'
        . 'i.addEventListener("input",()=>{h.value="";clearTimeout(z);const q=i.value.trim();if(q.length<2){l.hidden=true;return;}'
        . 'z=setTimeout(async()=>{const d=await (await fetch("musteri-ara.php?q="+encodeURIComponent(q))).json();l.hidden=false;'
        . 'l.innerHTML=d.length?d.map(x=>`<a href="#" data-id="${x.id}" data-ad="${x.ad.replace(/"/g,"&quot;")}"><b>${x.ad.replace(/</g,"&lt;")}</b><small>${x.alt.replace(/</g,"&lt;")}</small></a>`).join(""):"<a>Bulunamadı. Önce Müşteri Kartları\'ndan ekleyin.</a>";},250);});'
        . 'l.addEventListener("click",e=>{const a=e.target.closest("a[data-id]");e.preventDefault();if(!a)return;h.value=a.dataset.id;i.value=a.dataset.ad;l.hidden=true;i.dispatchEvent(new Event("cariSecildi",{bubbles:true}));});'
        . 'document.addEventListener("click",e=>{if(!k.contains(e.target))l.hidden=true;});'
        . 'i.form&&i.form.addEventListener("submit",e=>{if(i.value.trim()&&!h.value){e.preventDefault();alert("Listeden bir kayıt seçin.");i.focus();}});})();</script>';
}

function cari_dogrula(int $uid, int $mid): ?array
{
    return $mid ? row('SELECT * FROM musteriler WHERE id = ? AND usta_id = ?', [$mid, $uid]) : null;
}

/* ---------- Tarih dilimleri ---------- */

/** Liste filtreleri için dönem → [başlangıç, bitiş] (Y-m-d). */
function donem_araligi(string $d, string $bas = '', string $bit = ''): array
{
    $gecerli = fn($t) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) ? $t : null;
    return match ($d) {
        'bugun' => [date('Y-m-d'), date('Y-m-d')],
        'hafta' => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))],
        'gecenay' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
        'yil' => [date('Y-01-01'), date('Y-12-31')],
        'tumu' => [null, null],
        'aralik' => [$gecerli($bas), $gecerli($bit)],
        default => [date('Y-m-01'), date('Y-m-t')],
    };
}

function donem_linkleri(string $aktif, callable $qs, array $donemler = ['bugun' => 'Bugün', 'hafta' => 'Bu hafta', 'ay' => 'Bu ay', 'gecenay' => 'Geçen ay', 'yil' => 'Bu yıl', 'tumu' => 'Tümü']): string
{
    $h = '<span class="tarihler">';
    foreach ($donemler as $k => $ad) $h .= '<a class="' . ($aktif === $k ? 'on' : '') . '" href="' . e($qs(['d' => $k, 'bas' => '', 'bit' => ''])) . '">' . $ad . '</a>';
    return $h . '</span>';
}
