<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_registration_form_does_not_expose_role_salary_or_join_date_fields(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertDontSee('name="role_id"', false);
        $response->assertDontSee('name="tipe_gaji"', false);
        $response->assertDontSee('name="jumlah_gaji"', false);
        $response->assertDontSee('name="tanggal_masuk"', false);
        $response->assertDontSee('name="status_akun"', false);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_ignores_submitted_role_salary_and_join_date_fields(): void
    {
        $adminRole = Role::where('nama_role', 'admin')->firstOrFail();
        $employeeRole = Role::where('nama_role', 'employee')->firstOrFail();

        $response = $this->post('/register', [
            'nama_lengkap' => 'Injected Fields User',
            'email' => 'injected@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role_id' => $adminRole->id,
            'tipe_gaji' => 'hourly',
            'jumlah_gaji' => 99999999,
            'tanggal_masuk' => '2000-01-01',
            'status_akun' => 'inactive',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::where('email', 'injected@example.com')->firstOrFail();
        $this->assertSame($employeeRole->id, $user->role_id);
        $this->assertNotSame($adminRole->id, $user->role_id);
        $this->assertSame('monthly', $user->tipe_gaji);
        $this->assertEquals(0, (float) $user->jumlah_gaji);
        $this->assertSame(now()->toDateString(), $user->tanggal_masuk->toDateString());
        $this->assertSame('active', $user->status_akun);
    }
}
