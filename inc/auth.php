<?php
declare(strict_types=1);

function kullanici(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = row('SELECT id, ad, eposta, telefon, rol FROM kullanicilar WHERE id = ?', [(int)$_SESSION['uid']]);
            if (!$u) unset($_SESSION['uid']);
        }
    }
    return $u;
}

function giris_yap(array $k, bool $hatirla = false): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$k['id'];
    q('UPDATE kullanicilar SET son_giris = NOW() WHERE id = ?', [$k['id']]);
    if ($hatirla) hatirla_olustur((int)$k['id']);
}

function cikis_yap(): void
{
    hatirla_sil();
    $_SESSION = [];
    session_regenerate_id(true);
}

/* ---------- "Beni hatırla" ----------
 * Tarayıcıya "selector:dogrulayici" çerezi yazılır; veritabanında sadece doğrulayıcının
 * SHA-256 özeti tutulur. Kullanıldıkça süre 30 gün uzar; çıkış ya da şifre değişikliği iptal eder. */
const HATIRLA_CEREZ = 'su_hatirla';
const HATIRLA_GUN = 30;

function hatirla_cerez_yaz(string $deger, int $bitis): void
{
    global $CFG, $https;
    setcookie(HATIRLA_CEREZ, $deger, [
        'expires' => $bitis, 'path' => ($CFG['base'] ?: '') . '/',
        'httponly' => true, 'secure' => (bool)$https, 'samesite' => 'Lax',
    ]);
}

function hatirla_olustur(int $uid): void
{
    $selector = bin2hex(random_bytes(9));
    $dogrulayici = bin2hex(random_bytes(32));
    q('INSERT INTO hatirla_tokenlari (kullanici_id, selector, dogrulayici, bitis) VALUES (?, ?, ?, NOW() + INTERVAL ' . HATIRLA_GUN . ' DAY)',
        [$uid, $selector, hash('sha256', $dogrulayici)]);
    hatirla_cerez_yaz("$selector:$dogrulayici", time() + HATIRLA_GUN * 86400);
}

/** Oturum yoksa ve geçerli bir hatırla çerezi varsa kullanıcıyı tekrar içeri alır. */
function hatirla_dene(): void
{
    if (!empty($_SESSION['uid']) || empty($_COOKIE[HATIRLA_CEREZ])) return;
    $parca = explode(':', (string)$_COOKIE[HATIRLA_CEREZ]);
    if (count($parca) !== 2 || !preg_match('/^[a-f0-9]{18}$/', $parca[0]) || !preg_match('/^[a-f0-9]{64}$/', $parca[1])) {
        hatirla_cerez_yaz('', time() - 3600);
        return;
    }
    try {
        $r = row('SELECT * FROM hatirla_tokenlari WHERE selector = ? AND bitis > NOW()', [$parca[0]]);
    } catch (Throwable) {
        return; // kurulum öncesi: tablo yok
    }
    if (!$r || !hash_equals($r['dogrulayici'], hash('sha256', $parca[1]))) {
        if ($r) q('DELETE FROM hatirla_tokenlari WHERE id = ?', [$r['id']]); // çalınmış olabilir: iptal et
        hatirla_cerez_yaz('', time() - 3600);
        return;
    }
    // Süreyi uzat. (Doğrulayıcı değiştirilmez: aynı anda açılan iki sekme birbirini dışarı atmasın.)
    q('UPDATE hatirla_tokenlari SET bitis = NOW() + INTERVAL ' . HATIRLA_GUN . ' DAY WHERE id = ?', [$r['id']]);
    hatirla_cerez_yaz($parca[0] . ':' . $parca[1], time() + HATIRLA_GUN * 86400);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$r['kullanici_id'];
    if (random_int(1, 50) === 1) q('DELETE FROM hatirla_tokenlari WHERE bitis < NOW()');
}

function hatirla_sil(): void
{
    $c = (string)($_COOKIE[HATIRLA_CEREZ] ?? '');
    if ($c !== '') {
        try { q('DELETE FROM hatirla_tokenlari WHERE selector = ?', [explode(':', $c)[0]]); } catch (Throwable) {}
        hatirla_cerez_yaz('', time() - 3600);
    }
}

/** Şifre değişince kullanıcının tüm "hatırla" girişlerini iptal eder; isteğe bağlı olarak bu cihaz için yenisini açar. */
function hatirla_hepsini_sil(int $uid, bool $buCihazdaKalsin = false): void
{
    q('DELETE FROM hatirla_tokenlari WHERE kullanici_id = ?', [$uid]);
    if ($buCihazdaKalsin && !empty($_COOKIE[HATIRLA_CEREZ])) hatirla_olustur($uid);
}

function giris_gerekli(string $rol): array
{
    $u = kullanici();
    if (!$u) {
        $_SESSION['sonra'] = $_SERVER['REQUEST_URI'] ?? '';
        flash('Devam etmek için giriş yapın.', 'info');
        redirect('giris.php');
    }
    if ($u['rol'] !== $rol && !($rol === 'usta' && $u['rol'] === 'personel')) {
        redirect($u['rol'] === 'admin' ? 'yonetim/' : 'usta/');
    }
    return $u;
}

