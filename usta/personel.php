<?php
// Personel & kullanıcılar: servis danışmanı / teknisyen listesi, panele giriş izni ve yetkiler
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
$u = aktif_usta();
$uid = (int)$u['id'];
const GOREVLER = ['danisman' => 'Servis danışmanı', 'teknisyen' => 'Teknisyen / usta', 'diger' => 'Diğer'];

/** Personelin giriş hesabını siler. */
function personel_giris_kaldir(array $p): void
{
    if ($p['kullanici_id']) {
        q("DELETE FROM kullanicilar WHERE id = ? AND rol = 'personel'", [$p['kullanici_id']]);
        q('UPDATE personel SET kullanici_id = NULL WHERE id = ?', [$p['id']]);
    }
}

if (is_post()) {
    csrf_check();
    $pid = (int)post('id');
    $p = $pid ? row('SELECT * FROM personel WHERE id = ? AND usta_id = ?', [$pid, $uid]) : null;
    $islem = post('islem');
    if ($p && $islem === 'sil') { personel_giris_kaldir($p); q('DELETE FROM personel WHERE id = ?', [$pid]); flash('Personel silindi.', 'info'); redirect('usta/personel.php'); }
    if ($p && $islem === 'aktif') { q('UPDATE personel SET aktif = 1 - aktif WHERE id = ?', [$pid]); flash($p['aktif'] ? $p['ad'] . ' pasif yapıldı; panele giremez.' : $p['ad'] . ' aktif yapıldı.', 'info'); redirect('usta/personel.php'); }

    $ad = mb_substr(preg_replace('/\s+/u', ' ', trim(post('ad'))), 0, 100);
    $tel = post('telefon');
    $giris = post('giris') === '1';
    $eposta = mb_strtolower(trim(post('eposta')));
    $sifre = post('sifre');
    $yetki = implode(',', array_values(array_intersect((array)($_POST['yetki'] ?? []), array_keys(YETKILER))));
    $geri = 'usta/personel.php' . ($pid ? '?duzenle=' . $pid : '');
    $hata = '';
    if (mb_strlen($ad) < 2) $hata = 'Personelin adını yazın.';
    elseif ($tel !== '' && !tel_gecerli($tel)) $hata = 'Telefon numarası geçersiz.';
    elseif ($giris && !filter_var($eposta, FILTER_VALIDATE_EMAIL)) $hata = 'Giriş için geçerli bir e-posta yazın.';
    elseif ($giris && val('SELECT id FROM kullanicilar WHERE eposta = ? AND id <> ?', [$eposta, (int)($p['kullanici_id'] ?? 0)])) $hata = 'Bu e-posta başka bir hesapta kullanılıyor.';
    elseif ($giris && !($p['kullanici_id'] ?? null) && mb_strlen($sifre) < 8) $hata = 'Giriş şifresi en az 8 karakter olmalı.';
    elseif ($sifre !== '' && mb_strlen($sifre) < 8) $hata = 'Şifre en az 8 karakter olmalı.';
    elseif ($giris && $yetki === '') $hata = 'En az bir yetki seçin.';
    if ($hata) { flash($hata, 'err'); $_SESSION['personel_form'] = array_diff_key($_POST, ['sifre' => 1]); redirect($geri); }

    $g = isset(GOREVLER[post('gorev')]) ? post('gorev') : 'teknisyen';
    $telV = $tel !== '' ? tel_temizle($tel) : null;
    if ($p) q('UPDATE personel SET ad = ?, gorev = ?, telefon = ?, yetkiler = ? WHERE id = ?', [$ad, $g, $telV, $yetki ?: null, $pid]);
    else { q('INSERT INTO personel (usta_id, ad, gorev, telefon, yetkiler) VALUES (?,?,?,?,?)', [$uid, $ad, $g, $telV, $yetki ?: null]); $pid = (int)db()->lastInsertId(); }
    $p = row('SELECT * FROM personel WHERE id = ?', [$pid]);
    $mesaj = 'Personel kaydedildi.';
    if ($giris) {
        if ($p['kullanici_id']) {
            q('UPDATE kullanicilar SET ad = ?, eposta = ?, telefon = ? WHERE id = ?', [$ad, $eposta, $telV, $p['kullanici_id']]);
            if ($sifre !== '') { q('UPDATE kullanicilar SET sifre = ? WHERE id = ?', [password_hash($sifre, PASSWORD_DEFAULT), $p['kullanici_id']]); hatirla_hepsini_sil((int)$p['kullanici_id']); $mesaj .= ' Şifre değiştirildi.'; }
        } else {
            q("INSERT INTO kullanicilar (ad, eposta, telefon, sifre, rol) VALUES (?,?,?,?, 'personel')", [$ad, $eposta, $telV, password_hash($sifre, PASSWORD_DEFAULT)]);
            q('UPDATE personel SET kullanici_id = ? WHERE id = ?', [(int)db()->lastInsertId(), $pid]);
            $host = $_SERVER['HTTP_HOST'] ?? '';
            $mesaj = $ad . ' için giriş hesabı açıldı. Giriş adresi: ' . ($host ? (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off' ? 'http://' : 'https://') . $host : '') . url('giris.php') . ' · E-posta: ' . $eposta;
        }
    } elseif ($p['kullanici_id']) {
        personel_giris_kaldir($p);
        $mesaj .= ' Panel girişi kapatıldı.';
    }
    unset($_SESSION['personel_form']);
    flash($mesaj);
    redirect('usta/personel.php');
}

$liste = rows('SELECT p.*, k.eposta, k.son_giris, (SELECT COUNT(*) FROM servisler s WHERE s.usta_id = p.usta_id AND (s.teknisyen = p.ad OR s.danisman = p.ad)) AS is_say
    FROM personel p LEFT JOIN kullanicilar k ON k.id = p.kullanici_id WHERE p.usta_id = ? ORDER BY p.aktif DESC, p.ad', [$uid]);
$duz = (int)get('duzenle');
$d = $duz ? row('SELECT p.*, k.eposta FROM personel p LEFT JOIN kullanicilar k ON k.id = p.kullanici_id WHERE p.id = ? AND p.usta_id = ?', [$duz, $uid]) : null;
$f = $_SESSION['personel_form'] ?? null;
unset($_SESSION['personel_form']);
$val = fn($k, $vars = '') => e((string)($f[$k] ?? ($d[$k] ?? $vars)));
$secYetki = $f ? (array)($f['yetki'] ?? []) : ($d ? explode(',', (string)$d['yetkiler']) : ['servis', 'musteri']);
$girisAcik = $f ? ($f['giris'] ?? '') === '1' : (bool)($d['kullanici_id'] ?? false);

panel_basla('usta', 'personel.php', 'Personel & Kullanıcılar', 'Personel servis kayıtlarında danışman / teknisyen olarak seçilir. İstersen kendi şifresiyle panele girip sadece izin verdiğin bölümleri kullanabilir.');
?>
<div class="row">
  <div class="card"><h2>Personel listesi</h2>
    <div class="li"><div class="av sm"><?= e(initials($u['ad_soyad'])) ?></div><div class="grow"><b><?= e($u['ad_soyad']) ?></b> <span class="pill p-green">İşletme sahibi</span><br><small>Tüm yetkiler</small></div></div>
    <?php if ($liste): ?><div class="list"><?php foreach ($liste as $p): $yl = array_filter(explode(',', (string)$p['yetkiler'])); ?>
      <div class="li" style="<?= $p['aktif'] ? '' : 'opacity:.55' ?>"><div class="av sm"><?= e(initials($p['ad'])) ?></div>
        <div class="grow"><b><?= e($p['ad']) ?></b> <span class="pill p-blue"><?= e(GOREVLER[$p['gorev']]) ?></span><?= $p['aktif'] ? '' : ' <span class="pill p-red">Pasif</span>' ?><br>
          <small><?= $p['telefon'] ? e(tel_goster($p['telefon'])) . ' · ' : '' ?><?= (int)$p['is_say'] ?> servis kaydı</small>
          <?php if ($p['kullanici_id']): ?><br><small>🔑 <?= e((string)$p['eposta']) ?> · <?= e(implode(', ', array_map(fn($y) => YETKILER[$y][0] ?? $y, $yl))) ?><?= $p['son_giris'] ? ' · son giriş ' . e(zaman_once($p['son_giris'])) : ' · henüz giriş yapmadı' ?></small><?php else: ?><br><small class="muted">Panel girişi yok</small><?php endif; ?></div>
        <div class="acts"><a class="btn btn-soft" href="?duzenle=<?= $p['id'] ?>">Düzenle</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="islem" value="aktif"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-ghost"><?= $p['aktif'] ? 'Pasif yap' : 'Aktif yap' ?></button></form>
          <form method="post" onsubmit="return confirm('Personel silinsin mi? Eski kayıtlarda adı kalır.')"><?= csrf_field() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-red">Sil</button></form></div></div>
    <?php endforeach; ?></div><?php else: ?><p class="muted" style="margin-top:12px">Henüz personel eklemedin.</p><?php endif; ?>
  </div>
  <form method="post" class="kutu" id="pform" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $d ? (int)$d['id'] : '' ?>">
    <h3><?= $d ? 'Personeli düzenle' : '+ Personel ekle' ?></h3>
    <div class="ic"><div class="fgrid" style="grid-template-columns:1fr">
      <label class="frow"><span>Ad soyad</span><input class="inp" name="ad" required maxlength="100" value="<?= $val('ad') ?>"></label>
      <label class="frow"><span>Görev</span><select class="inp" name="gorev"><?php foreach (GOREVLER as $k => $ad): ?><option value="<?= $k ?>" <?= ($f['gorev'] ?? $d['gorev'] ?? 'teknisyen') === $k ? 'selected' : '' ?>><?= $ad ?></option><?php endforeach; ?></select></label>
      <label class="frow"><span>Telefon</span><input class="inp" name="telefon" type="tel" value="<?= e($f['telefon'] ?? (!empty($d['telefon']) ? tel_goster($d['telefon']) : '')) ?>"></label>
      <div class="frow"><span>Panele giriş</span><label class="chk"><input type="checkbox" name="giris" value="1" id="girisChk" <?= $girisAcik ? 'checked' : '' ?>> Kendi şifresiyle panele girebilsin</label></div>
    </div>
    <div id="girisAlan" style="margin-top:12px">
      <div class="fgrid" style="grid-template-columns:1fr">
        <label class="frow"><span>E-posta (kullanıcı adı)</span><input class="inp" type="email" name="eposta" maxlength="190" value="<?= $val('eposta') ?>" autocomplete="off"></label>
        <label class="frow"><span><?= !empty($d['kullanici_id']) ? 'Yeni şifre' : 'Şifre' ?></span><input class="inp" type="password" name="sifre" minlength="8" autocomplete="new-password" placeholder="<?= !empty($d['kullanici_id']) ? 'Değiştirmek için yaz' : 'En az 8 karakter' ?>"></label>
      </div>
      <p style="font-weight:700;margin:14px 0 8px">Yetkiler</p>
      <div class="yetkiler"><?php foreach (YETKILER as $k => [$ad, $acik]): ?><label><input type="checkbox" name="yetki[]" value="<?= $k ?>" <?= in_array($k, $secYetki, true) ? 'checked' : '' ?>><span><b><?= e($ad) ?></b><small><?= e($acik) ?></small></span></label><?php endforeach; ?></div>
      <p class="muted small" style="margin-top:10px">Samsun Ustam profilin, firma ayarları, personel ve veri aktarımı sadece sende kalır.</p>
    </div></div>
    <div class="alt"><?php if ($d): ?><a class="btn btn-ghost" href="personel.php">Vazgeç</a><?php else: ?><span></span><?php endif; ?><button class="btn btn-main"><?= $d ? 'Kaydet' : 'Ekle' ?></button></div>
  </form>
</div>
<script>(function(){const c=document.getElementById('girisChk'),a=document.getElementById('girisAlan');const g=()=>a.style.display=c.checked?'':'none';c.addEventListener('change',g);g();})();</script>
<?php panel_bitir();
