<?php
declare(strict_types=1);
// Eski verileri yükle: Excel / CSV okuma, sütun eşleştirme, müşteri + araç + bakiye ve ürün/stok aktarımı.
// Desteklenen dosyalar: .xlsx, .csv/.txt (; , sekme), .xls olarak kaydedilmiş HTML tablo, Excel 2003 XML.

const AKTAR_MAKS_SATIR = 20000;
const AKTAR_MAKS_MB = 15;

/** Aktarım alanları: anahtar => [etiket, eşanlamlı başlıklar, grup] */
function aktar_alanlari(string $tur): array
{
    if ($tur === 'servis') return [
        'eski_no' => ['Servis kayıt no', ['servis kayıt no', 'servis kayit no', 'kayıt no', 'servis no', 'iş emri no', 'iş emri', 'fiş no', 'kayıt numarası'], 'Servis'],
        'giris' => ['Servise giriş tarihi', ['servise giriş tarihi', 'giriş tarihi', 'giriş', 'kabul tarihi', 'geliş tarihi', 'tarih'], 'Servis'],
        'teslim' => ['Teslim tarihi', ['teslim tarihi', 'çıkış tarihi', 'teslim', 'bitiş tarihi'], 'Servis'],
        'durum' => ['Servis durumu', ['servis durumu', 'durum', 'durumu'], 'Servis'],
        'teknisyen' => ['Teknisyen', ['servis teknisyeni', 'teknisyen', 'usta', 'personel'], 'Servis'],
        'danisman' => ['Servis danışmanı', ['servis danışmanı', 'danışman', 'servis danismani'], 'Servis'],
        'km' => ['Kilometre', ['km', 'kilometre', 'giriş km'], 'Servis'],
        'sikayet' => ['Müşteri şikayeti / talebi', ['şikayet', 'müşteri şikayeti', 'müşteri talebi', 'talep', 'arıza'], 'Servis'],
        'yapilan' => ['Yapılan işlemler', ['yapılan işlemler', 'yapılan işlem', 'yapılanlar', 'işlemler', 'açıklama'], 'Servis'],
        'toplam' => ['Toplam tutar', ['toplam tutar', 'toplam tutar (₺)', 'genel toplam', 'tutar', 'toplam', 'ücret'], 'Tutar'],
        'odenen' => ['Ödenen / tahsil edilen', ['ödenen', 'tahsil edilen', 'ödenen tutar', 'tahsilat'], 'Tutar'],
        'kalan' => ['Kalan', ['kalan', 'kalan tutar', 'bakiye', 'kalan borç'], 'Tutar'],
        'ad_soyad' => ['Müşteri', ['müşteri', 'musteri', 'müşteri adı', 'müşteri adı soyadı', 'cari', 'cari adı', 'ad soyad'], 'Müşteri ve araç'],
        'telefon' => ['Telefon', ['telefon', 'tel', 'gsm', 'cep', 'cep telefonu'], 'Müşteri ve araç'],
        'plaka' => ['Plaka', ['plaka', 'plaka no', 'araç plakası'], 'Müşteri ve araç'],
        'arac_model' => ['Araç marka / model', ['araç seri modeli', 'araç modeli', 'araç', 'marka model', 'seri modeli', 'model'], 'Müşteri ve araç'],
    ];
    if ($tur === 'urun') return [
        'ad' => ['Ürün / hizmet adı', ['ürün adı', 'urun adi', 'stok adı', 'stok adi', 'ürün', 'urun', 'malzeme', 'malzeme adı', 'hizmet adı', 'ad', 'adı', 'tanım', 'tanımı', 'ürün tanımı', 'stok', 'parça adı'], 'Ürün'],
        'kod' => ['Stok kodu', ['stok kodu', 'kod', 'kodu', 'ürün kodu', 'malzeme kodu', 'parça no', 'parça kodu', 'oem', 'oem no', 'ref', 'referans'], 'Ürün'],
        'barkod' => ['Barkod', ['barkod', 'barcode', 'ean'], 'Ürün'],
        'kategori' => ['Kategori / grup', ['kategori', 'grup', 'grubu', 'stok grubu', 'ürün grubu', 'marka'], 'Ürün'],
        'birim' => ['Birim', ['birim', 'ölçü birimi', 'birimi'], 'Ürün'],
        'tur' => ['Ürün mü hizmet mi', ['tür', 'tip', 'stok türü', 'ürün tipi'], 'Ürün'],
        'stok' => ['Stok miktarı', ['stok miktarı', 'miktar', 'mevcut', 'kalan miktar', 'eldeki', 'stok adedi', 'adet', 'bakiye miktar', 'stok'], 'Stok ve fiyat'],
        'kritik' => ['Kritik stok', ['kritik stok', 'min stok', 'minimum stok', 'asgari stok', 'kritik'], 'Stok ve fiyat'],
        'alis' => ['Alış fiyatı', ['alış fiyatı', 'alis fiyati', 'alış', 'alis', 'maliyet', 'geliş fiyatı', 'alış fiyat', 'son alış fiyatı'], 'Stok ve fiyat'],
        'satis' => ['Satış fiyatı', ['satış fiyatı', 'satis fiyati', 'satış', 'satis', 'fiyat', 'fiyatı', 'liste fiyatı', 'perakende fiyat', 'etiket fiyatı', 'birim fiyat'], 'Stok ve fiyat'],
        'kdv' => ['KDV %', ['kdv', 'kdv oranı', 'kdv %', 'kdv%', 'vergi oranı'], 'Stok ve fiyat'],
        'raf' => ['Raf / yer', ['raf', 'raf no', 'yer', 'depo yeri', 'lokasyon', 'konum'], 'Stok ve fiyat'],
    ];
    return [
        'ad_soyad' => ['Ad soyad / müşteri adı', ['ad soyad', 'adı soyadı', 'adi soyadi', 'ad soyadı', 'müşteri', 'musteri', 'müşteri adı', 'musteri adi', 'müşteri adı soyadı', 'cari', 'cari adı', 'cari adi', 'cari hesap', 'cari hesap adı', 'isim', 'isim soyisim', 'ad', 'adı', 'name', 'hesap adı', 'yetkili'], 'Müşteri'],
        'unvan' => ['Ticari ünvan', ['ünvan', 'unvan', 'ünvanı', 'firma', 'firma adı', 'şirket', 'şirket adı', 'ticari ünvan', 'cari ünvan', 'cari ünvanı'], 'Müşteri'],
        'telefon' => ['Telefon', ['telefon', 'tel', 'gsm', 'cep', 'cep telefonu', 'cep tel', 'mobil', 'telefon 1', 'tel1', 'telefon1', 'phone', 'cep no', 'telefon no'], 'Müşteri'],
        'telefon2' => ['2. telefon', ['telefon 2', 'tel2', 'telefon2', 'iş telefonu', 'ev telefonu', 'sabit telefon', 'diğer telefon'], 'Müşteri'],
        'eposta' => ['E-posta', ['e-posta', 'eposta', 'email', 'e-mail', 'mail', 'e posta'], 'Müşteri'],
        'tc_vkn' => ['TC / vergi no', ['tc', 'tc no', 'tc kimlik', 'tc kimlik no', 'tckn', 'vergi no', 'vergi numarası', 'vkn', 'tc/vkn', 'vergi/tc no', 'tc / vergi no', 'vergi no/tc', 'tc vergi no'], 'Müşteri'],
        'vergi_dairesi' => ['Vergi dairesi', ['vergi dairesi', 'v.d.', 'vd', 'vergi d.'], 'Müşteri'],
        'adres' => ['Adres', ['adres', 'açık adres', 'adres 1', 'fatura adresi', 'adresi'], 'Müşteri'],
        'ilce' => ['İlçe', ['ilçe', 'ilce', 'semt'], 'Müşteri'],
        'sehir' => ['İl / şehir', ['il', 'şehir', 'sehir', 'city'], 'Müşteri'],
        'etiket' => ['Etiket / grup', ['grup', 'etiket', 'cari grubu', 'müşteri grubu', 'kategori', 'sınıf', 'grubu'], 'Müşteri'],
        'cari_tur' => ['Müşteri / tedarikçi', ['cari türü', 'cari tipi', 'cari tür', 'hesap türü', 'müşteri tipi'], 'Müşteri'],
        'aciklama' => ['Açıklama / not', ['açıklama', 'aciklama', 'not', 'notlar', 'özel not', 'notu'], 'Müşteri'],
        'bakiye' => ['Bakiye (tek sütun)', ['bakiye', 'kalan', 'net bakiye', 'bakiye tutarı', 'güncel bakiye', 'toplam bakiye', 'cari bakiye', 'bakiyesi', 'kalan borç', 'açık hesap'], 'Borç / alacak'],
        'borc' => ['Borç', ['borç', 'borc', 'borç bakiye', 'borç bakiyesi', 'toplam borç', 'borç tutarı', 'borçlu'], 'Borç / alacak'],
        'alacak' => ['Alacak', ['alacak', 'alacak bakiye', 'alacak bakiyesi', 'toplam alacak', 'alacak tutarı', 'alacaklı'], 'Borç / alacak'],
        'bakiye_yon' => ['Bakiye yönü (B / A)', ['b/a', 'b / a', 'bakiye durumu', 'borç/alacak', 'yön', 'bakiye yönü', 'durum'], 'Borç / alacak'],
        'plaka' => ['Plaka', ['plaka', 'plaka no', 'araç plakası', 'plakası', 'plate'], 'Araç / cihaz'],
        'marka' => ['Marka', ['marka', 'araç markası', 'markası'], 'Araç / cihaz'],
        'seri' => ['Seri (araç)', ['seri', 'araç serisi'], 'Araç / cihaz'],
        'model' => ['Model', ['model', 'araç modeli', 'tip/model', 'modeli', 'model / paket'], 'Araç / cihaz'],
        'yil' => ['Model yılı', ['yıl', 'yil', 'model yılı', 'model yili', 'üretim yılı', 'yılı'], 'Araç / cihaz'],
        'renk' => ['Renk', ['renk', 'rengi'], 'Araç / cihaz'],
        'yakit' => ['Yakıt', ['yakıt', 'yakit', 'yakıt tipi', 'yakıt türü'], 'Araç / cihaz'],
        'vites' => ['Vites', ['vites', 'vites tipi', 'şanzıman'], 'Araç / cihaz'],
        'sasi' => ['Şasi no', ['şasi', 'şasi no', 'sasi', 'sasi no', 'vin', 'şase no', 'şasi numarası'], 'Araç / cihaz'],
        'motor_no' => ['Motor no', ['motor no', 'motor numarası', 'motor'], 'Araç / cihaz'],
        'km' => ['Son kilometre', ['km', 'kilometre', 'son km', 'km bilgisi'], 'Araç / cihaz'],
        'muayene' => ['Muayene bitiş', ['muayene', 'muayene tarihi', 'muayene bitiş', 'muayene bitis'], 'Araç / cihaz'],
        'trafik' => ['Trafik sigortası bitiş', ['trafik sigortası', 'sigorta bitiş', 'sigorta bitiş tarihi', 'trafik sigortası bitiş', 'trafik'], 'Araç / cihaz'],
        'motor_gucu' => ['Motor gücü', ['motor gücü', 'motor gucu', 'beygir', 'hp', 'güç'], 'Araç / cihaz'],
        'motor_hacmi' => ['Motor hacmi', ['motor hacmi', 'silindir hacmi', 'cc'], 'Araç / cihaz'],
        'bakim_tarih' => ['Sonraki bakım tarihi', ['sonraki bakım tarihi', 'bakım tarihi'], 'Araç / cihaz'],
        'bakim_km' => ['Sonraki bakım km', ['sonraki bakım km', 'bakım km'], 'Araç / cihaz'],
        'kasko' => ['Kasko bitiş', ['kasko', 'kasko bitiş'], 'Araç / cihaz'],
        'cihaz' => ['Cihaz türü', ['cihaz', 'cihaz türü', 'cihaz tipi', 'ürün türü'], 'Araç / cihaz'],
        'seri_no' => ['Cihaz seri no', ['seri no', 'seri numarası', 'serial', 'seri no.'], 'Araç / cihaz'],
    ];
}

