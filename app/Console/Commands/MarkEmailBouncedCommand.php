<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MarkEmailBouncedCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'users:mark-bounced
        {email : Kalıcı olarak geri dönen e-posta adresi}
        {--clear : İşareti kaldırır; adrese yeniden e-posta gönderilir}';

    /**
     * @var string
     */
    protected $description = 'Geri dönen (hard bounce) adresi işaretler; o kullanıcıya artık e-posta gönderilmez.';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('Bu adresle kayıtlı kullanıcı yok.');

            return self::FAILURE;
        }

        // Model üzerinden kaydedilir: işaretleme denetim kaydına düşsün.
        $user->forceFill(['email_bounced_at' => $this->option('clear') ? null : now()])->save();

        $this->info($this->option('clear')
            ? "{$user->email} için geri dönme işareti kaldırıldı."
            : "{$user->email} geri dönen adres olarak işaretlendi; e-posta gönderilmeyecek.");

        return self::SUCCESS;
    }
}
