# Laravel SAP Models

[![Latest Version on Packagist](https://img.shields.io/packagist/v/alixcan/laravel-sap-models.svg?style=flat-square)](https://packagist.org/packages/alixcan/laravel-sap-models)
[![Tests](https://github.com/alixcan/laravel-sap-models/actions/workflows/run-tests.yml/badge.svg)](https://github.com/alixcan/laravel-sap-models/actions/workflows/run-tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/alixcan/laravel-sap-models.svg?style=flat-square)](https://packagist.org/packages/alixcan/laravel-sap-models)

[English](README.md) | **Türkçe**

SAP Business One 9.3 tabloları için, kategori kategori yayınlanabilen salt okunur Eloquent modelleri (12 kategori, 2.546 tablo). PHP 8.3+, Laravel 12 ve 13.

## Kurulum

```bash
composer require alixcan/laravel-sap-models
```

SAP bağlantısını ekleyin. Uygulamanızın varsayılan veritabanı (ör. MySQL) aynı kalır:

```bash
php artisan sap:connection            # sorarak ilerler
php artisan sap:connection sap_live --host=10.0.0.5 --database=SBODemo --username=reader --encryption=trust
```

Komut bağlantıyı `config/database.php` dosyasına, değerleri `.env` dosyasına yazar. Şifre bir seçenek değildir, çünkü terminal geçmişinde kalırdı: sorulduğunda girin ya da `.env` içinde `SAP_DB_PASSWORD` olarak tanımlayın. Değişken adları bağlantı adından gelir (`sap_live` için `SAP_LIVE_DB_HOST`).

Elle eklemek isterseniz:

```php
'sap' => [
    'driver' => 'sqlsrv',
    'read' => [
        'host' => [env('SAP_DB_HOST', 'localhost')],
    ],
    // Host yok: Laravel her yazmayı reddeder. --writable modeller için bir host gerekir.
    'write' => [
        'host' => [],
    ],
    'port' => env('SAP_DB_PORT', '1433'),
    'database' => env('SAP_DB_DATABASE'),
    'username' => env('SAP_DB_USERNAME'),
    'password' => env('SAP_DB_PASSWORD', ''),
    'charset' => 'utf8',
    'prefix' => '',
    'prefix_indexes' => true,
    'date_format' => 'Ymd H:i:s.v',
    'encrypt' => env('SAP_DB_ENCRYPT', 'yes'),
    'trust_server_certificate' => env('SAP_DB_TRUST_SERVER_CERTIFICATE', '1'),
],
```

`date_format` bu pakete ait bir ayardır. Oturum dili Türkçe olan SQL Server, Laravel'in gönderdiği `2026-12-03` değerini `datetime` alanlarında 12 Mart okuyabilir; bu ayar varsa paket tarihleri her dilde aynı okunan `20261203` biçiminde gönderir. Bağlantıyı kendiniz tanımladıysanız bu satırı ekleyin.

`--encryption` değerleri: `trust` (şifreli, sunucunun kendi imzaladığı sertifikayı kabul eder; varsayılan), `verify` (şifreli, sertifikayı doğrular), `none` (şifresiz). ODBC Driver 18 varsayılan olarak şifreli bağlanır; eski SQL Server sürümlerinde SSL/TLS hatası alırsanız `SAP_DB_ENCRYPT=no` yapın.

## Modelleri yayınlama

```bash
php artisan sap:publish                                   # sorarak ilerler
php artisan sap:publish --administration                  # tek kategori
php artisan sap:publish --banking --finance --connection=sap_live --fillable
php artisan sap:publish --table=OCRD,ORDR,RDR1            # tek tek tablolar
php artisan sap:publish --all
```

Modeller `app/Models/SAP/{Kategori}/{TABLO}.php` olarak yazılır, ör. `App\Models\SAP\Administration\OUSR`.

| Seçenek | Açıklama |
|---|---|
| `--administration`, `--banking`, ... | Kategoriler. Tam liste: `php artisan sap:publish --help` |
| `--all` | Tüm kategoriler |
| `--table=` | Virgülle ayrılmış tablolar |
| `--connection=` | Modellere yazılacak bağlantı (varsayılan `sap`) |
| `--fillable` | Tüm alanlarla `$fillable` ekler |
| `--no-relations` | İlişkileri eklemez |
| `--path=`, `--namespace=` | Hedef klasör ve namespace |
| `--writable` | Salt okunur trait'i eklemez |
| `--force` | Var olan modellerin üzerine yazar |

Varsayılanları değiştirmek için: `php artisan vendor:publish --tag=sap-models-config`

## Kullanıcı tabloları (UDT)

`@TABLO_ADI` gibi kullanıcı tanımlı tablolar için **yazılabilir** model üretir:

```bash
php artisan sap:make-udt                                          # sorarak ilerler
php artisan sap:make-udt @ALIX_GUN_CARPAN --connection=sap_write  # alanları SAP'den okur
php artisan sap:make-udt ORAN --field=U_Ad,U_Oran:decimal,U_Tarih:date   # alanları siz yazarsınız
```

Model `app/Models/SAP/UDT/ALIXGUNCARPAN.php` olarak yazılır. `$fillable`; `Name`, `U_` alanları ve anahtardan oluşur. Alan tipleri: `string` (varsayılan), `int`, `decimal`, `date`. Anahtar `Code` değilse `--key=DocEntry,LineId` gibi belirtin.

`sap:connection` varsayılan olarak yazmayı reddeden bir bağlantı ekler. UDT'ler için yazabilen ayrı bir bağlantı ekleyin, mümkünse yalnızca `@` tablolarına yazabilen bir kullanıcıyla:

```bash
php artisan sap:connection sap_write --writable
```

### Yazarken bilinmesi gerekenler

- **Yetkiler:** Paket, `sap_write` üzerinden ham sorguyla SAP'nin kendi tablolarına yazılmasını engelleyemez (`DB::connection('sap_write')->table('OCRD')->update(...)`). Bu bağlantının kullanıcısına yalnızca ilgili `@` tablolarında yazma yetkisi verin.
- **Transaction:** `DB::transaction()` varsayılan bağlantıda çalışır ve UDT kayıtlarını geri almaz. `DB::connection('sap_write')->transaction(...)` kullanın. Uygulamanızın veritabanı ile SAP tek bir transaction'da birleşemez.
- **`Code`:** Değeri siz verirsiniz ve benzersiz olmalıdır. "En büyük + 1" yöntemi, aynı anda gelen iki kayıtta çakışır ve ikincisi hata alır.
- **Tarihler:** Modellere ve sorgulara Carbon nesnesi verin, `'20261203'` gibi bir metin değil: Laravel modelde yalnızca rakamdan oluşan metni Unix zamanı sayar.
- **UDO tabloları:** Bir UDO'ya (kullanıcı tanımlı nesne) bağlı tablolara doğrudan yazmayın: numaraları ve geçmişi SAP yönetir. DI API veya Service Layer kullanın.
- **Kendi bağlantınız:** `write` host'u boş (`''` veya `[]`) olan bir bağlantıyı komutlar salt okunur sayar. UDT'ler için ayrı bir bağlantı ekleyin.

## Model şablonunu değiştirme

```bash
php artisan vendor:publish --tag=sap-models-stubs
```

`stubs/sap-models/` altındaki `model.stub` (sınıf), `relation.stub` (ilişki metodu) ve `udt.stub` (kullanıcı tabloları) dosyalarını düzenleyin; komutlar bunları otomatik kullanır. Değiştirmediğiniz dosyayı silebilirsiniz, o zaman paketin kendi şablonu kullanılır.

Örneğin kendi base class'ınız için `extends Model` yerine `extends \App\Models\SapModel` yazın.

Yer tutucuları silmeyin: `{{ traits }}` gibi zorunlu biri eksikse, bilinmiyorsa veya satırında tek başına değilse komut hiçbir dosya yazmadan durur. Yalnızca `{{ docblock }}` ve `relation.stub` içindeki `{{ type }}` silinebilir.

## Salt okunur modeller

`ReadOnlyModel` trait'i Eloquent üzerinden yapılan her yazmayı (`save`, `create`, `delete`, toplu `update`, `upsert`, `truncate`...) `ReadOnlyModelException` ile durdurur.

`DB::connection('sap')->...` ile yazılan sorgular modelden geçmediği için trait'in kapsamı dışındadır. Bunları `sap:connection` ile eklenen bağlantı durdurur: `write` host listesi boş olduğundan Laravel yazma bağlantısı açamaz. Bu yüzden transaction'lar ve `Schema::getTables()` gibi şema sorguları da bu bağlantıda çalışmaz.

`DB::select()` ile gönderilen ham SQL okuma bağlantısını kullanır ve engellenmez. Kesin koruma için yalnızca okuma yetkisi olan bir veritabanı kullanıcısı kullanın.

## İlişkiler

İlişki yalnızca karşı tablonun modeli de yayınlandıysa eklenir. Sonradan yeni bir kategori yayınlarsanız, eski modellere ilişkilerin eklenmesi için onları `--force` ile yeniden yayınlayın; dosyalarda yaptığınız değişiklikler silinir.

```php
$order = ORDR::with('ocrdByCardCode', 'rdr1Rows')->find(7);

$order->ocrdByCardCode->CardName; // {tablo}By{Alan}: belongsTo
$order->rdr1Rows;                 // {tablo}Rows / {tablo}Row: hasMany / hasOne
```

Ters ilişkiler yalnızca gerçek başlık/satır tablolarında vardır (bağlantı alanı alt tablonun birincil anahtarının parçasıysa).

## Çok alanlı birincil anahtarlar

Eloquent bunları desteklemez; `find()` bu modellerde hata verir. Bunun yerine:

```php
RDR1::whereCompositeKey(['DocEntry' => 7, 'LineNum' => 0])->first();
```

`chunk()` ve `lazy()` için `orderBy()` ekleyin.

## Cast'ler

| SAP | Cast |
|---|---|
| Int, Identity | `integer` |
| Num | `decimal:6` (string döner, hassasiyet kaybolmaz) |
| Date | `date` |
| nVarChar, VarChar, Text | `string` |

`CASE` tablosunun sınıf adı `CASE_`'dir, çünkü `case` PHP'de ayrılmış bir kelimedir.

## Geliştirme

```bash
composer test
composer analyse
composer format
```

Değişiklikler için [CHANGELOG](CHANGELOG.md) dosyasına bakın.

## Lisans

MIT. Ayrıntılar için [LICENSE](LICENSE.md) dosyasına bakın.
