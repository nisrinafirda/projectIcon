<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use App\Services\WhatsAppReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ContractExpiredFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $salesJohn;

    private User $salesOther;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'name' => 'Admin ICON',
            'email' => 'admin@gmail.com',
        ]);

        $this->salesJohn = User::factory()->create([
            'role' => 'user',
            'name' => 'John Mari Ervian Saputra',
            'email' => 'john.mari@iconpln.co.id',
        ]);

        $this->salesOther = User::factory()->create([
            'role' => 'user',
            'name' => 'Ganjar Santoso Ghiffari',
            'email' => 'ganjar.santoso@iconpln.co.id',
        ]);
    }

    public function test_import_rows_with_empty_sid_are_imported_as_contract_level_tasks(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        // Row 1: SID empty, but has Nomor Kontrak Lama
        $row1 = ',PT SEMEN GRESIK,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,JOHN MARI E S,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Review kontrak di pelanggan,,On Process,0811123/PJ/10203/SURABAYA/ICON+/2022,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('Kontrak_Exp_No_SID.csv', "{$header}\n{$row1}\n");

        $response = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $response->assertRedirect(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $response->assertSessionHas('success');

        // Verify task was created at contract level with contract number
        $task = Task::where('category', Task::CATEGORY_KONTRAK_EXP)
            ->where('customer_name', 'PT SEMEN GRESIK')
            ->first();

        $this->assertNotNull($task);
        $this->assertSame('0811123/PJ/10203/SURABAYA/ICON+/2022', $task->document_number);
        $this->assertSame('0811123/PJ/10203/SURABAYA/ICON+/2022', $task->nomor_kontrak);
        $this->assertSame(Task::STATUS_IN_PROGRESS, $task->status);
        $this->assertSame('2026-12-31', $task->due_date?->toDateString());
        $this->assertSame($this->salesJohn->id, $task->user_id);
    }

    public function test_unique_key_nomor_kontrak_lama_and_nama_pelanggan_prevents_duplicate_on_reimport(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        $row1 = ',PT SEMEN GRESIK,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,JOHN MARI E S,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Review kontrak di pelanggan,,On Process,0811123/PJ/10203/SURABAYA/ICON+/2022,31 Des 2026,,,,,';

        $file1 = UploadedFile::fake()->createWithContent('Import1.csv', "{$header}\n{$row1}\n");
        $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file1,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $this->assertSame(1, Task::where('category', Task::CATEGORY_KONTRAK_EXP)->count());

        // Re-importing same data
        $file2 = UploadedFile::fake()->createWithContent('Import2.csv', "{$header}\n{$row1}\n");
        $response = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file2,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $response->assertRedirect(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        // Count remains 1, no duplicate created
        $this->assertSame(1, Task::where('category', Task::CATEGORY_KONTRAK_EXP)->count());

        $summary = session('import_summary');
        $this->assertNotNull($summary);
        $this->assertSame(0, $summary['inserted']);
        $this->assertSame(1, $summary['skipped_duplicate']);
    }

    public function test_indonesian_date_is_parsed_properly(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        $row = '140000009999,PT INDO BULAN,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,John Mari,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,AGR/999/2025,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('DateIndo.csv', "{$header}\n{$row}\n");
        $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $task = Task::where('document_number', '140000009999')->first();
        $this->assertNotNull($task);
        $this->assertSame('2026-12-31', $task->due_date?->toDateString());
    }

    public function test_kp_normalization_trims_and_case_insensitive(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        $row = '140000008888,PT KP TEST,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,  suRAbaya  ,John Mari,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,AGR/888/2025,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('KpNorm.csv', "{$header}\n{$row}\n");
        $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $task = Task::where('document_number', '140000008888')->first();
        $this->assertNotNull($task);
        $this->assertSame(Task::KP_SURABAYA, $task->kp);
    }

    public function test_status_on_process_becomes_sedang_dikerjakan(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        $row = '140000007777,PT STATUS TEST,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,John Mari,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,AGR/777/2025,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('StatusTest.csv', "{$header}\n{$row}\n");
        $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $task = Task::where('document_number', '140000007777')->first();
        $this->assertNotNull($task);
        $this->assertSame(Task::STATUS_IN_PROGRESS, $task->status);
        $this->assertSame('Sedang Dikerjakan', $task->status_label);
    }

    public function test_sales_initials_matching_matches_registered_sales_account(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        $row = '140000006666,PT INITIALS TEST,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,JOHN MARI E S,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,AGR/666/2025,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('SalesMatch.csv', "{$header}\n{$row}\n");
        $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $task = Task::where('document_number', '140000006666')->first();
        $this->assertNotNull($task);
        $this->assertSame($this->salesJohn->id, $task->user_id);
    }

    public function test_kp_internal_visible_to_all_sales_users_and_admin(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        // Sales is "Iconnet" with KP "INTERNAL"
        $row = '140000005555,PT INTERNAL CLIENT,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,INTERNAL,Iconnet,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala internal,,On Process,AGR/555/2025,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('KpInternal.csv', "{$header}\n{$row}\n");
        $response = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $task = Task::where('document_number', '140000005555')->first();
        $this->assertNotNull($task);
        $this->assertSame(Task::KP_INTERNAL, $task->kp);
        $this->assertSame('Iconnet', $task->sales_name);

        // 1. Admin can see it in Kontrak Exp list
        $adminResp = $this->actingAs($this->admin)->get(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $adminResp->assertOk();
        $adminResp->assertSee('PT INTERNAL CLIENT');
        $adminResp->assertSee('KP Internal');

        // 2. salesJohn (not the owner / owner is admin/null) can ALSO see it
        $salesJohnResp = $this->actingAs($this->salesJohn)->get(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $salesJohnResp->assertOk();
        $salesJohnResp->assertSee('PT INTERNAL CLIENT');

        // 3. salesOther can ALSO see it
        $salesOtherResp = $this->actingAs($this->salesOther)->get(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $salesOtherResp->assertOk();
        $salesOtherResp->assertSee('PT INTERNAL CLIENT');

        // 4. Show page accessible by sales
        $showResp = $this->actingAs($this->salesOther)->get(route('tasks.show', $task));
        $showResp->assertOk();
    }

    public function test_kp_internal_included_in_metrics_and_whatsapp_report(): void
    {
        $task = Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => '140000004444',
            'customer_name' => 'PT WA INTERNAL',
            'title' => 'Tugas Internal WA',
            'kp' => Task::KP_INTERNAL,
            'status' => Task::STATUS_IN_PROGRESS,
            'sales_name' => 'INTERNAL',
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);

        // WhatsApp Report check
        $reportService = app(WhatsAppReportService::class);
        $section = $reportService->generateContractExpiredSection();

        $this->assertStringContainsString('CONTRACT EXPIRED', $section);
        $this->assertStringContainsString('PT WA INTERNAL', $section);
        $this->assertStringContainsString('No. Kontrak: -', $section);
        $this->assertStringContainsString('Sales: INTERNAL', $section);

        // Kontrak Exp page metrics for regular user
        $resp = $this->actingAs($this->salesOther)->get(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $resp->assertOk();
        $metrics = $resp->viewData('categoryMetrics');
        $this->assertGreaterThanOrEqual(1, $metrics['total']);
        $this->assertGreaterThanOrEqual(1, $metrics['process']);
        $this->assertGreaterThanOrEqual(1, $metrics['kp_stats']['internal']['total']);
    }

    public function test_kp_internal_tasks_appear_in_all_kp_filters_for_sales_and_admin(): void
    {
        // 1 regular Surabaya task owned by salesJohn
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => 'SB-001',
            'customer_name' => 'PT SURABAYA ONLY',
            'title' => 'Tugas Surabaya',
            'kp' => Task::KP_SURABAYA,
            'status' => Task::STATUS_IN_PROGRESS,
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->salesJohn->id,
        ]);

        // 1 regular Malang task owned by salesOther
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => 'ML-001',
            'customer_name' => 'PT MALANG ONLY',
            'title' => 'Tugas Malang',
            'kp' => Task::KP_MALANG,
            'status' => Task::STATUS_IN_PROGRESS,
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->salesOther->id,
        ]);

        // 1 Internal task owned by admin / unassigned
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => 'INT-001',
            'customer_name' => 'PT INTERNAL UNIVERSAL',
            'title' => 'Tugas Internal',
            'kp' => Task::KP_INTERNAL,
            'status' => Task::STATUS_IN_PROGRESS,
            'sales_name' => 'INTERNAL',
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);

        // Filter Surabaya: salesJohn should see PT SURABAYA ONLY AND PT INTERNAL UNIVERSAL
        $respSb = $this->actingAs($this->salesJohn)->get(route('tasks.category', [
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'kp' => 'surabaya',
        ]));
        $respSb->assertOk();
        $respSb->assertSee('PT SURABAYA ONLY');
        $respSb->assertSee('PT INTERNAL UNIVERSAL');
        $respSb->assertDontSee('PT MALANG ONLY');

        // Filter Malang: salesJohn (who has no Malang tasks) should STILL see PT INTERNAL UNIVERSAL!
        $respMl = $this->actingAs($this->salesJohn)->get(route('tasks.category', [
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'kp' => 'malang',
        ]));
        $respMl->assertOk();
        $respMl->assertSee('PT INTERNAL UNIVERSAL');

        // Filter Madiun: salesOther should see PT INTERNAL UNIVERSAL
        $respMd = $this->actingAs($this->salesOther)->get(route('tasks.category', [
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'kp' => 'madiun',
        ]));
        $respMd->assertOk();
        $respMd->assertSee('PT INTERNAL UNIVERSAL');

        // Filter Jember: admin should see PT INTERNAL UNIVERSAL
        $respJb = $this->actingAs($this->admin)->get(route('tasks.category', [
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'kp' => 'jember',
        ]));
        $respJb->assertOk();
        $respJb->assertSee('PT INTERNAL UNIVERSAL');
    }

    public function test_page_displays_only_4_kp_cards_and_each_card_only_counts_its_own_kp(): void
    {
        // Surabaya: 2 tasks
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => 'SB-CARD-1',
            'customer_name' => 'PT SB CARD',
            'title' => 'SB 1',
            'kp' => Task::KP_SURABAYA,
            'status' => Task::STATUS_APPROVED,
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => 'SB-CARD-2',
            'customer_name' => 'PT SB CARD 2',
            'title' => 'SB 2',
            'kp' => Task::KP_SURABAYA,
            'status' => Task::STATUS_IN_PROGRESS,
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);

        // Internal: 1 task
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => 'INT-CARD-1',
            'customer_name' => 'PT INT CARD',
            'title' => 'INT 1',
            'kp' => Task::KP_INTERNAL,
            'status' => Task::STATUS_IN_PROGRESS,
            'sales_name' => 'INTERNAL',
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $response->assertOk();

        // 4 KP Cards exist in HTML
        $response->assertSee('KP Surabaya');
        $response->assertSee('KP Malang');
        $response->assertSee('KP Madiun');
        $response->assertSee('KP Jember');

        // KP Internal card must NOT exist in the card grid
        $this->assertDoesNotMatchRegularExpression('/<h4[^>]*>\s*KP Internal\s*<\/h4>/i', $response->getContent());

        $metrics = $response->viewData('categoryMetrics');
        // Total includes internal (2 SB + 1 INT = 3)
        $this->assertSame(3, $metrics['total']);
        // Surabaya card only counts Surabaya (2, not 3)
        $this->assertSame(2, $metrics['kp_stats']['surabaya']['total']);
        $this->assertSame(1, $metrics['kp_stats']['surabaya']['done']);
        $this->assertSame(1, $metrics['kp_stats']['surabaya']['process']);
        // Malang card has 0
        $this->assertSame(0, $metrics['kp_stats']['malang']['total']);
    }

    public function test_whatsapp_report_category_filtering(): void
    {
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'document_number' => 'EXP-WA-1',
            'customer_name' => 'PT EXP WA',
            'title' => 'Kontrak Exp Task',
            'kp' => Task::KP_SURABAYA,
            'status' => Task::STATUS_IN_PROGRESS,
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);

        Task::create([
            'category' => Task::CATEGORY_SSO_OPEN,
            'document_number' => 'SO-WA-1',
            'customer_name' => 'PT SO WA',
            'title' => 'SO Open Task',
            'kp' => Task::KP_SURABAYA,
            'status' => Task::STATUS_IN_PROGRESS,
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);

        $reportService = app(WhatsAppReportService::class);

        // 1. Scoped to kontrak_exp
        $kontrakExpReport = $reportService->generateReport(Task::CATEGORY_KONTRAK_EXP);
        $this->assertStringContainsString('CONTRACT EXPIRED', $kontrakExpReport);
        $this->assertStringContainsString('PT EXP WA', $kontrakExpReport);
        $this->assertStringNotContainsString('SO OPEN', $kontrakExpReport);
        $this->assertStringNotContainsString('PT SO WA', $kontrakExpReport);

        // 2. Scoped to sso_open
        $soOpenReport = $reportService->generateReport(Task::CATEGORY_SSO_OPEN);
        $this->assertStringContainsString('SO OPEN', $soOpenReport);
        $this->assertStringContainsString('PT SO WA', $soOpenReport);
        $this->assertStringNotContainsString('CONTRACT EXPIRED', $soOpenReport);
        $this->assertStringNotContainsString('PT EXP WA', $soOpenReport);

        // 3. Unscoped (All Tasks)
        $allReport = $reportService->generateReport();
        $this->assertStringContainsString('CONTRACT EXPIRED', $allReport);
        $this->assertStringContainsString('PT EXP WA', $allReport);
        $this->assertStringContainsString('SO OPEN', $allReport);
        $this->assertStringContainsString('PT SO WA', $allReport);

        // 4. Controller endpoint with ?category=kontrak_exp
        $jsonResp = $this->actingAs($this->admin)->get(route('admin.report.whatsapp', ['category' => Task::CATEGORY_KONTRAK_EXP]), [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);
        $jsonResp->assertOk();
        $jsonResp->assertJsonPath('category', Task::CATEGORY_KONTRAK_EXP);
        $this->assertStringContainsString('CONTRACT EXPIRED', $jsonResp->json('report'));
        $this->assertStringNotContainsString('SO OPEN', $jsonResp->json('report'));
    }

    public function test_whatsapp_report_contract_expired_shows_nomor_kontrak_line(): void
    {
        // Customer 1: multiple tasks with duplicate and distinct contract numbers
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'title' => 'Tugas 1',
            'document_number' => '111401001111',
            'customer_name' => 'PT MULTI KONTRAK',
            'description' => 'No. Kontrak: KTR/2026/001',
            'status' => Task::STATUS_IN_PROGRESS,
            'sales_name' => 'JOHN',
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'title' => 'Tugas 2',
            'document_number' => '111401002222',
            'customer_name' => 'PT MULTI KONTRAK',
            'description' => 'No. Kontrak: KTR/2026/002',
            'status' => Task::STATUS_IN_PROGRESS,
            'sales_name' => 'JOHN',
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);
        // Duplicate contract
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'title' => 'Tugas 3',
            'document_number' => '111401003333',
            'customer_name' => 'PT MULTI KONTRAK',
            'description' => 'No. Kontrak: KTR/2026/001',
            'status' => Task::STATUS_IN_PROGRESS,
            'sales_name' => 'JOHN',
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);

        // Customer 2: empty contract number
        Task::create([
            'category' => Task::CATEGORY_KONTRAK_EXP,
            'title' => 'Tugas 4',
            'document_number' => '111401004444',
            'customer_name' => 'PT TANPA KONTRAK',
            'description' => '',
            'status' => Task::STATUS_IN_PROGRESS,
            'sales_name' => 'ALICE',
            'due_date' => Carbon::parse('2026-12-31'),
            'user_id' => $this->admin->id,
        ]);

        $reportService = app(WhatsAppReportService::class);
        $section = $reportService->generateContractExpiredSection();

        // Customer 1 format:
        $this->assertStringContainsString("1. *PT MULTI KONTRAK (3 SID)* | Exp: 31/12/2026 ❌\n   • No. Kontrak: KTR/2026/001, KTR/2026/002\n   • Sales: JOHN | Kendala: -", $section);

        // Customer 2 format with '-' when contract empty:
        $this->assertStringContainsString("2. *PT TANPA KONTRAK* | Exp: 31/12/2026 ❌\n   • No. Kontrak: -\n   • Sales: ALICE | Kendala: -", $section);
    }

    public function test_import_result_displays_baru_diperbarui_tidak_berubah_dilewati(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        $row1 = '140000003333,PT RESULT A,INTERNET,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,John Mari,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,AGR/333/2025,31 Des 2026,,,,,';
        $row2 = '140000003334,PT RESULT B,INTERNET,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,John Mari,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,AGR/334/2025,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('ResultTest.csv', "{$header}\n{$row1}\n{$row2}\n");
        $response = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'skip',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $response->assertRedirect(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $successMsg = session('success');
        $this->assertStringContainsString('baru', $successMsg);
        $this->assertStringContainsString('diperbarui', $successMsg);
        $this->assertStringContainsString('tidak berubah', $successMsg);
        $this->assertStringContainsString('dilewati', $successMsg);
    }

    public function test_different_customers_with_same_contract_number_are_both_imported_without_collision(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        // PT. PAITON ENERGY and BENDAHARA DESA PURWOREJO share the same contract number and neither has SID
        $row1 = ',BENDAHARA DESA PURWOREJO,METRONET,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,John Mari,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,1012141/PJ/10203/SURABAYA/ICON+/2021,31 Des 2026,,,,,';
        $row2 = ',PT. PAITON ENERGY,METRONET,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,John Mari,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,1012141/PJ/10203/SURABAYA/ICON+/2021,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('SameContractDifferentCustomer.csv', "{$header}\n{$row1}\n{$row2}\n");
        $response = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'update',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $response->assertRedirect(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $response->assertSessionHas('success');

        // Both tasks must exist
        $this->assertSame(2, Task::where('category', Task::CATEGORY_KONTRAK_EXP)->count());
        $paiton = Task::where('category', Task::CATEGORY_KONTRAK_EXP)
            ->where('customer_name', 'PT. PAITON ENERGY')
            ->first();
        $purworejo = Task::where('category', Task::CATEGORY_KONTRAK_EXP)
            ->where('customer_name', 'BENDAHARA DESA PURWOREJO')
            ->first();

        $this->assertNotNull($paiton);
        $this->assertNotNull($purworejo);
        $this->assertSame('1012141/PJ/10203/SURABAYA/ICON+/2021', $paiton->document_number);
        $this->assertSame('1012141/PJ/10203/SURABAYA/ICON+/2021', $purworejo->document_number);
    }

    public function test_row_without_sid_never_matches_or_overwrites_existing_task_with_sid(): void
    {
        $header = 'SID,NAMA PELANGGAN,LAYANAN PRODUK,RUPIAH LAYANAN,THBL TAGIHAN,TIPE REVENUE,BILLING PERIODE AWAL,BILLING PERIODE AKHIR,Kategori Customer,KP,Sales,Target,Tanggal Konfirmasi,Konfirmasi,Legal,Target,Nomor Kontrak Baru,Progress / Kendala,Tanggal eksekusi,Status,Nomor Kontrak Lama,Tanggal Kontrak Berakhir,Jenis Layanan,Nama Sales,Email Sales,Email Niaga';
        // Row 1: has SID, status Done
        $row1 = '141401002642,SMA NEGERI 1 GARUM BLITAR,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,John Mari,9/4/2026,,Done,LINGGAR AIRLANGGA,,,Kendala,,Done,06756/PJ/10203/SURABAYA/ICON+/2021,31 Des 2026,,,,,';
        // Row 2: same customer and contract number, but NO SID, status On Process
        $row2 = ',SMA NEGERI 1 GARUM BLITAR,INTERNET CORPORATE,0,-,-,--/--/--,--/--/--,PUBLIK,Surabaya,John Mari,9/4/2026,,On Process,LINGGAR AIRLANGGA,,,Kendala,,On Process,06756/PJ/10203/SURABAYA/ICON+/2021,31 Des 2026,,,,,';

        $file = UploadedFile::fake()->createWithContent('SidAndNonSid.csv', "{$header}\n{$row1}\n{$row2}\n");
        $response = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'update',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $response->assertRedirect(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $response->assertSessionHas('success');

        // Both tasks must exist independently!
        $this->assertSame(2, Task::where('category', Task::CATEGORY_KONTRAK_EXP)->count());

        $sidTask = Task::where('category', Task::CATEGORY_KONTRAK_EXP)
            ->where('document_number', '141401002642')
            ->first();
        $contractTask = Task::where('category', Task::CATEGORY_KONTRAK_EXP)
            ->where('document_number', '06756/PJ/10203/SURABAYA/ICON+/2021')
            ->first();

        $this->assertNotNull($sidTask);
        $this->assertNotNull($contractTask);
        // The SID task must still be approved (Done) and NOT overwritten to in_progress
        $this->assertSame(Task::STATUS_APPROVED, $sidTask->status);
        $this->assertSame(Task::STATUS_IN_PROGRESS, $contractTask->status);
    }

    public function test_real_sample_v7_file_imports_111_tasks_45_selesai_66_on_process_0_failed(): void
    {
        $v7Path = storage_path('app/imports/Project Monitoring PPB 2026(5 Contract Expired) (7).csv');
        if (! file_exists($v7Path)) {
            $this->markTestSkipped('File v7 not present.');
        }

        $file = new UploadedFile($v7Path, 'Project Monitoring PPB 2026(5 Contract Expired) (7).csv', 'text/csv', null, true);
        $response = $this->actingAs($this->admin)->post(route('tasks.import.process'), [
            'file' => $file,
            'duplicate_action' => 'update',
            'target_category' => Task::CATEGORY_KONTRAK_EXP,
        ]);

        $response->assertRedirect(route('tasks.category', Task::CATEGORY_KONTRAK_EXP));
        $response->assertSessionHas('success');

        $this->assertSame(111, Task::where('category', Task::CATEGORY_KONTRAK_EXP)->count());
        $this->assertSame(45, Task::where('category', Task::CATEGORY_KONTRAK_EXP)->where('status', Task::STATUS_APPROVED)->count());
        $this->assertSame(66, Task::where('category', Task::CATEGORY_KONTRAK_EXP)->where('status', Task::STATUS_IN_PROGRESS)->count());

        $summary = session('import_summary');
        $this->assertNotNull($summary);
        $this->assertSame(0, $summary['failed']);
        $this->assertEmpty($summary['errors']);
    }
}
