<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Models\User;
use App\Services\SbuSheetMapper;
use Illuminate\Console\Command;

class SyncContractVerificationStatusCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tasks:sync-contract-verification-status
                            {--file= : Path ke file CSV Verifikasi Kontrak (default: file CSV terbaru di storage/app/imports)}
                            {--dry-run : Jalankan simulasi tanpa menyimpan perubahan ke database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi status task Verifikasi Kontrak berdasarkan Kolom G (STATUS VERIFIKASI) dari file import.';

    /**
     * Execute the console command.
     */
    public function handle(SbuSheetMapper $mapper): int
    {
        $filePath = (string) $this->option('file');
        if (empty($filePath)) {
            $files = glob(storage_path('app/imports/*Verification Contract*.csv'));
            if (! empty($files)) {
                usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
                $fullPath = $files[0];
            } else {
                $fullPath = storage_path('app/imports/Project Monitoring PPB 2026(6 Verification Contract) (8).csv');
            }
        } else {
            $fullPath = base_path($filePath);
        }
        $dryRun = (bool) $this->option('dry-run');

        if (! file_exists($fullPath)) {
            $this->error("File tidak ditemukan: {$fullPath}");

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('[DRY RUN] Mode simulasi aktif. Tidak ada perubahan yang disimpan ke database.');
        }

        $f = fopen($fullPath, 'r');
        if ($f === false) {
            $this->error("Gagal membuka file: {$fullPath}");

            return self::FAILURE;
        }

        $headers = fgetcsv($f);
        if ($headers === false) {
            $this->error('Header CSV tidak dapat dibaca.');
            fclose($f);

            return self::FAILURE;
        }

        $columnMap = $mapper->buildColumnMap($headers, Task::CATEGORY_CONTRACT_VERIFICATION);
        $statusVerifCol = $columnMap['status_verifikasi'] ?? 6; // default Kolom G (index 6)
        $docCol = $columnMap['document_number'] ?? $columnMap['nomor_kontrak'] ?? 0;
        $statusCol = $columnMap['status'] ?? 26; // default Kolom AA (index 26)

        $adminId = User::where('role', 'admin')->value('id') ?: User::value('id');

        $approvedCount = 0;
        $inProgressCount = 0;
        $pendingCount = 0;
        $unchangedCount = 0;
        $notFoundCount = 0;

        $now = now();

        $consecutiveEmpty = 0;
        while (($row = fgetcsv($f)) !== false) {
            if ($mapper->isRowEmpty($row)) {
                $consecutiveEmpty++;
                if ($consecutiveEmpty > 50) {
                    break;
                }

                continue;
            }
            $consecutiveEmpty = 0;

            $rawDoc = $row[$docCol] ?? '';
            $doc = $mapper->formatDocumentNumber($rawDoc);
            if ($doc === '' || ! preg_match('/[a-zA-Z0-9]/', $doc)) {
                continue;
            }

            $rawStatusVerif = $row[$statusVerifCol] ?? '';
            $normStatusVerif = $mapper->normalizeStatusVerifikasi($rawStatusVerif);
            if ($normStatusVerif === null) {
                continue;
            }

            $task = Task::query()
                ->where('category', Task::CATEGORY_CONTRACT_VERIFICATION)
                ->where('document_number', $doc)
                ->first();

            if (! $task) {
                $notFoundCount++;

                continue;
            }

            // Status pengerjaan tugas strictly mengikuti Kolom G (STATUS VERIFIKASI: APPROVED vs SEND BACK)
            $isConfirmed = ($normStatusVerif === 'APPROVED');
            $targetStatus = $isConfirmed ? Task::STATUS_APPROVED : Task::STATUS_PENDING;
            $targetConfirmedAt = $isConfirmed ? ($task->confirmed_at ?: $now) : null;
            $targetCompletedAt = $isConfirmed ? ($task->completed_at ?: $now) : null;

            $statusMatches = ($task->status === $targetStatus);
            $confirmedMatches = ($isConfirmed ? ! empty($task->confirmed_at) : empty($task->confirmed_at));

            if ($statusMatches && $confirmedMatches) {
                $unchangedCount++;
            } else {
                if ($targetStatus === Task::STATUS_APPROVED) {
                    $approvedCount++;
                } elseif ($targetStatus === Task::STATUS_IN_PROGRESS) {
                    $inProgressCount++;
                } else {
                    $pendingCount++;
                }

                if (! $dryRun) {
                    $task->update([
                        'status' => $targetStatus,
                        'completed_at' => $targetCompletedAt,
                        'confirmed_at' => $targetConfirmedAt,
                        'confirmed_by' => $isConfirmed ? ($task->confirmed_by ?: $adminId) : null,
                        'reviewed_at' => $isConfirmed ? ($task->reviewed_at ?: $now) : null,
                    ]);
                }
            }
        }

        fclose($f);

        $this->info('Sinkronisasi status Verifikasi Kontrak selesai:');
        $this->info("- Diupdate ke APPROVED (Selesai): {$approvedCount}");
        $this->info("- Diupdate ke IN_PROGRESS (Sedang Dikerjakan): {$inProgressCount}");
        $this->info("- Diupdate ke PENDING (Belum Dikerjakan): {$pendingCount}");
        $this->info("- Tidak berubah (sudah sesuai): {$unchangedCount}");
        if ($notFoundCount > 0) {
            $this->warn("- Kontrak tidak ditemukan di database: {$notFoundCount}");
        }

        return self::SUCCESS;
    }
}