function aktar_baslik_norm(string $s): string
{
    $s = tr_lower(trim($s));
    $s = preg_replace('/[\x{00A0}\s_]+/u', ' ', $s);
    $s = preg_replace('/[^\p{L}\p{N}\/% .\-]/u', '', $s);
    return trim(preg_replace('/\s+/', ' ', rtrim($s, ' .:')));
}

/** Başlıklara göre otomatik eşleştirme: [sütun indeksi => alan] */
function aktar_otomatik_eslestir(array $basliklar, string $tur): array
{
    $alanlar = aktar_alanlari($tur);
    $esles = [];
    $kullanilan = [];
    // 1) Tam eşleşme
    foreach ($basliklar as $i => $b) {
        $n = aktar_baslik_norm((string)$b);
        if ($n === '') continue;
        foreach ($alanlar as $k => [, $es]) {
            if (isset($kullanilan[$k])) continue;
            if ($n === aktar_baslik_norm($k) || in_array($n, array_map('aktar_baslik_norm', $es), true)) { $esles[$i] = $k; $kullanilan[$k] = true; break; }
        }
    }
    // 2) İçerir (uzun eşanlamlılar önce)
    foreach ($basliklar as $i => $b) {
        if (isset($esles[$i])) continue;
        $n = aktar_baslik_norm((string)$b);
        if (mb_strlen($n) < 3) continue;
        $aday = null; $uzunluk = 0;
        foreach ($alanlar as $k => [, $es]) {
            if (isset($kullanilan[$k])) continue;
            foreach ($es as $e) {
                $e = aktar_baslik_norm($e);
                if (mb_strlen($e) >= 4 && str_contains($n, $e) && mb_strlen($e) > $uzunluk) { $aday = $k; $uzunluk = mb_strlen($e); }
            }
        }
        if ($aday) { $esles[$i] = $aday; $kullanilan[$aday] = true; }
    }
    ksort($esles);
    return $esles;
}

/* ---------- Dosya okuma ---------- */

/** Yüklenen dosyayı satırlara (string dizileri) çevirir. Hata durumunda RuntimeException. */
function tablo_oku(string $yol, string $adi): array
{
    $ext = strtolower(pathinfo($adi, PATHINFO_EXTENSION));
    $bas = (string)file_get_contents($yol, false, null, 0, 2048);
    if (str_starts_with($bas, "PK\x03\x04")) {
        if (in_array($ext, ['ods'], true)) throw new RuntimeException('OpenOffice (.ods) dosyası desteklenmiyor. Dosyayı Excel (.xlsx) olarak kaydedip tekrar yükleyin.');
        return xlsx_oku($yol);
    }
    if (str_starts_with($bas, "\xD0\xCF\x11\xE0")) {
        throw new RuntimeException('Bu dosya eski Excel 97-2003 (.xls) biçiminde. Excel\'de açıp "Farklı Kaydet → Excel Çalışma Kitabı (.xlsx)" ya da "CSV (virgülle ayrılmış)" seçerek kaydedin ve tekrar yükleyin.');
    }
    $metin = (string)file_get_contents($yol);
    $metin = metin_utf8($metin);
    $kirpik = ltrim($metin);
    if (stripos($kirpik, '<?xml') === 0 && str_contains($kirpik, 'urn:schemas-microsoft-com:office:spreadsheet')) return xml2003_oku($metin);
    if (str_starts_with($kirpik, '<') && preg_match('/<table/i', $metin)) return html_tablo_oku($metin);
    return csv_oku($metin);
}

/** UTF-8 değilse Windows-1254 (Türkçe) kabul edip çevirir; BOM'u atar. */
function metin_utf8(string $s): string
{
    if (str_starts_with($s, "\xEF\xBB\xBF")) return substr($s, 3);
    if (str_starts_with($s, "\xFF\xFE") || str_starts_with($s, "\xFE\xFF")) return (string)mb_convert_encoding($s, 'UTF-8', 'UTF-16');
    if (mb_check_encoding($s, 'UTF-8')) return $s;
    $c = @iconv('Windows-1254', 'UTF-8//IGNORE', $s);
    return $c !== false ? $c : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-9');
}

function csv_oku(string $metin): array
{
    $ilk = implode("\n", array_slice(preg_split('/\r\n|\r|\n/', $metin), 0, 10));
    $ayrac = ';'; $enCok = -1;
    foreach ([';', ',', "\t", '|'] as $a) { $n = substr_count($ilk, $a); if ($n > $enCok) { $enCok = $n; $ayrac = $a; } }
    $f = fopen('php://temp', 'r+');
    fwrite($f, $metin); rewind($f);
    $satirlar = [];
    while (($r = fgetcsv($f, 0, $ayrac, '"', '')) !== false) {
        if ($r === [null]) continue;
        $satirlar[] = array_map(fn($x) => trim((string)$x), $r);
        if (count($satirlar) > AKTAR_MAKS_SATIR + 50) break;
    }
    fclose($f);
    return $satirlar;
}

function html_tablo_oku(string $html): array
{
    $d = new DOMDocument();
    libxml_use_internal_errors(true);
    $d->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $out = [];
    foreach ($d->getElementsByTagName('tr') as $tr) {
        $r = [];
        foreach ($tr->childNodes as $td) if ($td instanceof DOMElement && in_array(strtolower($td->nodeName), ['td', 'th'], true)) {
            $r[] = trim(preg_replace('/\s+/u', ' ', $td->textContent));
            for ($i = 1; $i < (int)$td->getAttribute('colspan'); $i++) $r[] = '';
        }
        if ($r) $out[] = $r;
        if (count($out) > AKTAR_MAKS_SATIR + 50) break;
    }
    if (!$out) throw new RuntimeException('Dosyada tablo bulunamadı.');
    return $out;
}

function xml2003_oku(string $xml): array
{
    $x = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
    if (!$x) throw new RuntimeException('XML dosyası okunamadı.');
    $x->registerXPathNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');
    $out = [];
    foreach ($x->xpath('//ss:Worksheet[1]//ss:Row') as $row) {
        $r = []; $i = 0;
        foreach ($row->children('urn:schemas-microsoft-com:office:spreadsheet') as $cell) {
            $idx = (int)$cell->attributes('urn:schemas-microsoft-com:office:spreadsheet')['Index'];
            if ($idx) while ($i < $idx - 1) { $r[] = ''; $i++; }
            $r[] = trim((string)$cell->children('urn:schemas-microsoft-com:office:spreadsheet')->Data); $i++;
        }
        $out[] = $r;
    }
    return $out;
}

/** .xlsx: ilk çalışma sayfasını okur (paylaşılan metinler, satır içi metinler, sayılar, tarihler).
 *  Ad alanı önekli ("x:row") ve BOM'lu dosyaları da (bazı servis programlarının çıktıları) okur. */
const XLSX_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
const XLSX_REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

function xlsx_xml(?string $s): ?SimpleXMLElement
{
    if ($s === null) return null;
    $s = preg_replace('/^\xEF\xBB\xBF/', '', ltrim($s, "\xEF\xBB\xBF \r\n\t"));
    $x = @simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
    return $x === false ? null : $x;
}

