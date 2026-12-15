<?php

namespace Tests\Feature\Notifications;

use App\Domain\Access\Notifications\DailyDigest;
use App\Domain\Access\Services\DailyDigestService;
use App\Domain\Organization\Models\Branch;
use App\Domain\Organization\Models\Organization;
use App\Models\User;
use App\Support\Mail\EmailDeliverability;
use App\Support\Notifications\WorkflowNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Günlük özetin test adreslerine gidip geri dönmesi: teslim edilemeyen
 * adreslere hiçbir e-posta gönderilmez.
 */
class EmailDeliverabilityTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Branch $branch;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // phpunit.xml listeyi boşaltır; burada canlıdaki varsayılan liste kullanılır.
        config(['mail.undeliverable_domains' => ['example.com', 'example.net', 'example.org', 'test.com', '.test', '.example', '.invalid', '.localhost']]);

        $this->organization = Organization::create(['name' => 'Klinik', 'status' => 'active', 'plan' => 'starter']);
        $this->branch = Branch::create(['organization_id' => $this->organization->id, 'name' => 'Merkez Şube', 'status' => 'active']);
        $this->admin = User::factory()->create([
            'organization_id' => $this->organization->id,
            'branch_id' => $this->branch->id,
            'email' => 'admin@klinik.com.tr',
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
        ]);
    }

    private function staffWithEmail(string $email): User
    {
        return User::factory()->create([
            'organization_id' => $this->organization->id,
            'branch_id' => $this->branch->id,
            'email' => $email,
            'role' => User::ROLE_STAFF,
            'status' => 'active',
        ]);
    }

    private function sentMailCount(): int
    {
        return app('mail.manager')->mailer()->getSymfonyTransport()->messages()->count();
    }

    public function test_reserved_and_test_domains_are_undeliverable(): void
    {
        foreach (['test@test.com', 'finans.personel@example.com', 'a@b.example.org', 'admin@dental-erp.test', 'x@foo.invalid', 'bozuk-adres'] as $email) {
            $this->assertTrue(EmailDeliverability::isUndeliverableAddress($email), $email);
        }

        foreach (['hekim@klinik.com.tr', 'biri@gmail.com', 'kisi@testcom.com.tr', 'a@mytest.com'] as $email) {
            $this->assertFalse(EmailDeliverability::isUndeliverableAddress($email), $email);
        }
    }

    public function test_mail_channel_skips_undeliverable_and_bounced_addresses(): void
    {
        $digest = new DailyDigest(['Finans' => ['items' => ['Kira'], 'more' => 0]], 1);

        $this->staffWithEmail('test@test.com')->notify($digest);
        $this->staffWithEmail('finans.personel@example.com')->notify($digest);
        $bounced = $this->staffWithEmail('eski@klinik.com.tr');
        $bounced->forceFill(['email_bounced_at' => now()])->save();
        $bounced->notify($digest);
        $this->assertSame(0, $this->sentMailCount());

        $this->admin->notify($digest);
        $this->assertSame(1, $this->sentMailCount());
    }

    public function test_daily_digest_is_not_queued_for_undeliverable_users(): void
    {
        $qa = $this->staffWithEmail('test@test.com');
        $bounced = $this->staffWithEmail('eski@klinik.com.tr');
        $bounced->forceFill(['email_bounced_at' => now()])->save();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00'));
        foreach ([$this->admin, $qa, $bounced] as $user) {
            $user->notify(new WorkflowNotification('finance', 'Vade', 'Kira ödemesi bugün.', '/finans/odemeler'));
        }
        $this->travelBack();

        Notification::fake();
        $this->assertSame(1, app(DailyDigestService::class)->send(CarbonImmutable::parse('2026-12-02 04:30')));
        Notification::assertSentTo($this->admin, DailyDigest::class);
        Notification::assertNotSentTo([$qa, $bounced], DailyDigest::class);
    }

    public function test_changing_email_clears_bounce_mark(): void
    {
        $user = $this->staffWithEmail('eski@klinik.com.tr');
        $user->forceFill(['email_bounced_at' => now()])->save();

        $user->update(['email' => 'yeni@klinik.com.tr']);

        $this->assertNull($user->fresh()->email_bounced_at);
    }

    public function test_mark_bounced_command_sets_and_clears_the_mark(): void
    {
        $user = $this->staffWithEmail('eski@klinik.com.tr');

        $this->artisan('users:mark-bounced', ['email' => 'eski@klinik.com.tr'])->assertSuccessful();
        $this->assertNotNull($user->fresh()->email_bounced_at);

        $this->artisan('users:mark-bounced', ['email' => 'eski@klinik.com.tr', '--clear' => true])->assertSuccessful();
        $this->assertNull($user->fresh()->email_bounced_at);

        $this->artisan('users:mark-bounced', ['email' => 'yok@klinik.com.tr'])->assertFailed();
    }

    public function test_staff_form_rejects_test_domain_addresses(): void
    {
        $this->actingAs($this->admin);

        Livewire::test('pages::access.staff')
            ->call('openForm')
            ->set('name', 'Test')
            ->set('email', 'test@test.com')
            ->set('branch_id', (string) $this->branch->id)
            ->set('modules.stock_movement.read', true)
            ->call('save')
            ->assertHasErrors('email');

        $this->assertFalse(User::where('email', 'test@test.com')->exists());
    }
}
