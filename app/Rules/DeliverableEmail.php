<?php

namespace App\Rules;

use App\Support\Mail\EmailDeliverability;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Hesap açılırken test/örnek alan adlı adresi baştan reddeder; böyle bir
 * kullanıcıya giden her e-posta (davet, şifre, günlük özet) geri döner.
 */
class DeliverableEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && EmailDeliverability::isUndeliverableAddress($value)) {
            $fail('Bu adrese e-posta teslim edilemez (test veya örnek alan adı). Gerçek bir e-posta adresi girin.');
        }
    }
}