/** Bir hücrenin / paylaşılan metnin düz yazısı (biçimli parçalar birleştirilir). */
function xlsx_metin(SimpleXMLElement $el): string
{
    $t = '';
    foreach ($el->xpath('.//*[local-name()="t"]') ?: [] as $p) {
        // Fonetik (rPh) içindekileri atla
        $ust = $p->xpath('ancestor::*[local-name()="rPh"]');
        if (!$ust) $t .= (string)$p;
    }
    return $t;
}

function xlsx_oku(string $yol): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Sunucuda ZIP desteği yok. Dosyayı CSV olarak kaydedip yükleyin.');
    $z = new ZipArchive();
    if ($z->open($yol) !== true) throw new RuntimeException('Excel dosyası açılamadı.');
    // Dosya adları büyük/küçük harf ve baştaki "/" farkı gözetmeden bulunur
    $adlar = [];
    for ($i = 0; $i < $z->numFiles; $i++) { $n = (string)$z->getNameIndex($i); $adlar[strtolower(ltrim($n, '/'))] = $n; }
    $oku = function (string $ad) use ($z, $adlar) { $g = $adlar[strtolower(ltrim($ad, '/'))] ?? null; if ($g === null) return null; $s = $z->getFromName($g); return $s === false ? null : $s; };
    // İlk sayfanın yolu
    $sayfa = null;
    $wb = xlsx_xml($oku('xl/workbook.xml'));
    $rels = xlsx_xml($oku('xl/_rels/workbook.xml.rels'));
    if ($wb !== null && $rels !== null) {
        $sh = $wb->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]');
        if ($sh) {
            $rid = (string)($sh[0]->attributes(XLSX_REL_NS)['id'] ?? '');
            foreach ($rels->xpath('//*[local-name()="Relationship"]') ?: [] as $r) if ((string)$r['Id'] === $rid) {
                $t = ltrim((string)$r['Target'], '/');
                $sayfa = str_starts_with(strtolower($t), 'xl/') ? $t : 'xl/' . $t;
            }
        }
    }
    if (!$sayfa || $oku($sayfa) === null) foreach ($adlar as $k => $n) if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $k)) { $sayfa = $n; break; }
    $paylasilan = [];
    if (($ss = xlsx_xml($oku('xl/sharedStrings.xml'))) !== null) foreach ($ss->xpath('//*[local-name()="si"]') ?: [] as $si) $paylasilan[] = xlsx_metin($si);
    // Tarih biçimli hücre stilleri
    $tarihStil = [];
    if (($st = xlsx_xml($oku('xl/styles.xml'))) !== null) {
        $ozel = [];
        foreach ($st->xpath('//*[local-name()="numFmts"]/*[local-name()="numFmt"]') ?: [] as $nf)
            if (preg_match('/[dy]/i', preg_replace('/"[^"]*"|\[[^\]]*\]/', '', (string)$nf['formatCode']))) $ozel[(int)$nf['numFmtId']] = true;
        $i = 0;
        foreach ($st->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?: [] as $xf) { $id = (int)$xf['numFmtId']; if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || isset($ozel[$id])) $tarihStil[$i] = true; $i++; }
    }
    $icerik = $sayfa ? $oku($sayfa) : null;
    $z->close();
    if ($icerik === null) throw new RuntimeException('Excel dosyasında çalışma sayfası bulunamadı.');
    $icerik = preg_replace('/^\xEF\xBB\xBF/', '', ltrim($icerik, "\xEF\xBB\xBF \r\n\t"));
    $r = new XMLReader();
    if (!$r->XML($icerik, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) throw new RuntimeException('Excel sayfası okunamadı.');
    $out = [];
    $sutun = fn(string $ref) => array_reduce(str_split(preg_replace('/[^A-Z]/', '', strtoupper($ref))), fn($a, $c) => $a * 26 + ord($c) - 64, 0) - 1;
    while (@$r->read()) {
        if ($r->nodeType !== XMLReader::ELEMENT || $r->localName !== 'row') continue;
        $satirNo = (int)$r->getAttribute('r');
        $node = xlsx_xml($r->readOuterXml());
        if ($node === null) continue; // (öneksiz çocukları olmayan öğe false sayılır; null ile kontrol edilir)
        $satir = [];
        foreach ($node->children(XLSX_NS)->c ?: ($node->c ?: []) as $c) {
            $ch = $c->children(XLSX_NS);
            $vEl = isset($ch->v) ? $ch->v : ($c->v ?? null);
            $v = $vEl !== null ? (string)$vEl : '';
            $at = $c->attributes(); // ad alanlı erişimden sonra öneksiz özellikler böyle okunur
            $tip = (string)($at['t'] ?? '');
            if ($tip === 's') $v = $paylasilan[(int)$v] ?? '';
            elseif ($tip === 'inlineStr') $v = xlsx_metin($c);
            elseif ($tip === 'b') $v = $v === '1' ? 'DOĞRU' : 'YANLIŞ';
            elseif (($tip === '' || $tip === 'n') && $v !== '' && is_numeric($v)) {
                if (isset($tarihStil[(int)($at['s'] ?? 0)]) && (float)$v > 1 && (float)$v < 80000) {
                    $ts = (int)round(((float)$v - 25569) * 86400);
                    $v = fmod((float)$v, 1.0) > 0.00001 ? gmdate('Y-m-d H:i', $ts) : gmdate('Y-m-d', $ts);
                } elseif (!str_contains(strtolower($v), 'e') && str_contains($v, '.')) $v = rtrim(rtrim(sprintf('%.6F', (float)$v), '0'), '.');
            }
            $i = isset($at['r']) ? $sutun((string)$at['r']) : count($satir);
            while (count($satir) < $i) $satir[] = '';
            $satir[$i] = trim($v);
        }
        if ($satirNo) while (count($out) < $satirNo - 1) $out[] = [];
        $out[] = $satir;
        if (count($out) > AKTAR_MAKS_SATIR + 50) break;
    }
    $r->close();
    return $out;
}

/** Başlık satırını bulur (ilk 15 satırda en çok dolu hücresi olan ve tanınan başlık içeren satır). */
function baslik_satiri_bul(array $satirlar, string $tur): int
{
    $en = 0; $puanEn = -1;
    foreach (array_slice($satirlar, 0, 15, true) as $i => $r) {
        $dolu = count(array_filter($r, fn($x) => trim((string)$x) !== ''));
        if ($dolu < 2) continue;
        $puan = count(aktar_otomatik_eslestir($r, $tur)) * 10 + $dolu;
        if ($puan > $puanEn) { $puanEn = $puan; $en = $i; }
    }
    return $en;
}

/* ---------- Değer çözümleme ---------- */

/** "1.234,56", "1,234.56", "-500", "(500)", "500 B", "750,00 A", "₺1.250" → [sayı, yön(B|A|null)] */
function sayi_coz(string $s): array
{
    $s = trim(str_replace(["\xC2\xA0", ' ', '₺', 'TL', 'TRY', 'tl'], '', $s));
    if ($s === '' || $s === '-') return [0.0, null];
    $yon = null;
    if (preg_match('/\(?(B|A|BORÇ|BORC|ALACAK)\)?$/ui', $s, $m)) { $yon = in_array(tr_upper($m[1]), ['A', 'ALACAK'], true) ? 'A' : 'B'; $s = trim(substr($s, 0, -strlen($m[0]))); }
    $neg = false;
    if (preg_match('/^\((.*)\)$/', $s, $m)) { $neg = true; $s = $m[1]; }
    if (str_starts_with($s, '-')) { $neg = true; $s = substr($s, 1); }
    if (str_ends_with($s, '-')) { $neg = true; $s = substr($s, 0, -1); }
    if (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) $n = (float)str_replace('.', '', $s); // 2.500 = iki bin beş yüz
    elseif (is_numeric($s)) $n = (float)$s;
    else {
        $v = strrpos($s, ','); $n2 = strrpos($s, '.');
        if ($v !== false && $n2 !== false) $s = $v > $n2 ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
        elseif ($v !== false) $s = preg_match('/^\d{1,3}(,\d{3})+$/', $s) ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        elseif ($n2 !== false && preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) $s = str_replace('.', '', $s);
        $n = is_numeric($s) ? (float)$s : 0.0;
    }
    return [round($neg ? -$n : $n, 2), $yon];
}

function tarih_coz(string $s): ?string
{
    $s = trim($s);
    if ($s === '') return null;
    if (is_numeric($s) && (float)$s > 20000 && (float)$s < 80000) return date('Y-m-d', (int)round(((float)$s - 25569) * 86400));
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
    if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2,4})/', $s, $m)) {
        $y = (int)$m[3] < 100 ? 2000 + (int)$m[3] : (int)$m[3];
        return checkdate((int)$m[2], (int)$m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]) : null;
    }
    return null;
}

/** "30.11.2026 10:22", "2026-11-30 10:22", Excel seri sayısı → "Y-m-d H:i:s" */
function tarih_saat_coz(string $s): ?string
{
    $s = trim($s);
    if ($s === '') return null;
    if (is_numeric($s) && (float)$s > 20000 && (float)$s < 80000) return gmdate('Y-m-d H:i:s', (int)round(((float)$s - 25569) * 86400));
    $t = tarih_coz($s);
    if (!$t) return null;
    return $t . (preg_match('/(\d{1,2}):(\d{2})(?::(\d{2}))?\s*$/', $s, $m) ? sprintf(' %02d:%02d:%02d', min(23, (int)$m[1]), min(59, (int)$m[2]), (int)($m[3] ?? 0)) : ' 09:00:00');
}

