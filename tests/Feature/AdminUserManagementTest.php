<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SalesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_another_users_password_and_profile(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $salesUser = User::factory()->create([
            'name' => 'Alya Fadhiyan',
            'username' => 'alya.fadhiyan',
            'role' => 'user',
            'department' => 'Sales',
            'password' => Hash::make('alya12345'),
        ]);

        $response = $this->actingAs($admin)->put(route('admin.users.update', $salesUser), [
            'name' => 'Alya Updated',
            'username' => 'alya.updated',
            'role' => 'user',
            'department' => 'Service Delivery',
            'password' => 'baru12345',
            'password_confirmation' => 'baru12345',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $salesUser->refresh();
        $this->assertSame('Alya Updated', $salesUser->name);
        $this->assertSame('alya.updated', $salesUser->username);
        $this->assertSame('Service Delivery', $salesUser->department);
        $this->assertTrue(Hash::check('baru12345', $salesUser->password));
    }

    public function test_admin_users_index_renders_username_cleanly_and_has_department_edit_input(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'username' => 'admin.icon',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('@admin.icon');
        $response->assertDontSee('{{ $u->username');
        $response->assertSee('id="edit_department"', false);
    }

    public function test_sales_seeder_does_not_overwrite_existing_user_name_or_password(): void
    {
        $this->seed(SalesSeeder::class);

        $alya = User::where('username', 'alya.fadhiyan')->firstOrFail();
        $alya->update([
            'name' => 'Alya Custom Name',
            'password' => Hash::make('custom-secret-99'),
        ]);

        // Re-run SalesSeeder
        $this->seed(SalesSeeder::class);

        $alya->refresh();
        $this->assertSame('Alya Custom Name', $alya->name);
        $this->assertTrue(Hash::check('custom-secret-99', $alya->password));
    }
}
