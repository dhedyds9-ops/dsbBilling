<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class RegistrationTest extends TestCase
{
    /**
     * Registrasi mandiri publik DINONAKTIFKAN secara sengaja (hardening produksi).
     *
     * SSOT: akun hanya boleh dibuat oleh Administrator melalui backoffice.
     * Route /register sengaja dihapus agar tidak ada jalur pembuatan akun
     * tanpa otorisasi. Test ini mengunci keputusan tersebut.
     */
    public function test_registration_screen_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_new_users_cannot_self_register(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
    }
}
