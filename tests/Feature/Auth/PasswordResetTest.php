<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\PasswordRecoveryNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Artisan::call('migrate', ['--path' => [
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/2025_11_19_000001_add_unit_to_users_table.php',
        ]]);
        Schema::create(config('auth.passwords.users.table'), function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        $this->withoutVite();
    }

    public function test_password_recovery_email_opens_the_localized_reset_form(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->get('/id/forgot-password')->assertInertia(fn (Assert $page) => $page
            ->component('Auth/PasswordRecovery')->where('token', null));
        $this->post('/id/forgot-password', ['email' => $user->email])->assertSessionHas('success');

        $mail = Notification::sent($user, PasswordRecoveryNotification::class)->sole();
        $this->get($mail->toMail($user)->actionUrl)->assertInertia(fn (Assert $page) => $page
            ->component('Auth/PasswordRecovery')->where('token', $mail->token)->where('email', $user->email));
    }

    #[DataProvider('transports')]
    public function test_successful_reset_opens_the_standalone_login_page(string $locale, bool $inertia): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $loginUrl = route('login', ['locale' => $locale]);
        $form = [
            'email' => $user->email,
            'token' => $token,
            'password' => 'New-Secure-Password-2026!',
            'password_confirmation' => 'New-Secure-Password-2026!',
        ];

        $response = $this->post('/'.$locale.'/reset-password', $form, $inertia ? ['X-Inertia' => 'true'] : []);
        if ($inertia) {
            $response->assertStatus(409)->assertHeader('X-Inertia-Location', $loginUrl)->assertNoContent(409);
        } else {
            $response->assertRedirect($loginUrl);
        }
        $message = __('Password diperbarui. Silakan masuk.');
        $response->assertSessionHas('status', $message);

        $this->get($loginUrl)->assertOk()->assertSee($message)->assertSee('id="login-form"', false);
        $this->assertTrue(Hash::check($form['password'], $user->fresh()->password));
        $this->assertFalse(Password::tokenExists($user, $token));
        $this->assertGuest();
    }

    public static function transports(): array
    {
        return [
            'Inertia request' => ['en', true],
            'native form' => ['id', false],
        ];
    }
}
