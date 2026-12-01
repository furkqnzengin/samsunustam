-- Samsun Ustam veritabanı şeması (MySQL 5.7+ / MariaDB 10.3+)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS kullanicilar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad VARCHAR(100) NOT NULL,
  eposta VARCHAR(190) NOT NULL UNIQUE,
  telefon VARCHAR(20) NULL,
  sifre VARCHAR(255) NOT NULL,
  rol ENUM('admin','usta','personel') NOT NULL DEFAULT 'usta',
  son_giris DATETIME NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS kategoriler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad VARCHAR(100) NOT NULL,
  slug VARCHAR(120) NOT NULL UNIQUE,
  ikon VARCHAR(16) NOT NULL DEFAULT '🔧',
  aciklama VARCHAR(255) NULL,
  sira INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS hizmetler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kategori_id INT UNSIGNED NOT NULL,
  ad VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NOT NULL UNIQUE,
  sira INT NOT NULL DEFAULT 0,
  FOREIGN KEY (kategori_id) REFERENCES kategoriler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS ilceler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad VARCHAR(60) NOT NULL,
  slug VARCHAR(80) NOT NULL UNIQUE,
  sira INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS paketler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad VARCHAR(80) NOT NULL,
  aciklama VARCHAR(255) NULL,
  ozellikler TEXT NULL,
  fiyat VARCHAR(60) NULL,
  one_cikar TINYINT(1) NOT NULL DEFAULT 0,
  sira INT NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS ustalar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kullanici_id INT UNSIGNED NOT NULL UNIQUE,
  ad_soyad VARCHAR(100) NOT NULL,
  slug VARCHAR(140) NOT NULL UNIQUE,
  meslek VARCHAR(100) NOT NULL,
  telefon VARCHAR(20) NOT NULL,
  whatsapp VARCHAR(20) NULL,
  adres VARCHAR(255) NULL,
  hakkinda TEXT NULL,
  tecrube_yil SMALLINT UNSIGNED NULL,
  kesif_ucretsiz TINYINT(1) NOT NULL DEFAULT 0,
  acil_hizmet TINYINT(1) NOT NULL DEFAULT 0,
  belgeli TINYINT(1) NOT NULL DEFAULT 0,
  belge_dosya VARCHAR(255) NULL,
  foto VARCHAR(255) NULL,
  durum ENUM('beklemede','aktif','askida','reddedildi') NOT NULL DEFAULT 'beklemede',
  red_nedeni VARCHAR(255) NULL,
  servis_sektor VARCHAR(20) NULL,
  rapor_notu TEXT NULL,
  firma_unvan VARCHAR(150) NULL,
  firma_logo VARCHAR(255) NULL,
  vergi_dairesi VARCHAR(80) NULL,
  vergi_no VARCHAR(20) NULL,
  kabul_metni TEXT NULL,
  teslim_metni TEXT NULL,
  kdv_varsayilan TINYINT UNSIGNED NOT NULL DEFAULT 0,
  paket_id INT UNSIGNED NULL,
  paket_bitis DATE NULL,
  uyelik_bitis DATE NULL,
  puan DECIMAL(2,1) NOT NULL DEFAULT 0,
  yorum_sayisi INT UNSIGNED NOT NULL DEFAULT 0,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
  FOREIGN KEY (paket_id) REFERENCES paketler(id) ON DELETE SET NULL,
  INDEX (durum)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS usta_hizmet (
  usta_id INT UNSIGNED NOT NULL,
  hizmet_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (usta_id, hizmet_id),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (hizmet_id) REFERENCES hizmetler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usta_ilce (
  usta_id INT UNSIGNED NOT NULL,
  ilce_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (usta_id, ilce_id),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (ilce_id) REFERENCES ilceler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS fotograflar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  dosya VARCHAR(255) NOT NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS yorumlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  ad VARCHAR(80) NOT NULL,
  mahalle VARCHAR(80) NULL,
  puan TINYINT UNSIGNED NOT NULL,
  metin TEXT NOT NULL,
  durum ENUM('beklemede','yayinda','gizli') NOT NULL DEFAULT 'beklemede',
  usta_yaniti TEXT NULL,
  ip VARCHAR(45) NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  INDEX (durum)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS talepler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  ad VARCHAR(80) NOT NULL,
  telefon VARCHAR(20) NOT NULL,
  ilce_id INT UNSIGNED NULL,
  mesaj TEXT NOT NULL,
  durum ENUM('yeni','goruldu','yanitlandi') NOT NULL DEFAULT 'yeni',
  ip VARCHAR(45) NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (ilce_id) REFERENCES ilceler(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS paket_talepleri (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  paket_id INT UNSIGNED NOT NULL,
  durum ENUM('yeni','gorusuldu') NOT NULL DEFAULT 'yeni',
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (paket_id) REFERENCES paketler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Günlük sayaçlar: profil görüntülenme, arama ve WhatsApp tıklamaları
CREATE TABLE IF NOT EXISTS olaylar (
  usta_id INT UNSIGNED NOT NULL,
  tur ENUM('goruntuleme','arama','whatsapp') NOT NULL,
  tarih DATE NOT NULL,
  adet INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (usta_id, tur, tarih),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Günlük hizmet arama sayaçları ("Samsun bu hafta ne arıyor?")
CREATE TABLE IF NOT EXISTS aramalar (
  hizmet_id INT UNSIGNED NOT NULL,
  tarih DATE NOT NULL,
  adet INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (hizmet_id, tarih),
  FOREIGN KEY (hizmet_id) REFERENCES hizmetler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ayarlar (
  anahtar VARCHAR(60) PRIMARY KEY,
  deger TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ===== Servis takip (usta paneli) =====
CREATE TABLE IF NOT EXISTS servisler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  no INT UNSIGNED NOT NULL,
  sektor VARCHAR(20) NOT NULL,
  musteri_ad VARCHAR(100) NOT NULL,
  musteri_tel VARCHAR(20) NULL,
  musteri_firma VARCHAR(120) NULL,
  anahtar VARCHAR(60) NULL,
  baslik VARCHAR(200) NOT NULL,
  ozel TEXT NULL,
  sikayet TEXT NULL,
  yapilan TEXT NULL,
  kontrol TEXT NULL,
  durum ENUM('kabul','islemde','parca','hazir','teslim','iptal') NOT NULL DEFAULT 'kabul',
  giris_tarihi DATETIME NOT NULL,
  tahmini_teslim DATE NULL,
  teslim_tarihi DATETIME NULL,
  sonraki_bakim VARCHAR(120) NULL,
  garanti VARCHAR(120) NULL,
  iskonto DECIMAL(12,2) NOT NULL DEFAULT 0,
  kdv TINYINT UNSIGNED NOT NULL DEFAULT 0,
  notlar TEXT NULL,
  rapor_token CHAR(32) NOT NULL,
  musteri_id INT UNSIGNED NULL,
  kart_id INT UNSIGNED NULL,
  danisman VARCHAR(100) NULL,
  teknisyen VARCHAR(100) NULL,
  getiren VARCHAR(255) NULL,
  km INT UNSIGNED NULL,
  yakit TINYINT UNSIGNED NULL,
  ekspertiz TEXT NULL,
  sigorta TEXT NULL,
  musteri_notu TEXT NULL,
  etiket VARCHAR(60) NULL,
  imza_kabul_usta MEDIUMTEXT NULL,
  imza_kabul_musteri MEDIUMTEXT NULL,
  imza_teslim_usta MEDIUMTEXT NULL,
  imza_teslim_musteri MEDIUMTEXT NULL,
  eski_no VARCHAR(30) NULL,
  aktarim_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  guncelleme DATETIME NULL,
  UNIQUE KEY (rapor_token),
  INDEX (usta_id, durum),
  INDEX (usta_id, anahtar),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS servis_kalemleri (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  servis_id INT UNSIGNED NOT NULL,
  tur ENUM('iscilik','parca','diger') NOT NULL DEFAULT 'iscilik',
  aciklama VARCHAR(200) NOT NULL,
  adet DECIMAL(10,2) NOT NULL DEFAULT 1,
  birim_fiyat DECIMAL(12,2) NOT NULL DEFAULT 0,
  birim VARCHAR(20) NOT NULL DEFAULT 'Adet',
  kdv TINYINT UNSIGNED NULL,
  sira SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  urun_id INT UNSIGNED NULL,
  FOREIGN KEY (servis_id) REFERENCES servisler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS servis_odemeleri (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  servis_id INT UNSIGNED NOT NULL,
  tutar DECIMAL(12,2) NOT NULL,
  yontem ENUM('nakit','kart','havale','diger') NOT NULL DEFAULT 'nakit',
  tarih DATE NOT NULL,
  aciklama VARCHAR(200) NULL,
  hesap_id INT UNSIGNED NULL,
  aktarim_id INT UNSIGNED NULL,
  FOREIGN KEY (servis_id) REFERENCES servisler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS servis_fotolari (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  servis_id INT UNSIGNED NOT NULL,
  dosya VARCHAR(255) NOT NULL,
  etiket ENUM('once','sonra','diger') NOT NULL DEFAULT 'diger',
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (servis_id) REFERENCES servisler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- Ustanın elle girdiği gelir ve giderler (servis tahsilatları servis_odemeleri tablosunda)
CREATE TABLE IF NOT EXISTS kasa (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  tur ENUM('gelir','gider') NOT NULL,
  kategori VARCHAR(60) NOT NULL,
  tutar DECIMAL(12,2) NOT NULL,
  tarih DATE NOT NULL,
  aciklama VARCHAR(200) NULL,
  hesap_id INT UNSIGNED NULL,
  musteri_id INT UNSIGNED NULL,
  belge_id INT UNSIGNED NULL,
  yontem VARCHAR(10) NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (usta_id, tarih),
  INDEX (musteri_id),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ===== İş ilanları: ustaların eleman ilanları ve iş arayanlar =====
CREATE TABLE IF NOT EXISTS ilanlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  baslik VARCHAR(120) NOT NULL,
  hizmet_id INT UNSIGNED NULL,
  ilce_id INT UNSIGNED NULL,
  calisma VARCHAR(40) NOT NULL,
  tecrube VARCHAR(40) NOT NULL,
  ucret VARCHAR(80) NULL,
  aciklama TEXT NOT NULL,
  tel_goster TINYINT(1) NOT NULL DEFAULT 1,
  basvuru_al TINYINT(1) NOT NULL DEFAULT 1,
  durum ENUM('aktif','pasif','doldu','gizli') NOT NULL DEFAULT 'aktif',
  bitis DATE NOT NULL,
  goruntulenme INT UNSIGNED NOT NULL DEFAULT 0,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (durum, bitis),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (hizmet_id) REFERENCES hizmetler(id) ON DELETE SET NULL,
  FOREIGN KEY (ilce_id) REFERENCES ilceler(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS ilan_basvurulari (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ilan_id INT UNSIGNED NOT NULL,
  ad VARCHAR(80) NOT NULL,
  telefon VARCHAR(20) NOT NULL,
  mesaj TEXT NULL,
  durum ENUM('yeni','goruldu','olumlu','olumsuz') NOT NULL DEFAULT 'yeni',
  ip VARCHAR(45) NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ilan_id) REFERENCES ilanlar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS is_arayanlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ad VARCHAR(80) NOT NULL,
  telefon VARCHAR(20) NOT NULL,
  whatsapp TINYINT(1) NOT NULL DEFAULT 1,
  hizmet_id INT UNSIGNED NULL,
  meslek VARCHAR(100) NOT NULL,
  ilce_id INT UNSIGNED NULL,
  tecrube VARCHAR(40) NOT NULL,
  calisma VARCHAR(40) NOT NULL,
  aciklama TEXT NULL,
  durum ENUM('beklemede','yayinda','gizli','kaldirildi') NOT NULL DEFAULT 'beklemede',
  token CHAR(32) NOT NULL,
  ip VARCHAR(45) NULL,
  bitis DATE NOT NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (token),
  INDEX (durum, bitis),
  FOREIGN KEY (hizmet_id) REFERENCES hizmetler(id) ON DELETE SET NULL,
  FOREIGN KEY (ilce_id) REFERENCES ilceler(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- "Beni hatırla" girişleri: tarayıcıda selector:dogrulayici çerezi, veritabanında doğrulayıcının özeti tutulur
CREATE TABLE IF NOT EXISTS hatirla_tokenlari (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kullanici_id INT UNSIGNED NOT NULL,
  selector CHAR(18) NOT NULL UNIQUE,
  dogrulayici CHAR(64) NOT NULL,
  bitis DATETIME NOT NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (kullanici_id),
  FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Usta paneli: müşteri kartları, araç/cihaz kartları, personel =====
CREATE TABLE IF NOT EXISTS musteriler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  tip ENUM('bireysel','kurumsal') NOT NULL DEFAULT 'bireysel',
  ad_soyad VARCHAR(100) NOT NULL,
  unvan VARCHAR(150) NULL,
  tc_vkn VARCHAR(11) NULL,
  vergi_dairesi VARCHAR(80) NULL,
  telefon VARCHAR(20) NULL,
  eposta VARCHAR(150) NULL,
  adres VARCHAR(255) NULL,
  sehir VARCHAR(40) NULL,
  etiket VARCHAR(60) NULL,
  aciklama TEXT NULL,
  cari_tur ENUM('musteri','tedarikci') NOT NULL DEFAULT 'musteri',
  acilis_bakiye DECIMAL(12,2) NOT NULL DEFAULT 0,
  aktarim_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (usta_id, telefon),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS kartlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  musteri_id INT UNSIGNED NULL,
  sektor VARCHAR(20) NOT NULL,
  anahtar VARCHAR(60) NULL,
  baslik VARCHAR(200) NOT NULL,
  ozel TEXT NULL,
  belge VARCHAR(255) NULL,
  notlar TEXT NULL,
  aktarim_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  guncelleme DATETIME NULL,
  INDEX (usta_id, anahtar),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (musteri_id) REFERENCES musteriler(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS personel (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  ad VARCHAR(100) NOT NULL,
  gorev ENUM('danisman','teknisyen','diger') NOT NULL DEFAULT 'teknisyen',
  telefon VARCHAR(20) NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  kullanici_id INT UNSIGNED NULL,
  yetkiler VARCHAR(255) NULL,
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- ===== İşletme: kasa-banka, ürün/stok, alış-satış-teklif, randevu, veri aktarımı =====
CREATE TABLE IF NOT EXISTS hesaplar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  ad VARCHAR(80) NOT NULL,
  tur ENUM('kasa','banka','pos') NOT NULL DEFAULT 'kasa',
  iban VARCHAR(40) NULL,
  acilis DECIMAL(12,2) NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS urunler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  tur ENUM('urun','hizmet') NOT NULL DEFAULT 'urun',
  kod VARCHAR(40) NULL,
  barkod VARCHAR(40) NULL,
  ad VARCHAR(150) NOT NULL,
  kategori VARCHAR(60) NULL,
  birim VARCHAR(20) NOT NULL DEFAULT 'Adet',
  alis_fiyat DECIMAL(12,2) NOT NULL DEFAULT 0,
  satis_fiyat DECIMAL(12,2) NOT NULL DEFAULT 0,
  kdv TINYINT UNSIGNED NOT NULL DEFAULT 20,
  stok_takip TINYINT(1) NOT NULL DEFAULT 1,
  kritik_stok DECIMAL(12,2) NULL,
  raf VARCHAR(40) NULL,
  aciklama VARCHAR(255) NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  aktarim_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (usta_id, ad),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS belgeler (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  tur ENUM('satis','alis','teklif') NOT NULL,
  no INT UNSIGNED NOT NULL,
  musteri_id INT UNSIGNED NULL,
  musteri_ad VARCHAR(150) NULL,
  tarih DATE NOT NULL,
  vade DATE NULL,
  belge_no VARCHAR(40) NULL,
  durum ENUM('bekliyor','onaylandi','reddedildi','donustu') NULL,
  iskonto DECIMAL(12,2) NOT NULL DEFAULT 0,
  aciklama TEXT NULL,
  kaynak_id INT UNSIGNED NULL,
  servis_id INT UNSIGNED NULL,
  token CHAR(24) NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (usta_id, tur, tarih),
  INDEX (musteri_id),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (musteri_id) REFERENCES musteriler(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS belge_kalemleri (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  belge_id INT UNSIGNED NOT NULL,
  urun_id INT UNSIGNED NULL,
  tur VARCHAR(10) NOT NULL DEFAULT 'parca',
  aciklama VARCHAR(200) NOT NULL,
  birim VARCHAR(20) NOT NULL DEFAULT 'Adet',
  adet DECIMAL(10,2) NOT NULL DEFAULT 1,
  birim_fiyat DECIMAL(12,2) NOT NULL DEFAULT 0,
  kdv TINYINT UNSIGNED NULL,
  sira SMALLINT NOT NULL DEFAULT 0,
  FOREIGN KEY (belge_id) REFERENCES belgeler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS stok_hareketleri (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  urun_id INT UNSIGNED NOT NULL,
  miktar DECIMAL(12,2) NOT NULL,
  kaynak ENUM('acilis','sayim','alis','satis','servis') NOT NULL,
  belge_id INT UNSIGNED NULL,
  servis_id INT UNSIGNED NULL,
  tarih DATE NOT NULL,
  aciklama VARCHAR(200) NULL,
  aktarim_id INT UNSIGNED NULL,
  INDEX (urun_id),
  INDEX (servis_id),
  INDEX (belge_id),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (urun_id) REFERENCES urunler(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS randevular (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  musteri_id INT UNSIGNED NULL,
  kart_id INT UNSIGNED NULL,
  ad VARCHAR(100) NOT NULL,
  telefon VARCHAR(20) NULL,
  konu VARCHAR(200) NULL,
  plaka VARCHAR(40) NULL,
  tarih DATETIME NOT NULL,
  sure_dk SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  personel VARCHAR(100) NULL,
  durum ENUM('bekliyor','geldi','gelmedi','iptal') NOT NULL DEFAULT 'bekliyor',
  notlar VARCHAR(500) NULL,
  servis_id INT UNSIGNED NULL,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (usta_id, tarih),
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE,
  FOREIGN KEY (musteri_id) REFERENCES musteriler(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

CREATE TABLE IF NOT EXISTS aktarimlar (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usta_id INT UNSIGNED NOT NULL,
  tur ENUM('cari','urun','servis') NOT NULL,
  dosya VARCHAR(150) NOT NULL,
  satir INT UNSIGNED NOT NULL DEFAULT 0,
  ozet TEXT NULL,
  onceki MEDIUMTEXT NULL,
  geri_alindi TINYINT(1) NOT NULL DEFAULT 0,
  olusturma DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usta_id) REFERENCES ustalar(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