/** Türk plakasını boşluklu yazar: 55LJ273 → 55 LJ 273. Plaka biçiminde değilse olduğu gibi bırakır. */
function plaka_bicim(string $p): string
{
    $p = tr_upper(trim(preg_replace('/[\s,;.]+/u', ' ', $p)), " \t");
    $sade = preg_replace('/\s+/', '', $p);
    return preg_match('/^(\d{2})([A-ZÇĞİÖŞÜ]{1,3})(\d{2,5})$/u', $sade, $m) ? "$m[1] $m[2] $m[3]" : trim($p);
}

/** "MURAT AKMAN - ÖZ AKMAN NAKLİYAT LTD.ŞTİ" → [yetkili/kısa ad, ticari ünvan] */
function musteri_ad_ayir(string $ad): array
{
    $ad = trim(preg_replace('/\s+/u', ' ', $ad));
    $sirket = fn($x) => (bool)preg_match('/\b(LTD|ŞTİ|STI|A\.?Ş|AŞ|ŞİRKETİ|LİMİTED|ANONİM|SAN\.?|TİC\.?|TİCARET|SANAYİ|MÜDÜRLÜĞÜ|KOOPERATİF|BELEDİYE|VAKFI|DERNEĞİ)\b/iu', $x);
    $p = preg_split('/\s+-\s+/u', $ad, 2);
    if (count($p) === 2 && $p[0] !== '' && $p[1] !== '') {
        [$a, $b] = $p;
        if ($sirket($a) && !$sirket($b)) [$a, $b] = [$b, $a];
        if ($sirket($b) || mb_strlen($b) > mb_strlen($a)) return [mb_substr($a, 0, 100), mb_substr($b, 0, 150)];
    }
    return [mb_substr($ad, 0, 100), $sirket($ad) ? mb_substr($ad, 0, 150) : null];
}

/** "Ford Trucks CARGO 2532" → ['marka' => 'Ford Trucks', 'seri' => 'CARGO 2532'] (bilinen marka listesine göre) */
function arac_model_ayir(string $s, string $sektor): array
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    if ($s === '') return [];
    $markalar = array_merge(marka_listesi($sektor === 'agir' ? 'agir' : 'oto'), marka_listesi($sektor === 'agir' ? 'oto' : 'agir'), ['Mercedes - Benz Trucks', 'Mercedes-Benz Trucks', 'Volvo Trucks', 'Mitsubishi Fuso -Temsa', 'Noble', 'Askam']);
    usort($markalar, fn($a, $b) => mb_strlen($b) - mb_strlen($a));
    $n = fn($x) => tr_lower(preg_replace('/[\s-]+/u', '', $x));
    foreach ($markalar as $m) {
        $uz = mb_strlen($m);
        for ($k = min(mb_strlen($s), $uz + 3); $k >= max(1, $uz - 3); $k--) {
            $bas = mb_substr($s, 0, $k);
            if ($n($bas) === $n($m) && ($k === mb_strlen($s) || mb_substr($s, $k, 1) === ' ')) return ['marka' => trim($bas), 'seri' => trim(mb_substr($s, $k))];
        }
    }
    $p = explode(' ', $s, 2);
    return ['marka' => $p[0], 'seri' => $p[1] ?? ''];
}

/** Araç / cihaz kartını bulur ya da açar; eksik bilgileri tamamlar, müşteriye bağlar. Dönüş: [kart id, yeni mi] */
function aktar_kart_kaydet(int $uid, array $kart, ?int $mid, int $aktarimId): array
{
    $kvar = $kart['anahtar'] ? row('SELECT * FROM kartlar WHERE usta_id = ? AND anahtar = ? ORDER BY id DESC LIMIT 1', [$uid, $kart['anahtar']]) : null;
    if ($kvar) {
        $eski = json_decode((string)$kvar['ozel'], true) ?: [];
        $ozel = $eski + $kart['ozel']; // var olan bilgiler korunur, eksikler tamamlanır
        foreach ($kart['ozel'] as $k => $v) if (($eski[$k] ?? '') === '') $ozel[$k] = $v;
        q('UPDATE kartlar SET musteri_id = COALESCE(musteri_id, ?), ozel = ?, baslik = ?, notlar = COALESCE(notlar, ?) WHERE id = ?',
            [$mid, json_encode($ozel, JSON_UNESCAPED_UNICODE), mb_substr(servis_baslik($kvar['sektor'], $ozel), 0, 200), $kart['notlar'] ?? null, $kvar['id']]);
        return [(int)$kvar['id'], false];
    }
    q('INSERT INTO kartlar (usta_id, musteri_id, sektor, anahtar, baslik, ozel, notlar, aktarim_id) VALUES (?,?,?,?,?,?,?,?)',
        [$uid, $mid, $kart['sektor'], $kart['anahtar'], mb_substr(servis_baslik($kart['sektor'], $kart['ozel']), 0, 200), json_encode($kart['ozel'], JSON_UNESCAPED_UNICODE), $kart['notlar'] ?? null, $aktarimId]);
    return [(int)db()->lastInsertId(), true];
}

/** Bir satırı alan => değer dizisine çevirir. */
function aktar_satir(array $r, array $esles): array
{
    $v = [];
    foreach ($esles as $i => $alan) if ($alan !== '' && isset($r[$i]) && trim((string)$r[$i]) !== '') $v[$alan] = trim((string)$r[$i]);
    return $v;
}

/** Cari satırından müşteri değerleri, bakiye, kart bilgisi ve notları çıkarır. */
function aktar_cari_coz(array $v, array $ops): array
{
    $not = [];
    $ad = mb_substr(preg_replace('/\s+/u', ' ', $v['ad_soyad'] ?? ''), 0, 160);
    $unvan = mb_substr(preg_replace('/\s+/u', ' ', $v['unvan'] ?? ''), 0, 150);
    if ($ad !== '' && $unvan === '') { [$ad, $u2] = musteri_ad_ayir($ad); $unvan = (string)$u2; }
    $ad = mb_substr($ad, 0, 100);
    if ($ad === '' && $unvan !== '') $ad = mb_substr($unvan, 0, 100);
    $tel = null;
    if (!empty($v['telefon'])) { $t = tel_temizle($v['telefon']); if (tel_gecerli($t)) $tel = $t; else $not[] = 'Tel: ' . $v['telefon']; }
    if (!empty($v['telefon2'])) { $t = tel_temizle($v['telefon2']); if (!$tel && tel_gecerli($t)) $tel = $t; else $not[] = 'Tel 2: ' . $v['telefon2']; }
    $tc = preg_replace('/\D/', '', $v['tc_vkn'] ?? '');
    if ($tc !== '' && !in_array(strlen($tc), [10, 11], true)) { $not[] = 'TC/VKN: ' . $v['tc_vkn']; $tc = ''; }
    $eposta = mb_strtolower($v['eposta'] ?? '');
    if ($eposta !== '' && !filter_var($eposta, FILTER_VALIDATE_EMAIL)) { $not[] = 'E-posta: ' . $eposta; $eposta = ''; }
    $sehir = null;
    if (!empty($v['sehir'])) { foreach (ILLER as $il) if (tr_lower($il) === tr_lower($v['sehir'])) $sehir = $il; if (!$sehir) $not[] = 'İl: ' . $v['sehir']; }
    $adres = trim(($v['adres'] ?? '') . (!empty($v['ilce']) ? ' ' . $v['ilce'] : ''));
    $cariTur = $ops['cari_tur'];
    if (!empty($v['cari_tur'])) { $ct = tr_lower($v['cari_tur']); if (str_contains($ct, 'tedarik') || str_contains($ct, 'satıcı') || str_contains($ct, 'satici')) $cariTur = 'tedarikci'; elseif (str_contains($ct, 'müşteri') || str_contains($ct, 'musteri') || str_contains($ct, 'alıcı')) $cariTur = 'musteri'; }
    if (!empty($v['aciklama'])) array_unshift($not, $v['aciklama']);
    // Bakiye: pozitif = müşteri bize borçlu
    $bakiye = null;
    if (isset($v['bakiye'])) {
        [$n, $yon] = sayi_coz($v['bakiye']);
        if (!empty($v['bakiye_yon'])) { $y = tr_upper(trim($v['bakiye_yon'])); $yon = str_starts_with($y, 'A') ? 'A' : (str_starts_with($y, 'B') ? 'B' : $yon); }
        if ($yon) $n = abs($n) * ($yon === 'A' ? -1 : 1);
        $bakiye = $ops['isaret'] === 'ters' && !$yon ? -$n : $n;
    } elseif (isset($v['borc']) || isset($v['alacak'])) {
        $bakiye = sayi_coz($v['borc'] ?? '0')[0] - sayi_coz($v['alacak'] ?? '0')[0];
        if ($ops['isaret'] === 'ters') $bakiye = -$bakiye;
    }
    $m = [
        'tip' => $unvan !== '' || strlen($tc) === 10 ? 'kurumsal' : 'bireysel',
        'ad_soyad' => $ad, 'unvan' => $unvan ?: null, 'tc_vkn' => $tc ?: null, 'vergi_dairesi' => mb_substr($v['vergi_dairesi'] ?? '', 0, 80) ?: null,
        'telefon' => $tel, 'eposta' => $eposta ?: null, 'adres' => mb_substr($adres, 0, 255) ?: null, 'sehir' => $sehir,
        'etiket' => mb_substr($v['etiket'] ?? '', 0, 60) ?: null, 'aciklama' => $not ? mb_substr(implode(' · ', $not), 0, 2000) : null, 'cari_tur' => $cariTur,
    ];
    // Araç / cihaz kartı
    $kart = null;
    $plaka = plaka_bicim($v['plaka'] ?? '');
    if ($plaka !== '' && anahtar_norm($plaka) !== '') {
        $sektor = in_array($ops['sektor'], ['arac', 'agir'], true) ? $ops['sektor'] : 'arac';
        $kart = ['sektor' => $sektor, 'anahtar' => anahtar_norm($plaka), 'ozel' => ['plaka' => $plaka]];
    } elseif (!empty($v['seri_no']) || !empty($v['cihaz'])) {
        $kart = ['sektor' => 'cihaz', 'anahtar' => !empty($v['seri_no']) ? anahtar_norm($v['seri_no']) : null, 'ozel' => ['seri' => $v['seri_no'] ?? '', 'cihaz' => $v['cihaz'] ?? '']];
    }
    if ($kart) {
        $alanlar = array_column(sektorler()[$kart['sektor']]['alanlar'], null, 0);
        if (!empty($v['arac_model']) && empty($v['marka'])) $v += arac_model_ayir($v['arac_model'], $kart['sektor']);
        foreach (['marka', 'seri', 'model', 'yil', 'renk', 'yakit', 'vites', 'motor_gucu', 'motor_hacmi', 'sasi', 'motor_no', 'muayene', 'trafik', 'kasko'] as $k) {
            if (empty($v[$k]) || !isset($alanlar[$k]) || isset($kart['ozel'][$k]) && $kart['ozel'][$k] !== '') continue;
            $kart['ozel'][$k] = $alanlar[$k][2] === 'date' ? (tarih_coz($v[$k]) ?? '') : mb_substr($v[$k], 0, 80);
        }
        if (!empty($v['yil'])) $kart['ozel']['yil'] = preg_replace('/\D/', '', $v['yil']) ?: $v['yil'];
        $kart['ozel'] = array_filter($kart['ozel'], fn($x) => $x !== '' && $x !== null);
        $not = [];
        if (!empty($v['km']) && (int)preg_replace('/\D/', '', $v['km']) > 1) $not[] = 'Son bilinen km: ' . $v['km'];
        if (!empty($v['bakim_tarih']) && ($bt = tarih_coz($v['bakim_tarih']))) $not[] = 'Sonraki bakım: ' . date('d.m.Y', strtotime($bt));
        if (!empty($v['bakim_km'])) $not[] = 'Sonraki bakım km: ' . $v['bakim_km'];
        if (!empty($v['seri']) && !isset($alanlar['seri']) && empty($kart['ozel']['model'])) $kart['ozel']['model'] = mb_substr($v['seri'], 0, 80);
        $kart['notlar'] = $not ? implode(' · ', $not) : null;
        if (isset($kart['ozel']['sasi'])) $kart['ozel']['sasi'] = tr_upper($kart['ozel']['sasi']);
    }
    return [$m, $bakiye, $kart];
}

