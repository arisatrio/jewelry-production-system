<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('auth/login'),
    );
});

test('login background image is publicly available', function () {
    expect(public_path('images/bg.jpg'))->toBeFile();
});

test('login button uses the fiori brand color', function () {
    $source = file_get_contents(resource_path('js/pages/auth/login.tsx'));

    expect($source)
        ->toContain('data-test="login-button"')
        ->toContain('bg-[var(--sap-fiori-brand)]')
        ->toContain('hover:bg-[var(--sap-fiori-brand-hover)]')
        ->toContain('active:bg-[var(--sap-fiori-brand-active)]');
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'user_id' => $user->user_id,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('home'));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'user_id' => $user->user_id,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'user_id' => $user->user_id,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can not authenticate with unknown user id', function () {
    $this->post(route('login.store'), [
        'user_id' => 'unknown-user',
        'password' => 'password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users can logout from the home page', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->from(route('home'))
        ->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->user_id, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'user_id' => $user->user_id,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('quick login is no longer available', function () {
    $this->post('/login/quick', [
        'user_id' => 'someone',
    ])->assertNotFound();

    $this->assertGuest();
});
