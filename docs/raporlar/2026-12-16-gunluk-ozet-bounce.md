# Günlük özet e-postalarının geri dönmesi — inceleme ve düzeltme raporu

**Tarih:** 16.12.2026
**Kapsam:** Aşama 39 günlük özet (`notifications:send-digest`), tüm e-posta bildirimleri

## Belirti

20.10.2026 – 02.12.2026 arasında günlük özet 10 sabah gönderildi; her seferinde iki
alıcıya giden ileti "alan adı bulunamadı" hatasıyla geri döndü (toplam 20 bounce):

| Alıcı | Hata | İlk / son |
|---|---|---|
| `test@test.com` | test.com alanı bulunamadı | 20.10 / 02.12 |
| `finans.personel@example.com` | example.com alanı bulunamadı | 20.10 / 02.12 |

02.12'den sonra yeni okunmamış bildirim olmadığı için özet gitmedi; sorun kendiliğinden
çözülmüş değildi, bir sonraki vade uyarısında tekrar edecekti.

## Kök neden

1. İki adres seeder'dan gelmiyor (`DatabaseSeeder` yalnızca `*@dental-erp.test` açar);
   canlı QA sırasında personel ekranından elle açılmış hesaplar.
2. `DailyDigestService` yalnızca `status=active` ve `daily_digest=true` süzüyor;
   `daily_digest` varsayılanı `true`. Adresin teslim edilebilirliğine bakan bir yer yok.
3. Personel ve platform hesap formları yalnızca `email` biçim kuralı uyguluyor; rezerve
   veya sahte alan adlı adres kabul ediliyor.
4. Geri dönen adresi kaydeden bir mekanizma yok; aynı adrese her gün yeniden gönderiliyor.

Etki: Gönderen hesabın itibarı her bounce ile düşer; gerçek kullanıcılara giden
e-postaların spam'e düşme riski artar.

## Düzeltme

| Katman | Değişiklik |
|---|---|
| Merkezi koruma | `User::routeNotificationForMail()` teslim edilemeyen adreste `null` döner; Laravel `MailChannel` iletiyi atlar. Davet, şifre sıfırlama, günlük özet hep birlikte korunur. |
| Kural | `App\Support\Mail\EmailDeliverability`: `config('mail.undeliverable_domains')` (varsayılan: example.com/net/org, test.com, `.test`, `.example`, `.invalid`, `.localhost`) + `email_bounced_at`. |
| Bounce kaydı | `users.email_bounced_at` kolonu; `php artisan users:mark-bounced {email} [--clear]`. E-posta değişince işaret temizlenir. |
| Özet | `DailyDigestService` bounce işaretli ve teslim edilemeyen kullanıcıya özeti kuyruğa almaz. |
| Girdi doğrulama | `App\Rules\DeliverableEmail` personel ve platform hesap formlarında. |
| Test | `tests/Feature/Notifications/EmailDeliverabilityTest.php` (6 senaryo). `phpunit.xml` listeyi boşaltır; fabrika adresleri `example.*` olduğu için mevcut testler etkilenmez. |

## Dağıtım sonrası

```bash
php artisan migrate --force
php artisan users:mark-bounced test@test.com
php artisan users:mark-bounced finans.personel@example.com
```

Alan adı listesi zaten bu iki adresi engeller; işaretleme kalıcı kayıt içindir.
QA hesaplarının gerçekten kullanılmıyorsa pasife alınması önerilir.

## Sonraki adımlar (bu değişikliğe dahil değil)

- Gmail SMTP yerine Amazon SES: SNS bounce/complaint bildirimi `email_bounced_at`'i
  otomatik doldurabilir; şu an işaretleme elle.
- Canlı dışı ortamlarda `Mail::alwaysTo()` ile tüm e-postaların tek adrese yönlendirilmesi.
- Yerel geliştirmede `.test` adreslerini log'da görmek için
  `MAIL_UNDELIVERABLE_DOMAINS` değişkeniyle liste daraltılabilir.