/** Var olan müşteriyi bulur: TC/VKN → telefon → aynı ad. */
function aktar_musteri_bul(int $uid, array $m): ?array
{
    if ($m['tc_vkn'] && ($r = row('SELECT * FROM musteriler WHERE usta_id = ? AND tc_vkn = ? LIMIT 1', [$uid, $m['tc_vkn']]))) return $r;
    if ($m['telefon'] && ($r = row('SELECT * FROM musteriler WHERE usta_id = ? AND telefon = ? AND (ad_soyad = ? OR unvan = ?) LIMIT 1', [$uid, $m['telefon'], $m['ad_soyad'], $m['ad_soyad']]))) return $r;
    if ($m['telefon'] && ($r = row('SELECT * FROM musteriler WHERE usta_id = ? AND telefon = ? LIMIT 1', [$uid, $m['telefon']]))) return $r;
    if ($m['ad_soyad'] !== '' && ($r = row('SELECT * FROM musteriler WHERE usta_id = ? AND (ad_soyad = ? OR unvan = ?) AND telefon IS NULL AND tc_vkn IS NULL LIMIT 1', [$uid, $m['ad_soyad'], $m['ad_soyad']]))) return $r;
    return null;
}

/**
 * Cari (müşteri + araç + bakiye) aktarımı. $calistir=false ise sadece sayar (ön kontrol).
 * Dönüş: ozet dizisi.
 */
