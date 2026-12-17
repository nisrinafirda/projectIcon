<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_user_with_activity_logs_and_tasks(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $targetUser = User::factory()->create(['role' => 'user', 'name' => 'Target User']);

        $task = Task::create([
            'user_id' => $targetUser->id,
            'assigned_by' => $admin->id,
            'category' => Task::CATEGORY_SO_OPEN,
            'document_number' => 'DOC-DEL-001',
            'title' => 'Sample Task',
            'customer_name' => 'PT Contoh',
            'status' => Task::STATUS_PENDING,
        ]);

        $log = ActivityLog::create([
            'user_id' => $targetUser->id,
            'user_name' => $targetUser->name,
            'user_role' => $targetUser->role,
            'action' => 'create',
            'task_id' => $task->id,
            'description' => 'Created sample task',
        ]);

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $targetUser));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success', 'Akun pengguna berhasil dihapus.');

        $this->assertDatabaseMissing('users', ['id' => $targetUser->id]);
        $this->assertDatabaseHas('activity_logs', [
            'id' => $log->id,
            'user_id' => null,
            'user_name' => 'Target User',
        ]);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'user_id' => null,
        ]);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $admin));

        $response->assertSessionHasErrors('error');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
