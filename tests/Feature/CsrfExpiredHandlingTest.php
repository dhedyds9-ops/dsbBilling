<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CsrfExpiredHandlingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::post('/_test/csrf-expired', function () {
            throw new TokenMismatchException('CSRF token mismatch.');
        })->middleware('web');
    }

    public function test_ping_session_returns_csrf_token(): void
    {
        $response = $this->getJson(route('session.ping'));

        $response->assertOk()
            ->assertJsonStructure(['status', 'csrf', 'timestamp'])
            ->assertJson(['status' => 'ok']);
    }

    public function test_web_419_redirects_with_warning_and_without_password_input(): void
    {
        $response = $this->from('/login')->post('/_test/csrf-expired', [
            'login' => 'admin@example.com',
            'password' => 'secret-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHas('warning');
        $response->assertSessionHasInput('login', 'admin@example.com');
        $response->assertSessionMissing('_old_input.password');
    }

    public function test_json_419_returns_json_response_with_fresh_csrf(): void
    {
        $response = $this->postJson('/_test/csrf-expired');

        $response->assertStatus(419)
            ->assertJsonStructure(['message', 'csrf']);
    }

    public function test_login_pages_include_csrf_keep_alive_script(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('__dsbCsrfKeepAliveInit', false)
            ->assertSee('pageshow', false);

        $this->get(route('customer.login'))
            ->assertOk()
            ->assertSee('__dsbCsrfKeepAliveInit', false)
            ->assertSee('pageshow', false);
    }

    public function test_login_page_displays_session_warning_banner(): void
    {
        $this->withSession(['warning' => 'Sesi Anda telah berakhir karena tidak aktif terlalu lama. Silakan coba lagi.'])
            ->get(route('login'))
            ->assertOk()
            ->assertSee('Sesi Anda telah berakhir karena tidak aktif terlalu lama.');
    }
}