function aktar_cari(int $uid, array $satirlar, array $esles, array $ops, bool $calistir, int $aktarimId = 0): array
{
    $oz = ['satir' => 0, 'yeni_musteri' => 0, 'guncel_musteri' => 0, 'yeni_kart' => 0, 'bagli_kart' => 0, 'atlanan' => 0, 'alacak' => 0.0, 'borc' => 0.0, 'hatalar' => [], 'ornek' => []];
    $onceki = [];
    $gorulen = []; // aynı dosyada tekrar eden müşteri (ön kontrolde)
    foreach ($satirlar as $no => $r) {
        $v = aktar_satir($r, $esles);
        if (!$v) continue;
        $oz['satir']++;
        [$m, $bakiye, $kart] = aktar_cari_coz($v, $ops);
        if (mb_strlen($m['ad_soyad']) < 2 && $kart) {
            // Müşterisi olmayan araç / cihaz listesi: sadece kart açılır (müşteri ilk serviste bağlanır)
            if (count($oz['ornek']) < 12) $oz['ornek'][] = ['ad' => '—', 'tel' => null, 'kart' => ($kart['ozel']['plaka'] ?? '') . (isset($kart['ozel']['marka']) ? ' · ' . $kart['ozel']['marka'] . ' ' . ($kart['ozel']['seri'] ?? $kart['ozel']['model'] ?? '') : ''), 'bakiye' => null, 'tur' => 'musteri'];
            if (!$calistir) { ($kart['anahtar'] && val('SELECT id FROM kartlar WHERE usta_id = ? AND anahtar = ?', [$uid, $kart['anahtar']])) ? $oz['bagli_kart']++ : $oz['yeni_kart']++; continue; }
            [, $yeni] = aktar_kart_kaydet($uid, $kart, null, $aktarimId);
            $yeni ? $oz['yeni_kart']++ : $oz['bagli_kart']++;
            continue;
        }
        if (mb_strlen($m['ad_soyad']) < 2) {
            $oz['atlanan']++;
            if (count($oz['hatalar']) < 30) $oz['hatalar'][] = ($no + 1) . '. satır: müşteri adı yok' . ($kart ? ' (' . ($kart['ozel']['plaka'] ?? '') . ')' : '');
            continue;
        }
        if (count($oz['ornek']) < 12) $oz['ornek'][] = ['ad' => $m['unvan'] ?: $m['ad_soyad'], 'tel' => $m['telefon'], 'kart' => $kart ? ($kart['ozel']['plaka'] ?? trim(($kart['ozel']['cihaz'] ?? '') . ' ' . ($kart['ozel']['seri'] ?? ''))) . (isset($kart['ozel']['marka']) ? ' · ' . $kart['ozel']['marka'] . ' ' . ($kart['ozel']['model'] ?? '') : '') : '', 'bakiye' => $bakiye, 'tur' => $m['cari_tur']];
        $var = aktar_musteri_bul($uid, $m);
        $anahtar = mb_strtolower(($m['tc_vkn'] ?: '') . '|' . ($m['telefon'] ?: '') . '|' . ($m['tc_vkn'] || $m['telefon'] ? '' : $m['ad_soyad']));
        $tekrar = isset($gorulen[$anahtar]);
        $gorulen[$anahtar] = true;
        if ($bakiye !== null && !$tekrar) { if ($bakiye > 0) $oz['alacak'] += $bakiye; else $oz['borc'] += -$bakiye; }
        if (!$calistir) {
            if ($var || $tekrar) $oz['guncel_musteri'] += $tekrar ? 0 : 1; else $oz['yeni_musteri']++;
            if ($kart) {
                $kvar = $kart['anahtar'] ? val('SELECT id FROM kartlar WHERE usta_id = ? AND anahtar = ?', [$uid, $kart['anahtar']]) : null;
                $kvar ? $oz['bagli_kart']++ : $oz['yeni_kart']++;
            }
            continue;
        }
        if ($var) {
            $mid = (int)$var['id'];
            // Sadece boş alanları doldur
            $set = []; $par = [];
            foreach (['unvan', 'tc_vkn', 'vergi_dairesi', 'telefon', 'eposta', 'adres', 'sehir', 'etiket', 'aciklama'] as $k) if ($m[$k] && empty($var[$k])) { $set[] = "$k = ?"; $par[] = $m[$k]; }
            if ($set) q('UPDATE musteriler SET ' . implode(', ', $set) . ' WHERE id = ?', [...$par, $mid]);
            if ($bakiye !== null && $ops['bakiye_guncelle']) {
                if (!isset($onceki[$mid])) $onceki[$mid] = (float)$var['acilis_bakiye'];
                q('UPDATE musteriler SET acilis_bakiye = ? WHERE id = ?', [$bakiye, $mid]);
            }
            if (!$tekrar) $oz['guncel_musteri']++;
        } else {
            q('INSERT INTO musteriler (usta_id, tip, ad_soyad, unvan, tc_vkn, vergi_dairesi, telefon, eposta, adres, sehir, etiket, aciklama, cari_tur, acilis_bakiye, aktarim_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$uid, $m['tip'], $m['ad_soyad'], $m['unvan'], $m['tc_vkn'], $m['vergi_dairesi'], $m['telefon'], $m['eposta'], $m['adres'], $m['sehir'], $m['etiket'], $m['aciklama'], $m['cari_tur'], $bakiye ?? 0, $aktarimId]);
            $mid = (int)db()->lastInsertId();
            $oz['yeni_musteri']++;
        }
        if ($kart) {
            [, $yeni] = aktar_kart_kaydet($uid, $kart, $mid, $aktarimId);
            $yeni ? $oz['yeni_kart']++ : $oz['bagli_kart']++;
        }
    }
    $oz['onceki'] = $onceki;
    return $oz;
}

/** Ürün / stok aktarımı. */
function aktar_urun(int $uid, array $satirlar, array $esles, array $ops, bool $calistir, int $aktarimId = 0): array
{
    $oz = ['satir' => 0, 'yeni_urun' => 0, 'guncel_urun' => 0, 'atlanan' => 0, 'stok_deger' => 0.0, 'hatalar' => [], 'ornek' => []];
    $onceki = [];
    $kdvVars = (int)$ops['kdv'];
    foreach ($satirlar as $no => $r) {
        $v = aktar_satir($r, $esles);
        if (!$v) continue;
        $oz['satir']++;
        $ad = mb_substr(preg_replace('/\s+/u', ' ', $v['ad'] ?? ''), 0, 150);
        if (mb_strlen($ad) < 2) { $oz['atlanan']++; if (count($oz['hatalar']) < 30) $oz['hatalar'][] = ($no + 1) . '. satır: ürün adı yok'; continue; }
        $kdv = $kdvVars;
        if (isset($v['kdv'])) { $kv = abs(sayi_coz(str_replace('%', '', $v['kdv']))[0]); if ($kv > 0 && $kv < 1) $kv *= 100; $kdv = (int)round($kv); }
        if (!in_array($kdv, KDV_ORANLARI, true)) $kdv = $kdvVars;
        $fiyat = function (string $k) use ($v, $ops, $kdv) { if (!isset($v[$k])) return null; $n = abs(sayi_coz($v[$k])[0]); return round($ops['kdv_dahil'] ? $n / (1 + $kdv / 100) : $n, 2); };
        $birim = 'Adet';
        if (!empty($v['birim'])) foreach (KALEM_BIRIMLERI as $b) if (tr_lower($b) === tr_lower($v['birim']) || (tr_lower($v['birim']) === 'ad' && $b === 'Adet') || (in_array(tr_lower($v['birim']), ['lt', 'litre', 'l'], true) && $b === 'Lt') || (in_array(tr_lower($v['birim']), ['kg', 'kilo'], true) && $b === 'Kg') || (in_array(tr_lower($v['birim']), ['m', 'metre', 'mt'], true) && $b === 'Mt')) $birim = $b;
        $tur = !empty($v['tur']) && (str_contains(tr_lower($v['tur']), 'hizmet') || str_contains(tr_lower($v['tur']), 'işçilik')) ? 'hizmet' : 'urun';
        $u = ['ad' => $ad, 'kod' => mb_substr($v['kod'] ?? '', 0, 40) ?: null, 'barkod' => mb_substr($v['barkod'] ?? '', 0, 40) ?: null, 'kategori' => mb_substr($v['kategori'] ?? '', 0, 60) ?: null,
            'birim' => $birim, 'tur' => $tur, 'kdv' => $kdv, 'alis_fiyat' => $fiyat('alis'), 'satis_fiyat' => $fiyat('satis'),
            'kritik_stok' => isset($v['kritik']) ? sayi_coz($v['kritik'])[0] : null, 'raf' => mb_substr($v['raf'] ?? '', 0, 40) ?: null];
        $stok = isset($v['stok']) ? sayi_coz($v['stok'])[0] : null;
        if ($stok !== null && $tur === 'urun') $oz['stok_deger'] += max(0, $stok) * (float)($u['alis_fiyat'] ?? 0);
        if (count($oz['ornek']) < 12) $oz['ornek'][] = ['ad' => $ad, 'kod' => $u['kod'], 'stok' => $stok, 'alis' => $u['alis_fiyat'], 'satis' => $u['satis_fiyat'], 'kdv' => $kdv, 'birim' => $birim];
        $var = $u['kod'] ? row('SELECT * FROM urunler WHERE usta_id = ? AND kod = ? LIMIT 1', [$uid, $u['kod']]) : null;
        $var ??= $u['barkod'] ? row('SELECT * FROM urunler WHERE usta_id = ? AND barkod = ? LIMIT 1', [$uid, $u['barkod']]) : null;
        $var ??= row('SELECT * FROM urunler WHERE usta_id = ? AND ad = ? LIMIT 1', [$uid, $ad]);
        if (!$calistir) { $var ? $oz['guncel_urun']++ : $oz['yeni_urun']++; continue; }
        if ($var) {
            $pid = (int)$var['id'];
            $onceki[$pid] ??= ['alis_fiyat' => $var['alis_fiyat'], 'satis_fiyat' => $var['satis_fiyat'], 'kdv' => $var['kdv'], 'kritik_stok' => $var['kritik_stok']];
            $set = ['kdv = ?']; $par = [$kdv];
            foreach (['alis_fiyat', 'satis_fiyat', 'kritik_stok'] as $k) if ($u[$k] !== null) { $set[] = "$k = ?"; $par[] = $u[$k]; }
            foreach (['kod', 'barkod', 'kategori', 'raf'] as $k) if ($u[$k] && empty($var[$k])) { $set[] = "$k = ?"; $par[] = $u[$k]; }
            q('UPDATE urunler SET ' . implode(', ', $set) . ' WHERE id = ?', [...$par, $pid]);
            if ($stok !== null && $tur === 'urun') {
                $mevcut = (float)val('SELECT COALESCE(SUM(miktar), 0) FROM stok_hareketleri WHERE urun_id = ?', [$pid]);
                if (abs($stok - $mevcut) >= 0.01) q("INSERT INTO stok_hareketleri (usta_id, urun_id, miktar, kaynak, tarih, aciklama, aktarim_id) VALUES (?,?,?, 'sayim', CURDATE(), 'Veri aktarımı', ?)", [$uid, $pid, $stok - $mevcut, $aktarimId]);
            }
            $oz['guncel_urun']++;
        } else {
            q('INSERT INTO urunler (usta_id, tur, kod, barkod, ad, kategori, birim, alis_fiyat, satis_fiyat, kdv, stok_takip, kritik_stok, raf, aktarim_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$uid, $tur, $u['kod'], $u['barkod'], $ad, $u['kategori'], $birim, $u['alis_fiyat'] ?? 0, $u['satis_fiyat'] ?? 0, $kdv, $tur === 'urun' ? 1 : 0, $u['kritik_stok'], $u['raf'], $aktarimId]);
            $pid = (int)db()->lastInsertId();
            if ($stok && $tur === 'urun') q("INSERT INTO stok_hareketleri (usta_id, urun_id, miktar, kaynak, tarih, aciklama, aktarim_id) VALUES (?,?,?, 'acilis', CURDATE(), 'Açılış stoğu (veri aktarımı)', ?)", [$uid, $pid, $stok, $aktarimId]);
            $oz['yeni_urun']++;
        }
    }
    $oz['onceki'] = $onceki;
    return $oz;
}

/** Eski programdaki servis durumunu karşılığına çevirir. */
function aktar_durum(string $d): string
{
    $d = tr_lower($d);
    return match (true) {
        $d === '' || str_contains($d, 'teslim edil') || str_contains($d, 'kapan') || str_contains($d, 'tamamlan') || str_contains($d, 'bitti') => 'teslim',
        str_contains($d, 'iptal') || str_contains($d, 'vazge') => 'iptal',
        str_contains($d, 'hazır') || str_contains($d, 'hazir') => 'hazir',
        str_contains($d, 'parça') || str_contains($d, 'parca') => 'parca',
        str_contains($d, 'kabul') || str_contains($d, 'bekli') || str_contains($d, 'alın') => 'kabul',
        default => 'islemde',
    };
}

/**
 * Servis geçmişi aktarımı: her satır bir servis kaydı olur; müşteri ve araç kartı bulunur ya da açılır.
 * Ödeme bilgisi yoksa teslim edilmiş kayıtlar ödenmiş kabul edilir (kasaya işlenmez).
 */
function aktar_servis(int $uid, array $satirlar, array $esles, array $ops, bool $calistir, int $aktarimId = 0): array
{
    $oz = ['satir' => 0, 'yeni_servis' => 0, 'tekrar' => 0, 'yeni_musteri' => 0, 'guncel_musteri' => 0, 'yeni_kart' => 0, 'bagli_kart' => 0, 'atlanan' => 0,
        'ciro' => 0.0, 'odendi_kabul' => 0, 'acik_alacak' => 0.0, 'hatalar' => [], 'ornek' => []];
    $odemeVar = in_array('odenen', $esles, true) || in_array('kalan', $esles, true);
    // Kayıtlar eskiden yeniye işlenir ki servis numaraları sırayla verilsin
    $kayitlar = [];
    foreach ($satirlar as $no => $r) {
        $v = aktar_satir($r, $esles);
        if (!$v) continue;
        $oz['satir']++;
        $giris = tarih_saat_coz($v['giris'] ?? '') ?? tarih_saat_coz($v['teslim'] ?? '');
        if (!$giris) { $oz['atlanan']++; if (count($oz['hatalar']) < 30) $oz['hatalar'][] = ($no + 1) . '. satır: giriş tarihi yok'; continue; }
        if (empty($v['ad_soyad']) && empty($v['plaka'])) { $oz['atlanan']++; if (count($oz['hatalar']) < 30) $oz['hatalar'][] = ($no + 1) . '. satır: müşteri ve plaka yok'; continue; }
        $kayitlar[] = [$giris, $no, $v];
    }
    usort($kayitlar, fn($a, $b) => strcmp($a[0], $b[0]) ?: $a[1] <=> $b[1]);
    $sira = (int)val('SELECT COALESCE(MAX(no), 0) FROM servisler WHERE usta_id = ?', [$uid]);
    $musteriOnbellek = [];
    $gorulenM = []; $gorulenK = [];
    foreach ($kayitlar as [$giris, $no, $v]) {
        [$m, , $kart] = aktar_cari_coz($v, $ops + ['cari_tur' => 'musteri', 'isaret' => 'normal']);
        $toplam = isset($v['toplam']) ? abs(sayi_coz($v['toplam'])[0]) : 0.0;
        $durum = aktar_durum($v['durum'] ?? '');
        $teslim = $durum === 'teslim' ? (tarih_saat_coz($v['teslim'] ?? '') ?? $giris) : null;
        $odenen = isset($v['odenen']) ? abs(sayi_coz($v['odenen'])[0]) : (isset($v['kalan']) ? max(0, $toplam - abs(sayi_coz($v['kalan'])[0])) : ($durum === 'teslim' ? $toplam : 0.0));
        $odenen = min($odenen, $toplam);
        $eskiNo = mb_substr(trim($v['eski_no'] ?? ''), 0, 30) ?: null;
        $anahtar = $kart['anahtar'] ?? null;
        // Daha önce aktarılmış mı? (aynı eski kayıt no + plaka, yoksa aynı giriş zamanı + plaka)
        $var = $eskiNo ? val('SELECT id FROM servisler WHERE usta_id = ? AND eski_no = ? AND (anahtar <=> ?)', [$uid, $eskiNo, $anahtar])
                       : val('SELECT id FROM servisler WHERE usta_id = ? AND giris_tarihi = ? AND (anahtar <=> ?)', [$uid, $giris, $anahtar]);
        if ($var) { $oz['tekrar']++; continue; }
        $oz['ciro'] += $toplam;
        if (!$odemeVar && $durum === 'teslim' && $toplam > 0) $oz['odendi_kabul']++;
        if ($durum !== 'iptal') $oz['acik_alacak'] += $toplam - $odenen;
        if (count($oz['ornek']) < 12) $oz['ornek'][] = ['no' => $eskiNo, 'tarih' => $giris, 'ad' => $m['unvan'] ?: $m['ad_soyad'], 'plaka' => $kart['ozel']['plaka'] ?? '', 'toplam' => $toplam, 'durum' => $durum, 'teknisyen' => $v['teknisyen'] ?? ''];
        // Müşteri
        $mid = null;
        if (mb_strlen($m['ad_soyad']) >= 2) {
            $mk = mb_strtolower($m['ad_soyad'] . '|' . $m['unvan'] . '|' . $m['telefon']);
            if (isset($musteriOnbellek[$mk])) $mid = $musteriOnbellek[$mk];
            else {
                $mvar = aktar_musteri_bul($uid, $m) ?? ($m['unvan'] ? row('SELECT * FROM musteriler WHERE usta_id = ? AND unvan = ? LIMIT 1', [$uid, $m['unvan']]) : null);
                if (!$calistir) { if (!isset($gorulenM[$mk])) { $mvar ? $oz['guncel_musteri']++ : $oz['yeni_musteri']++; } $gorulenM[$mk] = true; }
                elseif ($mvar) { $mid = (int)$mvar['id']; $oz['guncel_musteri']++; }
                else {
                    q('INSERT INTO musteriler (usta_id, tip, ad_soyad, unvan, telefon, cari_tur, aktarim_id) VALUES (?,?,?,?,?,?,?)',
                        [$uid, $m['unvan'] ? 'kurumsal' : 'bireysel', $m['ad_soyad'], $m['unvan'], $m['telefon'], 'musteri', $aktarimId]);
                    $mid = (int)db()->lastInsertId(); $oz['yeni_musteri']++;
                }
                if ($calistir) $musteriOnbellek[$mk] = $mid;
            }
        }
        if (!$calistir) {
            if ($kart && !isset($gorulenK[$anahtar])) { ($anahtar && val('SELECT id FROM kartlar WHERE usta_id = ? AND anahtar = ?', [$uid, $anahtar])) ? $oz['bagli_kart']++ : $oz['yeni_kart']++; $gorulenK[$anahtar] = true; }
            $oz['yeni_servis']++;
            continue;
        }
        // Araç kartı
        $kartRow = null;
        if ($kart) {
            [$kid, $yeni] = aktar_kart_kaydet($uid, $kart, $mid, $aktarimId);
            if (!isset($gorulenK[$anahtar])) { $yeni ? $oz['yeni_kart']++ : $oz['bagli_kart']++; $gorulenK[$anahtar] = true; }
            $kartRow = row('SELECT * FROM kartlar WHERE id = ?', [$kid]);
        }
        $sektor = $kartRow['sektor'] ?? (in_array($ops['sektor'], ['arac', 'agir'], true) ? $ops['sektor'] : 'arac');
        $km = isset($v['km']) ? (int)preg_replace('/\D/', '', $v['km']) : 0;
        $sira++;
        q('INSERT INTO servisler (usta_id, no, sektor, musteri_ad, musteri_tel, musteri_firma, anahtar, baslik, ozel, sikayet, yapilan, kontrol, durum, giris_tarihi, teslim_tarihi, kdv, rapor_token,
            musteri_id, kart_id, danisman, teknisyen, km, eski_no, aktarim_id, guncelleme) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())', [
            $uid, $sira, $sektor, mb_substr($m['ad_soyad'] ?: ($m['unvan'] ?: 'Müşteri'), 0, 100), $m['telefon'], $m['unvan'] ? mb_substr($m['unvan'], 0, 120) : null,
            $anahtar, mb_substr($kartRow['baslik'] ?? ($kart['ozel']['plaka'] ?? 'Servis kaydı'), 0, 200), $kartRow['ozel'] ?? null,
            mb_substr($v['sikayet'] ?? '', 0, 3000) ?: null, mb_substr($v['yapilan'] ?? '', 0, 3000) ?: null, '[]', $durum, $giris, $teslim, 0, bin2hex(random_bytes(16)),
            $mid, $kartRow['id'] ?? null, mb_substr(preg_replace('/\s+/u', ' ', $v['danisman'] ?? ''), 0, 100) ?: null, mb_substr(preg_replace('/\s+/u', ' ', $v['teknisyen'] ?? ''), 0, 100) ?: null,
            $km > 1 ? $km : null, $eskiNo, $aktarimId,
        ]);
        $sid = (int)db()->lastInsertId();
        if ($toplam > 0) q("INSERT INTO servis_kalemleri (servis_id, tur, aciklama, adet, birim_fiyat, birim, kdv, sira) VALUES (?, 'iscilik', ?, 1, ?, 'Hizmet', 0, 0)",
            [$sid, 'Servis işlemleri (eski programdan aktarıldı' . ($eskiNo ? ', kayıt no ' . $eskiNo : '') . ')', $toplam]);
        if ($odenen > 0) q("INSERT INTO servis_odemeleri (servis_id, tutar, yontem, tarih, aciklama, hesap_id, aktarim_id) VALUES (?, ?, 'diger', ?, ?, NULL, ?)",
            [$sid, $odenen, substr($teslim ?? $giris, 0, 10), $odemeVar ? 'Eski programdan aktarıldı' : 'Eski programda teslim edildi (ödendi kabul edildi)', $aktarimId]);
        $oz['yeni_servis']++;
    }
    $oz['onceki'] = [];
    return $oz;
}

