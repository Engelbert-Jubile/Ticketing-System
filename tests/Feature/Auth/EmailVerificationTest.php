<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Services\ExcelExportService;
use App\Services\Security\RecaptchaVerifier;
use App\Services\SettingsService;
use App\Support\SecurityPolicy;
use App\Support\UserUnitOptions;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Artisan::call('migrate', ['--path' => [
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/2025_07_23_023014_create_permission_tables.php',
            'database/migrations/2025_09_22_000000_create_notifications_table.php',
            'database/migrations/2025_11_19_000001_add_unit_to_users_table.php',
        ]]);

        $this->withoutVite();
        Notification::fake();
        $this->mock(RecaptchaVerifier::class)->shouldReceive('isEnabled')->andReturnFalse();
    }

    public function test_dummy_import_in_production_mode_requires_opt_in_and_the_aws_dev_host(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://tickora-dev.kftd.co.id', 'features.aws_dev_dummy_accounts' => false]);
        $this->assertFalse(SecurityPolicy::dummyAccountsEnabled());

        config(['features.aws_dev_dummy_accounts' => true]);
        $this->assertTrue(SecurityPolicy::dummyAccountsEnabled());
        config(['app.url' => 'https://tickora.kftd.co.id']);
        $this->assertFalse(SecurityPolicy::dummyAccountsEnabled());

        config(['app.url' => 'https://tickora-dev.kftd.co.id', 'features.email_verification' => false]);
        $this->assertFalse(SecurityPolicy::dummyAccountsEnabled());
    }

    public function test_global_otp_switch_applies_to_imported_and_regular_accounts_and_can_be_reversed(): void
    {
        Artisan::call('migrate', ['--path' => [
            'database/migrations/2026_01_10_000001_update_app_settings_table.php',
            'database/migrations/2026_01_10_000002_add_cast_type_to_app_settings.php',
            'database/migrations/2026_01_10_000003_rename_settings_audit_logs_to_audit_logs.php',
            'database/migrations/2026_12_31_000001_add_dummy_import_email_to_users.php',
        ]]);
        $regular = User::factory()->create(['email' => 'regular@kftd.co.id', 'email_verified_at' => null]);
        $password = 'DummyTest!2026';
        $file = app(ExcelExportService::class)->download(
            ['Username', 'First Name', 'Last Name', 'Email', 'Unit/Plant', 'Password', 'Confirm Password'],
            [
                ['dummy', 'Test', 'User', 'dummy@kftd.co.id', 'Penjualan Cabang', $password, $password],
                ['other', 'Other', '', $regular->email, 'Logistik', $password, $password],
                ['dummy', 'Branch', '', 'branch@gmail.com', 'Logistik Cabang', $password, $password],
                ['dummy2', 'Other', '', 'other@kftd.biz', 'Penjualan', $password, $password],
                ['unknown', 'Branch', '', 'unknown@kftd.co.id', 'Unknown', $password, $password],
            ],
            'test.xlsx'
        )->getFile()->getPathname();
        try {
            $this->artisan('tickme:import-dummy', ['file' => $file])->assertSuccessful();
            $this->assertDatabaseCount('users', 1);
            $this->artisan('tickme:import-dummy', ['file' => $file, '--apply' => true])->assertSuccessful();
        } finally {
            unlink($file);
        }

        $this->assertDatabaseCount('users', 4);
        $branch = User::where('username', 'dummy3')->firstOrFail();
        $this->assertSame('UNIT LOGISTIK', $branch->unit);
        $this->assertMatchesRegularExpression('/^tickme-test-[a-f0-9]{12}@kftd\.co\.id$/', $branch->email);
        $this->assertSame(2, User::where('email', 'like', 'tickme-test-%@kftd.co.id')->count());
        $dummy = User::where('email', 'dummy@kftd.co.id')->firstOrFail();
        $this->assertSame('UNIT PENJUALAN', $dummy->unit);
        $this->assertNull($regular->fresh()->dummy_import_email);
        $settings = app(SettingsService::class);
        $this->assertTrue($settings->get('security', 'email_otp_enabled'));
        $settings->updateGroup('security', ['email_otp_enabled' => false], null);
        $this->post('/en/login', ['email' => $dummy->email, 'password' => $password])
            ->assertRedirect(portalEntryUrl('en'));
        $this->post('/en/email/verification-notification')->assertRedirect(portalEntryUrl('en'));
        Notification::assertNothingSent();
        $this->assertFalse($dummy->fresh()->hasVerifiedEmail());
        $this->actingAs($regular)->post('/en/email/verification-notification')->assertRedirect(portalEntryUrl('en'));
        $this->get('/en/email/verify')->assertRedirect(portalEntryUrl('en'));
        $this->post('/en/email/verify', ['otp' => '123456'])->assertRedirect(portalEntryUrl('en'));
        $regular->sendEmailVerificationNotification();
        Notification::assertNothingSent();
        $this->assertFalse($regular->fresh()->hasVerifiedEmail());

        $settings->updateGroup('security', ['email_otp_enabled' => true], null);
        $this->get('/en/portal')->assertRedirect('/en/email/verify');
        $this->post('/en/email/verification-notification');
        Notification::assertSentTo($regular, VerifyEmailNotification::class);
        $this->actingAs($dummy)->get('/en/portal')->assertRedirect('/en/email/verify');
        $this->post('/en/email/verification-notification');
        Notification::assertSentTo($dummy, VerifyEmailNotification::class);
    }

    public function test_superadmin_can_disable_email_otp_for_registration_and_login_in_production(): void
    {
        Artisan::call('migrate', ['--path' => [
            'database/migrations/2026_01_10_000001_update_app_settings_table.php',
            'database/migrations/2026_01_10_000002_add_cast_type_to_app_settings.php',
            'database/migrations/2026_01_10_000003_rename_settings_audit_logs_to_audit_logs.php',
        ]]);
        $this->app['env'] = 'production';
        $admin = User::factory()->create(['email_verified_at' => null]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));
        $this->withSession(['_token' => 'settings-test'])->withHeader('X-CSRF-TOKEN', 'settings-test');
        $this->actingAs($admin)->post('/en/dashboard/settings/security', ['email_otp_enabled' => false])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse(app(SettingsService::class)->get('security', 'email_otp_enabled'));
        $this->app['auth']->guard()->logout();

        $credentials = ['email' => 'global@kftd.co.id', 'password' => 'GlobalTest!2026'];
        $this->post('/en/register', $credentials + [
            'username' => 'global',
            'first_name' => 'Global',
            'password_confirmation' => $credentials['password'],
            'unit' => UserUnitOptions::assignableValues()[0],
        ])->assertSessionHasNoErrors()->assertRedirect('/en/login');
        $this->post('/en/login', $credentials)->assertRedirect(portalEntryUrl('en'));
        $this->withHeader('X-CSRF-TOKEN', csrf_token());
        $this->post('/en/dashboard/settings/security', ['email_otp_enabled' => true])->assertForbidden();
        $this->assertFalse(app(SettingsService::class)->get('security', 'email_otp_enabled'));
        $this->assertFalse(User::where('email', $credentials['email'])->firstOrFail()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_registration_sends_a_code_and_accepts_it_from_the_authenticated_verification_form(): void
    {
        Event::fake([Verified::class]);

        $this->post('/en/register', [
            'username' => 'otpuser',
            'first_name' => 'Test',
            'last_name' => 'Registration',
            'email' => 'otpuser@kftd.co.id',
            'password' => 'Registration!2026',
            'password_confirmation' => 'Registration!2026',
            'unit' => UserUnitOptions::assignableValues()[0],
        ])->assertSessionHasNoErrors()->assertRedirect('/en/email/verify')
            ->assertSessionHas('status', 'verification-code-sent');

        $user = User::where('email', 'otpuser@kftd.co.id')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        expect($user->hasVerifiedEmail())->toBeFalse();
        $notification = Notification::sent($user, VerifyEmailNotification::class)->sole();
        expect($notification->code)->toMatch('/^[0-9]{6}$/');
        expect($notification->toMail($user)->actionUrl)->toBeNull();

        $this->get('/en/email/verify')->assertInertia(fn (Assert $page) => $page
            ->component('Auth/VerifyEmail')
            ->where('verifyUrl', '/en/email/verify')
            ->missing('otp'));

        $this->postJson('/en/email/verify', ['otp' => $notification->code], ['X-Inertia' => 'true'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(portalEntryUrl('en', ['verified' => 1]));
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
        Event::assertDispatchedTimes(Verified::class, 1);
    }

    public function test_resend_has_a_cooldown_replaces_the_old_code_and_permits_recovery_after_five_incorrect_attempts(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($user)->post('/en/email/verification-notification')->assertSessionHasNoErrors();
        $original = Notification::sent($user, VerifyEmailNotification::class)->sole()->code;

        $this->post('/en/email/verification-notification')->assertSessionHasErrors('resend');
        Notification::assertSentTimes(VerifyEmailNotification::class, 1);

        $incorrect = $original === '000000' ? '000001' : '000000';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/en/email/verify', ['otp' => $incorrect])->assertSessionHasErrors('otp');
        }
        $this->post('/en/email/verify', ['otp' => $original])->assertSessionHasErrors('otp');
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();

        $this->travel(61)->seconds();
        $this->post('/en/email/verification-notification')->assertSessionHasNoErrors();
        $replacement = Notification::sent($user, VerifyEmailNotification::class)->last()->code;
        expect($replacement)->not->toBe($original);
        $this->post('/en/email/verify', ['otp' => $original])->assertSessionHasErrors('otp');
        $this->post('/en/email/verify', ['otp' => $replacement])->assertRedirect(portalEntryUrl('en', ['verified' => 1]));
    }

    public function test_codes_are_bound_to_the_account_and_address_and_expire(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $other = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($user)->post('/en/email/verification-notification')->assertSessionHasNoErrors();
        $code = Notification::sent($user, VerifyEmailNotification::class)->sole()->code;

        $this->actingAs($other)->post('/en/email/verify', ['otp' => $code])->assertSessionHasErrors('otp');
        expect($other->fresh()->hasVerifiedEmail())->toBeFalse();
        $this->actingAs($user);
        $originalEmail = $user->email;
        $user->forceFill(['email' => 'changed-email@kftd.co.id'])->save();
        $this->post('/en/email/verify', ['otp' => $code])->assertSessionHasErrors('otp');

        $user->forceFill(['email' => $originalEmail])->save();
        $this->travel(10)->minutes();
        $this->post('/en/email/verify', ['otp' => $code])->assertSessionHasErrors('otp');
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    }

    public function test_unverified_users_resume_on_the_code_screen_and_previously_signed_links_only_redirect(): void
    {
        $user = User::factory()->create(['email' => 'pending@kftd.co.id', 'email_verified_at' => null]);

        $this->post('/en/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/en/email/verify');
        Notification::assertSentTo($user, VerifyEmailNotification::class);

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinute(), [
            'locale' => 'en', 'id' => $user->getKey(), 'hash' => sha1($user->email),
        ]);
        $this->get($url)->assertRedirect('/en/email/verify');
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    }
}
