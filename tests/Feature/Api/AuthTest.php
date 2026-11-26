<?php

namespace Tests\Feature\Api;

use App\Mail\AppCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class AuthTest extends ApiTestCase
{
    public function test_register_creates_account_and_returns_token()
    {
        $token = $this->postJson('/api/v1/auth/register', ['name' => 'Nový Študent', 'email' => 'Novy.Student@gmail.com', 'password' => 'tajne-heslo', 'password_confirmation' => 'tajne-heslo'])
            ->assertCreated()->assertJsonPath('data.user.student.verified', false)->json('data.token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.email', 'novy.student@gmail.com');
        $this->assertTrue(Hash::check('tajne-heslo', User::where('email', 'novy.student@gmail.com')->value('password')));
    }

    public function test_register_validates_password_and_unique_email()
    {
        $this->postJson('/api/v1/auth/register', ['name' => 'A B', 'email' => 'x@gmail.com', 'password' => 'kratke', 'password_confirmation' => 'kratke'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/register', ['name' => 'A B', 'email' => 'x@gmail.com', 'password' => 'dlhe-heslo', 'password_confirmation' => 'ine-heslo'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/register', ['name' => 'Gréta', 'email' => 'GRETA@student.umb.sk', 'password' => 'dlhe-heslo', 'password_confirmation' => 'dlhe-heslo'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_login_with_password_and_lockout_after_five_failures()
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'greta@student.umb.sk', 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.user.student.verified', true)->assertJsonStructure(['data' => ['token']]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'greta@student.umb.sk', 'password' => 'zle'])->assertUnprocessable();
        }
        // Po piatich zlých pokusoch neprejde ani správne heslo.
        $this->postJson('/api/v1/auth/login', ['email' => 'greta@student.umb.sk', 'password' => 'password'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', fn ($m) => str_starts_with($m, 'Priveľa pokusov'));
    }

    public function test_unknown_email_and_wrong_password_give_same_error()
    {
        $a = $this->postJson('/api/v1/auth/login', ['email' => 'nikto@gmail.com', 'password' => 'whatever1'])->json('errors.email.0');
        $b = $this->postJson('/api/v1/auth/login', ['email' => 'greta@student.umb.sk', 'password' => 'whatever1'])->json('errors.email.0');
        $this->assertSame($a, $b);
    }

    public function test_password_reset_with_code_logs_out_other_devices()
    {
        Mail::fake();
        $old = User::where('email', 'greta@student.umb.sk')->first()->createToken('stary')->plainTextToken;

        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'greta@student.umb.sk'])->assertAccepted();
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nikto@gmail.com'])->assertAccepted(); // neprezradí, že účet neexistuje

        $code = null;
        Mail::assertSent(AppCode::class, function (AppCode $mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('greta@student.umb.sk') && $mail->purpose === 'reset';
        });
        Mail::assertSentCount(1);

        $wrong = $code === '111111' ? '222222' : '111111';
        $this->postJson('/api/v1/auth/password/reset', ['email' => 'greta@student.umb.sk', 'code' => $wrong, 'password' => 'nove-heslo', 'password_confirmation' => 'nove-heslo'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/password/reset', ['email' => 'greta@student.umb.sk', 'code' => $code, 'password' => 'nove-heslo', 'password_confirmation' => 'nove-heslo'])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);

        $this->assertTrue(Hash::check('nove-heslo', User::where('email', 'greta@student.umb.sk')->value('password')));
        $this->assertSame(1, User::where('email', 'greta@student.umb.sk')->first()->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($old)->getJson('/api/v1/me')->assertUnauthorized();
        // Kód sa dá použiť len raz.
        $this->postJson('/api/v1/auth/password/reset', ['email' => 'greta@student.umb.sk', 'code' => $code, 'password' => 'ine-heslo1', 'password_confirmation' => 'ine-heslo1'])->assertUnprocessable();
    }

    public function test_change_password_needs_current_one()
    {
        $user = User::where('email', 'greta@student.umb.sk')->first();
        $token = $user->createToken('app')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/me/password', ['current_password' => 'zle', 'password' => 'nove-heslo', 'password_confirmation' => 'nove-heslo'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->withToken($token)->putJson('/api/v1/me/password', ['current_password' => 'password', 'password' => 'nove-heslo', 'password_confirmation' => 'nove-heslo'])->assertOk();
        $this->assertTrue(Hash::check('nove-heslo', $user->fresh()->password));
    }

    public function test_api_requires_token()
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->get('/api/v1/offers')->assertUnauthorized(); // JSON aj bez hlavičky Accept
    }

    public function test_unverified_student_cannot_see_offers()
    {
        $this->student('novy@gmail.com', verified: false);
        $this->getJson('/api/v1/offers')->assertForbidden()->assertJsonPath('code', 'student_unverified');
    }

    public function test_isic_verification_unlocks_offers_and_number_is_unique()
    {
        $this->student('novy@gmail.com', verified: false);
        $this->postJson('/api/v1/student/isic', ['number' => 'S 421 012 345 678 A'])->assertOk()
            ->assertJsonPath('data.student.verified', true)->assertJsonPath('data.student.method', 'isic')
            ->assertJsonPath('data.student.until', '2027-02-28');
        $this->getJson('/api/v1/offers')->assertOk();

        $this->student('iny@gmail.com', verified: false);
        $this->postJson('/api/v1/student/isic', ['number' => 'S421012345678A'])->assertUnprocessable()->assertJsonValidationErrors('number');
    }

    public function test_university_email_verification_needs_university_domain_and_own_code()
    {
        Mail::fake();
        $this->student('novy@gmail.com', verified: false);
        $this->postJson('/api/v1/student/email', ['email' => 'novy@gmail.com'])->assertUnprocessable();
        $this->postJson('/api/v1/student/email', ['email' => 'novy@student.umb.sk'])->assertAccepted();

        $code = null;
        Mail::assertSent(AppCode::class, function (AppCode $mail) use (&$code) {
            $code = $mail->code;

            return $mail->purpose === 'student';
        });

        // Kód iného účtu neoverí.
        $this->student('iny@gmail.com', verified: false);
        $this->postJson('/api/v1/student/email/verify', ['email' => 'novy@student.umb.sk', 'code' => $code])->assertUnprocessable();

        $this->student('novy@gmail.com', verified: false);
        $this->postJson('/api/v1/student/email/verify', ['email' => 'novy@student.umb.sk', 'code' => $code])->assertOk()
            ->assertJsonPath('data.student.method', 'mail')->assertJsonPath('data.university', 'Univerzita Mateja Bela');
    }
}