/** Aktarımı geri alır: hareketi olmayan yeni kayıtları siler, güncellenenlerin eski değerlerini geri yükler. */
function aktarim_geri_al(array $a): array
{
    $id = (int)$a['id']; $uid = (int)$a['usta_id'];
    $onceki = json_decode((string)$a['onceki'], true) ?: [];
    $silinen = 0; $kalan = 0;
    if ($a['tur'] === 'servis') {
        $n = (int)val('SELECT COUNT(*) FROM servisler WHERE usta_id = ? AND aktarim_id = ?', [$uid, $id]);
        q('DELETE FROM stok_hareketleri WHERE servis_id IN (SELECT id FROM servisler WHERE usta_id = ? AND aktarim_id = ?)', [$uid, $id]);
        q('DELETE FROM servisler WHERE usta_id = ? AND aktarim_id = ?', [$uid, $id]);
        $silinen += $n;
    }
    if ($a['tur'] === 'cari' || $a['tur'] === 'servis') {
        foreach (rows('SELECT k.id FROM kartlar k WHERE k.usta_id = ? AND k.aktarim_id = ?', [$uid, $id]) as $k) {
            if (val('SELECT id FROM servisler WHERE kart_id = ? LIMIT 1', [$k['id']])) { $kalan++; continue; }
            q('DELETE FROM kartlar WHERE id = ?', [$k['id']]); $silinen++;
        }
        foreach (rows('SELECT m.id FROM musteriler m WHERE m.usta_id = ? AND m.aktarim_id = ?', [$uid, $id]) as $m) {
            $mid = (int)$m['id'];
            if (val('SELECT id FROM servisler WHERE musteri_id = ? LIMIT 1', [$mid]) || val('SELECT id FROM belgeler WHERE musteri_id = ? LIMIT 1', [$mid])
                || val('SELECT id FROM kasa WHERE musteri_id = ? LIMIT 1', [$mid]) || val('SELECT id FROM randevular WHERE musteri_id = ? LIMIT 1', [$mid])) { $kalan++; continue; }
            // Başka aktarımdan gelen araç kartlarındaki bağlantı kaldırılır, müşteri silinir
            q('UPDATE kartlar SET musteri_id = NULL WHERE musteri_id = ?', [$mid]);
            q('DELETE FROM musteriler WHERE id = ?', [$mid]); $silinen++;
        }
        foreach ($onceki as $mid => $b) q('UPDATE musteriler SET acilis_bakiye = ? WHERE id = ? AND usta_id = ?', [$b, (int)$mid, $uid]);
    } else {
        q('DELETE FROM stok_hareketleri WHERE usta_id = ? AND aktarim_id = ?', [$uid, $id]);
        foreach (rows('SELECT id FROM urunler WHERE usta_id = ? AND aktarim_id = ?', [$uid, $id]) as $u) {
            if (val('SELECT id FROM servis_kalemleri WHERE urun_id = ? LIMIT 1', [$u['id']]) || val('SELECT id FROM belge_kalemleri WHERE urun_id = ? LIMIT 1', [$u['id']]) || val('SELECT id FROM stok_hareketleri WHERE urun_id = ? LIMIT 1', [$u['id']])) { $kalan++; continue; }
            q('DELETE FROM urunler WHERE id = ?', [$u['id']]); $silinen++;
        }
        foreach ($onceki as $pid => $o) q('UPDATE urunler SET alis_fiyat = ?, satis_fiyat = ?, kdv = ?, kritik_stok = ? WHERE id = ? AND usta_id = ?', [$o['alis_fiyat'], $o['satis_fiyat'], $o['kdv'], $o['kritik_stok'], (int)$pid, $uid]);
    }
    q('UPDATE aktarimlar SET geri_alindi = 1 WHERE id = ?', [$id]);
    return [$silinen, $kalan];
}

