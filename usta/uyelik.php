<?php
// Üyeliğim: panel üyeliğinin bitiş tarihi ve yenileme için iletişim
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
$u = aktif_usta();
$ud = uyelik_durum($u);
$tel = ayar('site_telefon');
$wa = ayar('site_whatsapp') ?: $tel;
$mesaj = 'Merhaba, Samsun Ustam panel üyeliğimi yenilemek istiyorum. ' . ($u['firma_unvan'] ?: $u['ad_soyad']) . ' · ' . tel_goster($u['telefon']);

panel_basla('usta', 'uyelik.php', 'Üyeliğim');
?>
<div class="card" style="text-align:center;padding:36px">
  <div style="font-size:52px"><?= $ud['bitti'] ? '⛔' : ($ud['yaklasiyor'] ? '⏳' : '✅') ?></div>
  <?php if (!$ud['bitis']): ?>
    <h2 style="justify-content:center">Üyeliğin aktif</h2><p class="muted">Süre sınırı yok. Paneli dilediğin gibi kullanabilirsin.</p>
  <?php elseif ($ud['bitti']): ?>
    <h2 style="justify-content:center">Üyelik süren doldu</h2>
    <p>Bitiş tarihi: <b><?= date('d.m.Y', strtotime($ud['bitis'])) ?></b> (<?= -$ud['kalan'] ?> gün önce)</p>
    <p class="muted">Kayıtların silinmedi; hepsini görebilir ve Excel'e aktarabilirsin. Yeni servis kabulü, satış, tahsilat, düzenleme gibi işlemler üyeliğin yenilenince açılır.</p>
  <?php else: ?>
    <h2 style="justify-content:center">Üyeliğin aktif</h2>
    <p>Bitiş tarihi: <b><?= date('d.m.Y', strtotime($ud['bitis'])) ?></b> · <?= $ud['kalan'] === 0 ? '<b class="down">bugün bitiyor</b>' : '<b class="' . ($ud['yaklasiyor'] ? 'down' : '') . '">' . $ud['kalan'] . ' gün kaldı</b>' ?></p>
  <?php endif; ?>
  <?php if ($ud['bitis'] && !aktif_personel()): ?>
    <p style="margin-top:18px">Üyeliğini yenilemek için bize ulaş:</p>
    <p><?php if ($wa): ?><a class="btn btn-main" target="_blank" rel="noopener" href="<?= e(wa_link($wa, $mesaj)) ?>">💬 WhatsApp ile yenile</a> <?php endif; ?>
      <?php if ($tel): ?><a class="btn btn-soft" href="tel:<?= e($tel) ?>">📞 <?= e(tel_goster($tel)) ?></a><?php endif; ?>
      <?php if (ayar('site_eposta')): ?> <a class="btn btn-ghost" href="mailto:<?= e(ayar('site_eposta')) ?>?subject=<?= rawurlencode('Üyelik yenileme') ?>">✉️ E-posta</a><?php endif; ?></p>
  <?php elseif (aktif_personel() && $ud['bitti']): ?><p>Üyeliğin yenilenmesi için işletme sahibine haber ver.</p><?php endif; ?>
</div>
<?php panel_bitir();
