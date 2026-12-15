<?php

namespace App\Support\Mail;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Teslim edilemeyeceği bilinen adreslere e-posta gönderilmez: RFC 2606/6761
 * rezerve alan adları, QA için açılmış sahte adresler (ör. test.com) ve daha
 * önce kalıcı olarak geri dönmüş (hard bounce) adresler. Geri dönen her ileti
 * gönderen hesabın itibarını düşürür; günlük özet bu yüzden her sabah iki
 * bounce üretiyordu.
 */
final class EmailDeliverability
{
    public static function canReceive(User $user): bool
    {
        return $user->email_bounced_at === null && ! self::isUndeliverableAddress((string) $user->email);
    }

    /**
     * Liste config('mail.undeliverable_domains') içindedir. Bir alan adı kaydı
     * (example.org) alt alan adlarını da kapsar; nokta ile başlayan bir kayıt
     * (".test") o uzantıyla biten bütün alan adlarını kapsar.
     */
    public static function isUndeliverableAddress(string $email): bool
    {
        if (! str_contains($email, '@')) {
            return true;
        }

        $domain = Str::lower(trim(Str::afterLast($email, '@')));

        if ($domain === '') {
            return true;
        }

        foreach (config('mail.undeliverable_domains', []) as $blocked) {
            $blocked = Str::lower($blocked);

            $matches = str_starts_with($blocked, '.')
                ? str_ends_with($domain, $blocked)
                : $domain === $blocked || str_ends_with($domain, '.'.$blocked);

            if ($matches) {
                return true;
            }
        }

        return false;
    }
}