/* ---------- Geçici dosya ---------- */

function aktar_klasor(): string
{
    foreach ([dirname(ROOT) . '/.samsunustam_aktar', sys_get_temp_dir() . '/samsunustam_aktar'] as $d) {
        if (is_dir($d) || @mkdir($d, 0700, true)) if (is_writable($d)) return $d;
    }
    throw new RuntimeException('Geçici klasör oluşturulamadı.');
}

function aktar_dosya(int $uid, string $token): string
{
    return aktar_klasor() . '/' . $uid . '-' . preg_replace('/[^a-f0-9]/', '', $token) . '.json';
}

function aktar_temizle(): void
{
    try { foreach (glob(aktar_klasor() . '/*.json') ?: [] as $f) if (filemtime($f) < time() - 86400) @unlink($f); } catch (Throwable) {}
}

/* ---------- Tam otomatik: tür, başlık satırı ve sütunları kendisi bulur ---------- */

/** Başlığı tanınmayan sütunları içeriklerine bakarak tahmin eder (plaka, telefon, e-posta, TC/VKN, şasi, ad). */
function aktar_icerik_tahmin(array $satirlar, int $bs, array $esles, string $tur): array
{
    $govde = array_slice($satirlar, $bs + 1, 300);
    $sutunSay = max(array_map('count', $govde ?: [[]]) ?: [0]);
    $kullanilan = array_flip($esles);
    $ornek = function (int $i) use ($govde) { $o = []; foreach ($govde as $r) { $v = trim((string)($r[$i] ?? '')); if ($v !== '') $o[] = $v; if (count($o) >= 60) break; } return $o; };
    $oran = fn(array $o, callable $f) => $o ? count(array_filter($o, $f)) / count($o) : 0;
    $plaka = fn($v) => (bool)preg_match('/^(0[1-9]|[1-7]\d|8[01])\s*[A-ZÇĞİÖŞÜ]{1,3}\s*\d{2,5}$/u', tr_upper($v));
    $tel = function ($v) { $d = preg_replace('/\D/', '', $v); $d = preg_replace('/^(90|0)/', '', $d); return strlen($d) === 10 && preg_match('/^[2-5]/', $d) && !preg_match('/[a-zçğıöşü]/iu', $v); };
    $mail = fn($v) => str_contains($v, '@') && str_contains($v, '.');
    $tc = fn($v) => (bool)preg_match('/^\d{10,11}$/', preg_replace('/\s/', '', $v)) && !preg_match('/^0?5\d{9}$/', preg_replace('/\s/', '', $v));
    $vin = fn($v) => (bool)preg_match('/^[A-HJ-NPR-Z0-9]{17}$/i', $v);
    $isim = fn($v) => (bool)preg_match('/\p{L}{2,}/u', $v) && !preg_match('/\d{3,}/', $v) && mb_strlen($v) >= 4;
    for ($i = 0; $i < $sutunSay; $i++) {
        if (isset($esles[$i])) continue;
        $o = $ornek($i);
        if (count($o) < 1) continue;
        $dene = $tur === 'cari'
            ? [['plaka', $plaka, .6], ['eposta', $mail, .6], ['telefon', $tel, .6], ['telefon2', $tel, .6], ['sasi', $vin, .6], ['tc_vkn', $tc, .7]]
            : [];
        foreach ($dene as [$alan, $f, $esik]) {
            if (isset($kullanilan[$alan])) continue;
            if ($oran($o, $f) >= $esik) { $esles[$i] = $alan; $kullanilan[$alan] = $i; break; }
        }
    }
    // Bakiye sütunu yoksa: kuruşlu tutar içeren sütun (1.500,00 / 750,50) bakiye kabul edilir
    if ($tur === 'cari' && !array_intersect(['bakiye', 'borc', 'alacak'], $esles)) {
        for ($i = 0; $i < $sutunSay; $i++) {
            if (isset($esles[$i])) continue;
            $o = $ornek($i);
            if (count($o) >= 1 && $oran($o, fn($v) => (bool)preg_match('/^-?\(?[\d.]+(,\d{1,2})?\)?\s*(₺|TL|B|A)?$/u', trim($v))) >= .8 && $oran($o, fn($v) => str_contains($v, ',')) >= .3) { $esles[$i] = 'bakiye'; break; }
        }
    }
    // Ad sütunu hâlâ yoksa: en çok yazı içeren (çok kelimeli) sütun
    $adAlan = $tur === 'cari' ? 'ad_soyad' : 'ad';
    if (!isset($kullanilan[$adAlan]) && !isset($kullanilan['unvan'])) {
        $en = null; $puanEn = 0;
        for ($i = 0; $i < $sutunSay; $i++) {
            if (isset($esles[$i])) continue;
            $o = $ornek($i);
            if (count($o) < max(1, count($govde) * .3)) continue;
            $p = $oran($o, $isim) * (1 + $oran($o, fn($v) => str_contains(trim($v), ' ')));
            if ($p > $puanEn && $oran($o, $isim) >= .7) { $puanEn = $p; $en = $i; }
        }
        if ($en !== null) $esles[$en] = $adAlan;
    }
    ksort($esles);
    return $esles;
}

/** Dosyanın türünü (cari / ürün), başlık satırını ve eşleştirmeyi otomatik belirler. */
function aktar_otomatik(array $satirlar, string $dosyaAdi, string $ipucu = ''): array
{
    $sonuc = [];
    foreach (['cari', 'urun', 'servis'] as $tur) {
        $bs = baslik_satiri_bul($satirlar, $tur);
        $es = aktar_otomatik_eslestir($satirlar[$bs] ?? [], $tur);
        if (!$es) { $bs = -1; } // başlık satırı yok: veriler ilk satırdan başlıyor
        $es = aktar_icerik_tahmin($satirlar, $bs, $es, $tur);
        $adVar = match ($tur) {
            // Müşteri adı ya da (araç listelerinde) plaka yeterli
            'cari' => (bool)array_intersect(['ad_soyad', 'unvan', 'plaka', 'seri_no'], $es),
            'servis' => in_array('giris', $es, true) && (bool)array_intersect(['ad_soyad', 'plaka'], $es),
            default => in_array('ad', $es, true),
        };
        // Puan: tanınan sütun sayısı + türe özgü sütunlar
        $ozgu = match ($tur) {
            'cari' => ['telefon', 'plaka', 'tc_vkn', 'borc', 'alacak', 'bakiye', 'eposta', 'adres', 'sasi', 'muayene', 'marka'],
            'servis' => ['eski_no', 'giris', 'teslim', 'durum', 'teknisyen', 'danisman', 'toplam', 'yapilan'],
            default => ['kod', 'stok', 'alis', 'satis', 'kdv', 'barkod', 'birim'],
        };
        $puan = count($es) + 3 * count(array_intersect($es, $ozgu)) + ($adVar ? 5 : -50) + ($ipucu === $tur ? 2 : 0);
        $sonuc[$tur] = ['tur' => $tur, 'bs' => $bs, 'esles' => $es, 'ad_var' => $adVar, 'puan' => $puan];
    }
    uasort($sonuc, fn($a, $b) => $b['puan'] <=> $a['puan']);
    $sec = reset($sonuc);
    $metin = tr_lower($dosyaAdi . ' ' . implode(' ', array_map('strval', $satirlar[max(0, $sec['bs'])] ?? [])));
    $sec['ops'] = match ($sec['tur']) {
        'cari' => ['cari_tur' => str_contains($metin, 'tedarik') ? 'tedarikci' : 'musteri', 'isaret' => 'normal', 'bakiye_guncelle' => true],
        'servis' => ['cari_tur' => 'musteri', 'isaret' => 'normal', 'bakiye_guncelle' => false],
        default => ['kdv' => 20, 'kdv_dahil' => str_contains($metin, 'kdv dahil') || str_contains($metin, 'kdv\'li') || str_contains($metin, 'kdvli')],
    };
    return $sec;
}