/* ---------- Personel kullanıcıları ve yetkiler ----------
 * Usta (işletme sahibi) her sayfayı görür. Personel yalnızca yetki verilen modüllerin sayfalarını açabilir;
 * Samsun Ustam profili, firma ayarları, personel ve veri aktarımı sadece işletme sahibine açıktır. */
const YETKILER = [
    'servis' => ['Servis', 'Servis kabul, serviste bugün, randevular, servis geçmişi'],
    'musteri' => ['Müşteri & araç kartları', 'Müşteri ve araç/cihaz kartlarını görme ve düzenleme'],
    'stok' => ['Alış - satış & stok', 'Ürünler, stok, satışlar, alışlar, teklifler'],
    'muhasebe' => ['Muhasebe', 'Tahsilat-ödeme, kasa-banka, masraflar, gelir-gider, raporlar'],
];
const SAYFA_YETKI = [
    'kabul-kart' => ['servis'], 'kabul-musteri' => ['servis'], 'kabul-talep' => ['servis'], 'kabul-form' => ['servis'], 'kabul-teslim' => ['servis'],
    'servis-kayit' => ['servis'], 'servis-rapor' => ['servis'], 'serviste' => ['servis'], 'tv' => ['servis'], 'servis' => ['servis'], 'randevular' => ['servis'],
    'musteriler' => ['musteri'], 'musteri' => ['musteri'], 'kartlar' => ['musteri'], 'kart' => ['musteri'], 'kart-belge' => ['musteri', 'servis'],
    'musteri-ara' => ['servis', 'musteri', 'stok', 'muhasebe'],
    'uyelik' => ['servis', 'musteri', 'stok', 'muhasebe'],
    'urunler' => ['stok'], 'urun' => ['stok'], 'belgeler' => ['stok'], 'belge' => ['stok'],
    'tahsilat' => ['muhasebe'], 'hesaplar' => ['muhasebe'], 'masraflar' => ['muhasebe'], 'kasa' => ['muhasebe'], 'raporlar' => ['muhasebe'],
];

/** Giriş yapan personel (usta ise null). */
function aktif_personel(): ?array
{
    return $GLOBALS['__personel'] ?? null;
}

function yetki_var(string $modul): bool
{
    $p = aktif_personel();
    return !$p || in_array($modul, $p['yetki_listesi'], true);
}

/** usta/ altındaki bir sayfanın (dosya adı, .php'siz) bu kullanıcıya açık olup olmadığı. */
function sayfa_izinli(string $sayfa): bool
{
    if (!aktif_personel()) return true;
    $sayfa = basename(strtok($sayfa, '?'), '.php');
    if (!isset(SAYFA_YETKI[$sayfa])) return false;
    foreach (SAYFA_YETKI[$sayfa] as $m) if (yetki_var($m)) return true;
    return false;
}

/** Personelin açabildiği ilk sayfa (panel ana sayfası yerine). */
function personel_ilk_sayfa(): string
{
    foreach (['servis' => 'serviste.php', 'musteri' => 'musteriler.php', 'stok' => 'belgeler.php?tur=satis', 'muhasebe' => 'tahsilat.php'] as $m => $s) if (yetki_var($m)) return $s;
    return '';
}

/** Giriş yapmış ustanın (ya da personelin bağlı olduğu ustanın) kaydı; sayfa yetkisini de denetler. */
function aktif_usta(): array
{
    static $u = null;
    if ($u) return $u;
    $k = giris_gerekli('usta');
    if ($k['rol'] === 'personel') {
        $p = row('SELECT * FROM personel WHERE kullanici_id = ? AND aktif = 1', [$k['id']]);
        if (!$p) {
            cikis_yap();
            flash('Hesabınız pasif. İşletme sahibiyle görüşün.', 'err');
            redirect('giris.php');
        }
        $p['yetki_listesi'] = array_values(array_intersect(explode(',', (string)$p['yetkiler']), array_keys(YETKILER)));
        $GLOBALS['__personel'] = $p;
        $kosul = ['u.id = ?', $p['usta_id']];
    } else {
        $kosul = ['u.kullanici_id = ?', $k['id']];
    }
    $u = row('SELECT u.*, p.ad AS paket_ad, p.one_cikar FROM ustalar u LEFT JOIN paketler p ON p.id = u.paket_id WHERE ' . $kosul[0], [$kosul[1]]);
    if (!$u) {
        cikis_yap();
        redirect('giris.php');
    }
    $GLOBALS['__usta_id'] = (int)$u['id'];
    // Üyelik süresi dolduysa panel salt okunur: hiçbir kayıt / değişiklik yapılamaz
    if (uyelik_durum($u)['bitti'] && is_post()) {
        flash('Üyelik süren ' . date('d.m.Y', strtotime($u['uyelik_bitis'])) . ' tarihinde doldu. İşlem yapabilmek için üyeliğini yenilemelisin.', 'err');
        redirect('usta/uyelik.php');
    }
    $sayfa = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
    if (aktif_personel() && !sayfa_izinli($sayfa)) {
        $ilk = personel_ilk_sayfa();
        if ($sayfa === 'index' && $ilk) redirect('usta/' . $ilk);
        if ($sayfa === 'musteri-ara') { header('Content-Type: application/json'); echo '[]'; exit; }
        flash('Bu sayfa için yetkiniz yok.', 'err');
        redirect($ilk ? 'usta/' . $ilk : 'cikis.php?csrf=' . csrf_token());
    }
    return $u;
}


