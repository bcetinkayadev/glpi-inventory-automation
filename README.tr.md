# Inventory Automation for GLPI

[English](README.md) · **Türkçe**

Varlık bazında envanter profilleri tanımlar ve zamanı gelen SNMP işlerini GLPI Inventory kuyruğuna ekler.

[Kurulum ZIP’i](https://github.com/bcetinkayadev/glpi-inventory-automation/releases/download/v0.1.1/glpi-inventory-automation-0.1.1.zip) · [SHA-256](https://github.com/bcetinkayadev/glpi-inventory-automation/releases/download/v0.1.1/glpi-inventory-automation-0.1.1.zip.sha256) · [Sürüm geçmişi](CHANGELOG.md)

| Sürüm | Eklenti dizini | Yerel test ortamı |
| --- | --- | --- |
| `0.1.1` · Ön sürüm | `fusinvopsautomation` | GLPI 12.0.2 · PHP 8.4 · MariaDB 11.8 |

## GLPI ekranı

![Envanter profilleri ve çalışma zamanları](docs/images/profiles.png)

Tarama yöntemini, atanmış Agent’ı ve sonraki çalışma zamanını aynı tabloda kontrol et. Durumlar örnek verilerdir. Sağdaki disk çubukları isteğe bağlı Disk Display eklentisine aittir.

*GLPI 12.0.2 · Türkçe arayüz · Örnek veriler*

## İlk kullanım

Bir deneme ağ cihazının otomasyon sekmesinde kayıtlı kimlik bilgisi, Agent ve aralık seç. Tek bir iş çalıştırıp Inventory görev geçmişini kontrol et. Ardından zamanlama için `dispatchDue` eylemini etkinleştir. Bilgisayarlar kendi Agent döngüsünde envanter iletir.

## Kurulum

Önce GLPI Inventory 1.7.0 etkin olmalıdır. Ağ envanteri destekleyen yetkili Agent ve GLPI zamanlayıcısı gerekir.

1. GLPI dosyalarını ve veritabanını yedekle. Önce bir test ortamı kullan.
2. Sürüm ekindeki `glpi-inventory-automation-0.1.1.zip` dosyasını indir ve SHA-256 değerini yanındaki dosyayla karşılaştır.
3. ZIP’i GLPI’nin `plugins/` dizinine aç. `plugins/fusinvopsautomation/setup.php` doğrudan bu konumda olmalı.
4. GLPI eklenti yönetiminden kur ve etkinleştir. Arayüz metinleri Türkçedir.

## Yetkiler ve veriler

Yalnızca envantere alınmasına izin verilen cihazları ve salt okunur SNMP bilgilerini kullan. Bakımdan önce zamanlamayı durdur. Kaldırma sırasında otomatik eylem ve profil tablosu silinir. Önce profilleri yedekle.

## Güncelleme ve geri dönüş

Aynı eklenti anahtarını kullanan kurulumda önce eklentiyi devre dışı bırak. Eski klasörü sakla ve yeni paketi temiz bir dizine aç. GLPI’nin güncelleme adımını çalıştırıp tekrar etkinleştir. Geri dönmek için birbiriyle uyumlu dosya ve veritabanı yedeğini birlikte yükle.

Önceki kurulum farklı bir anahtar kullanıyorsa tablo ve ayarları otomatik taşınmaz. Eski kurulumu kaldırmadan önce verileri test kopyasında doğrula. `archive/` etiketleri sürüm karşılaştırması içindir.

## Doğrulama

Yerel ve boş bir GLPI kurulumunda eklenti kurulumu ve etkinleştirme denendi. Gerçek cihaz, posta, dizin hizmeti ve kullanıcı oturumu gerektiren işlemleri kendi deneme ortamında doğrula.

[Değişiklikler](CHANGELOG.md) · [Güvenlik](SECURITY.md) · [Katkı](https://github.com/bcetinkayadev/glpi-inventory-automation/blob/main/CONTRIBUTING.md) · [Lisans](LICENSE)
