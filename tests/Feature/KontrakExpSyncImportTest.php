<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class KontrakExpSyncImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    public function test_kontrak_exp_import_shows_preview_before_deleting_and_syncs_after_confirmation(): void
    {
        // Existing stale task not in CSV -> should be deleted only after confirm
        $staleTask = Task::factory()->create([
            'user_id' => $this->admin->id,
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => '142402001727',
            'customer_name' => 'PT PLN (PERSERO) UP3 MADURA',
            'status' => Task::STATUS_IN_PROGRESS,
            'kp' => Task::KP_SURABAYA,
            'kategori_segmen' => Task::SEGMEN_PLN,
        ]);

        // Existing task that reverted from Done to On Process (empty status in CSV)
        $revertedTask = Task::factory()->create([
            'user_id' => $this->admin->id,
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => '140000001158',
            'customer_name' => 'DINAS KOMINFO KOTA MOJOKERTO',
            'status' => Task::STATUS_APPROVED,
            'confirmed_at' => now(),
            'completed_at' => now(),
            'kp' => Task::KP_SURABAYA,
            'kategori_segmen' => Task::SEGMEN_PUBLIK,
        ]);

        $csvContent = implode("\n", [
            'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir',
            '140000001158,DINAS KOMINFO KOTA MOJOKERTO,ICONNET - 50 MBPS,"0,00",-,-,--/--/--,--/--/--,PUBLIK,surabaya,FIRMANDA,,,Deaktivasi,,,,Progress revisi,,,,31-Dec-24',
            ',BENDAHARA DESA PURWOREJO,,,,,,,PUBLIK,Madiun,GUMILANG,,,On Process,,,,,,On Process,1012141/PJ/10203/SURABAYA/ICON+/2021,31 Des 2026',
            ',PT. PAITON ENERGY,,,,,,,PUBLIK,Jember,YESY,,,On Process,,,,,,Done,1012141/PJ/10203/SURABAYA/ICON+/2021,31 Des 2026',
            ',PLN ICONPLUS ICONNET SBU JATIM,,,,,,,PLN,INTERNAL,Iconnet,,,On Process,,,,,,On Process,0006/PJ/NOV/I/2024,31 Des 2026',
            ',,,,,,,,,,,,,,,,,,,,,',
            ',,,,,,,,,,,,,,,,,,,,,',
        ]);

        $file = UploadedFile::fake()->createWithContent('kontrak_exp.csv', $csvContent);

        // Step 1: Upload triggers preview (no DB changes yet)
        $previewResponse = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'update',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
            'source_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $previewResponse->assertRedirect(route('tasks.import.view', ['category' => Task::CATEGORY_KONTRAK_EXP]));
        $previewResponse->assertSessionHas('kontrak_exp_preview');

        $preview = session('kontrak_exp_preview');
        $this->assertSame(3, $preview['inserted']);
        $this->assertSame(1, $preview['updated']);
        $this->assertSame(0, $preview['unchanged']);
        $this->assertSame(1, $preview['to_delete_count']);
        $this->assertSame('142402001727', $preview['to_delete'][0]['document_number']);
        $this->assertSame(4, $preview['csv_stats']['total']);
        $this->assertSame(1, $preview['csv_stats']['done']);
        $this->assertSame(3, $preview['csv_stats']['on_process']);
        $this->assertSame(1, $preview['csv_stats']['pln']);
        $this->assertSame(3, $preview['csv_stats']['publik']);
        $this->assertNotEmpty($preview['conflicts']);

        // Stale task MUST still exist before confirmation
        $this->assertDatabaseHas('tasks', ['id' => $staleTask->id]);

        // Step 2: Confirm sync
        $confirmResponse = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'confirm_sync_token' => $preview['token'],
            'source_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $confirmResponse->assertRedirect(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $confirmResponse->assertSessionHas('success');
        $confirmResponse->assertSessionHas('import_summary');

        // Stale task deleted, 4 CSV tasks present
        $this->assertDatabaseMissing('tasks', ['id' => $staleTask->id]);
        $this->assertSame(4, Task::where('category', Task::CATEGORY_KONTRAK_EXP)->count());

        // Empty status in CSV became in_progress & cleared confirmed_at, KP normalized, comments updated
        $revertedTask->refresh();
        $this->assertSame(Task::STATUS_IN_PROGRESS, $revertedTask->status);
        $this->assertNull($revertedTask->confirmed_at);
        $this->assertSame(Task::KP_SURABAYA, $revertedTask->kp);
        $this->assertSame('Progress revisi', $revertedTask->comments);

        // Both conflicting contract number rows exist
        $this->assertDatabaseHas('tasks', [
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => '1012141/PJ/10203/SURABAYA/ICON+/2021',
            'customer_name' => 'BENDAHARA DESA PURWOREJO',
            'status' => Task::STATUS_IN_PROGRESS,
        ]);
        $this->assertDatabaseHas('tasks', [
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => '1012141/PJ/10203/SURABAYA/ICON+/2021',
            'customer_name' => 'PT. PAITON ENERGY',
            'status' => Task::STATUS_APPROVED,
        ]);
    }
}
