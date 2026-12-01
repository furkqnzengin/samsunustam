<?php
// Satışlar / alışlar / teklifler listesi: dönem, cari, durum filtreleri, toplamlar, Excel
require __DIR__ . '/../inc/init.php';
require __DIR__ . '/../inc/panel.php';
require __DIR__ . '/../inc/servis.php';
$u = aktif_usta();
$uid = (int)$u['id'];
$tur = isset(BELGE_TURLERI[get('tur')]) ? get('tur') : 'satis';
[$turAd, $turCogul, $turIkon] = BELGE_TURLERI[$tur];

$donem = get('d', 'ay');
[$t0, $t1] = donem_araligi($donem, get('bas'), get('bit'));
$ara = mb_substr(get('q'), 0, 60);
$durum = get('durum');
$acik = get('acik') === '1';

$where = ['b.usta_id = ?', 'b.tur = ?'];
$params = [$uid, $tur];
if ($t0) { $where[] = 'b.tarih >= ?'; $params[] = $t0; }
if ($t1) { $where[] = 'b.tarih <= ?'; $params[] = $t1; }
if ($ara !== '') { $where[] = '(b.musteri_ad LIKE ? OR b.belge_no LIKE ? OR b.no = ? OR b.aciklama LIKE ?)'; array_push($params, "%$ara%", "%$ara%", (int)$ara, "%$ara%"); }
if ($tur === 'teklif' && isset(TEKLIF_DURUMLARI[$durum])) { $where[] = 'b.durum = ?'; $params[] = $durum; }
$bt = belge_tutar_sql(); $bo = belge_odenen_sql();
$liste = rows("SELECT * FROM (SELECT b.*, $bt AS toplam, $bo AS odenen FROM belgeler b WHERE " . implode(' AND ', $where) . ') x'
    . ($acik && $tur !== 'teklif' ? ' WHERE toplam - odenen > 0.009' : '') . ' ORDER BY tarih DESC, id DESC LIMIT 1000', $params);

if (get('csv') === '1') {
    csv_gonder(tr_lower($turCogul) . '.csv', ['No', 'Tarih', 'Belge no', $tur === 'alis' ? 'Tedarikçi' : 'Müşteri', 'Toplam', $tur === 'teklif' ? 'Durum' : 'Ödenen', $tur === 'teklif' ? '' : 'Kalan'],
        array_map(fn($r) => [$r['no'], date('d.m.Y', strtotime($r['tarih'])), $r['belge_no'], $r['musteri_ad'], number_format((float)$r['toplam'], 2, ',', ''),
            $tur === 'teklif' ? TEKLIF_DURUMLARI[$r['durum'] ?? 'bekliyor'][0] : number_format((float)$r['odenen'], 2, ',', ''),
            $tur === 'teklif' ? '' : number_format((float)$r['toplam'] - (float)$r['odenen'], 2, ',', '')], $liste));
}

$toplam = array_sum(array_column($liste, 'toplam'));
$kalan = array_sum(array_map(fn($r) => max(0, (float)$r['toplam'] - (float)$r['odenen']), $liste));
$qs = fn(array $ek) => '?' . http_build_query(array_filter(array_merge(['tur' => $tur, 'd' => $donem, 'bas' => get('bas'), 'bit' => get('bit'), 'q' => $ara, 'durum' => $durum, 'acik' => $acik ? '1' : ''], $ek), 'strlen'));

panel_basla('usta', 'belgeler.php?tur=' . $tur, $turCogul, count($liste) . ' kayıt · Toplam <b>' . para($toplam) . '</b>' . ($tur !== 'teklif' && $kalan > 0.009 ? ' · <span class="down">' . ($tur === 'alis' ? 'ödenecek ' : 'tahsil edilecek ') . para($kalan) . '</span>' : ''));
?>
<div class="card">
  <div class="filtre2"><?= donem_linkleri($donem, $qs) ?></div>
  <form method="get" class="filtre2"><input type="hidden" name="tur" value="<?= $tur ?>"><input type="hidden" name="d" value="aralik">
    <input class="inp" type="date" name="bas" value="<?= e($t0 ?? '') ?>"> – <input class="inp" type="date" name="bit" value="<?= e($t1 ?? '') ?>">
    <?php if ($tur === 'teklif'): ?><select class="inp" name="durum"><option value="">Tüm durumlar</option><?php foreach (TEKLIF_DURUMLARI as $k => [$ad]): ?><option value="<?= $k ?>" <?= $durum === $k ? 'selected' : '' ?>><?= $ad ?></option><?php endforeach; ?></select>
    <?php else: ?><label class="chk"><input type="checkbox" name="acik" value="1" <?= $acik ? 'checked' : '' ?>> <?= $tur === 'alis' ? 'Ödenmemişler' : 'Tahsil edilmemişler' ?></label><?php endif; ?>
    <input class="inp grow" name="q" value="<?= e($ara) ?>" placeholder="No, <?= $tur === 'alis' ? 'tedarikçi' : 'müşteri' ?>, fatura no…">
    <button class="btn btn-main">🔍 Filtrele</button>
    <a class="btn btn-soft" href="<?= e($qs(['csv' => '1'])) ?>">⬇ Excel</a>
    <a class="btn btn-main" href="belge.php?tur=<?= $tur ?>">+ Yeni <?= tr_lower($turAd) ?></a>
  </form>
  <?php if ($liste): ?><div class="scroll"><table class="tbl">
    <tr><th>No</th><th>Tarih</th><th><?= $tur === 'alis' ? 'Tedarikçi' : 'Müşteri' ?></th><th class="hide-m">Belge no</th><th>Toplam</th><th>Durum</th></tr>
    <?php foreach ($liste as $r): $k = (float)$r['toplam'] - (float)$r['odenen']; ?>
      <tr onclick="location='belge.php?id=<?= $r['id'] ?>'" style="cursor:pointer"><td><b>#<?= (int)$r['no'] ?></b></td><td><small><?= date('d.m.Y', strtotime($r['tarih'])) ?></small><?= $r['vade'] && $tur !== 'teklif' && $k > 0.009 && $r['vade'] < date('Y-m-d') ? ' <span class="pill p-red">Vadesi geçti</span>' : '' ?></td>
        <td><?= e($r['musteri_ad'] ?: '—') ?></td><td class="hide-m"><small><?= e($r['belge_no'] ?: '—') ?></small></td><td><b><?= para($r['toplam']) ?></b></td><td><?= belge_durum_pill($r, $k) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
  <?php else: ?><div class="emptybox"><div style="font-size:40px"><?= $turIkon ?></div><p>Bu filtrelere uygun <?= tr_lower($turAd) ?> yok.</p><p><a class="btn btn-main" href="belge.php?tur=<?= $tur ?>">+ Yeni <?= tr_lower($turAd) ?></a></p></div><?php endif; ?>
</div>
<?php panel_bitir();
