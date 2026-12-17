<?php

namespace App\Http\Controllers;

use App\Models\ActivityLogDetail;
use App\Models\Task;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SbuSheetMapper;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskImportExportController extends Controller
{
    //
    /**
     * Show import form and template guide.
     */
    public function showImport(Request $request): View
    {
        $categories = Task::categories();
        $employees = User::where('role', 'user')->orderBy('name')->get();

        $selectedCategory = $request->query('category');
        if ($selectedCategory && ! array_key_exists($selectedCategory, $categories)) {
            $selectedCategory = null;
        }

        $selectedCategoryLabel = $selectedCategory ? $categories[$selectedCategory] : null;

        return view('tasks.import', compact('categories', 'employees', 'selectedCategory', 'selectedCategoryLabel'));
    }

    /**
     * Download sample Excel template for bulk import.
     */
    public function downloadTemplate(Request $request): StreamedResponse
    {
        $categoryParam = $request->query('category');
        $validCategories = Task::categories();
        $targetCategory = ($categoryParam && array_key_exists($categoryParam, $validCategories)) ? $categoryParam : null;

        $employees = User::where('role', 'user')->orderBy('name')->get();
        $empNames = $employees->pluck('name')->toArray();
        if (empty($empNames)) {
            $empNames = ['Siti Rahma', 'Budi Santoso', 'Ahmad Pratama'];
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheetTitle = $targetCategory ? 'Template '.$validCategories[$targetCategory] : 'Template Import Tugas ICON';
        $sheet->setTitle(substr($sheetTitle, 0, 31));

        // Headers
        $headers = [
            'A1' => 'Kategori ('.implode('/', array_keys($validCategories)).')',
            'B1' => 'Nomor Dokumen (Unik)',
            'C1' => 'Judul Tugas',
            'D1' => 'Nama / NIP / Email Karyawan PIC',
            'E1' => 'Nama Pelanggan / Site',
            'F1' => 'Jenis Layanan',
            'G1' => 'Prioritas (low/medium/high/urgent)',
            'H1' => 'Tanggal Mulai (YYYY-MM-DD)',
            'I1' => 'Deadline (YYYY-MM-DD)',
            'J1' => 'Keterangan / Deskripsi',
        ];

        foreach ($headers as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }

        // Header Styling - ICON Blue Theme
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E40AF'], // Tailwind blue-800
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ];
        $sheet->getStyle('A1:J1')->applyFromArray($headerStyle);
        $sheet->getRowDimension(1)->setRowHeight(28);

        // Sample rows with real employee names to guide user
        if ($targetCategory === 'sso_open') {
            $sampleData = [
                ['sso_open', 'SO-2026-101', 'Aktivasi Penambahan Bandwidth IP Transit', $empNames[0 % count($empNames)], 'Universitas Merdeka Madiun', 'IP VPN 500Mbps', 'high', date('Y-m-d'), date('Y-m-d', strtotime('+3 days')), 'Koordinasi penarikan kabel dan konfigurasi router'],
                ['sso_open', 'SO-2026-102', 'Penyambungan Drop Optik Pelanggan Baru', $empNames[1 % count($empNames)], 'Dinas Kesehatan Prov Jatim', 'Metronet 1Gbps', 'urgent', date('Y-m-d'), date('Y-m-d', strtotime('+2 days')), 'Splicing core 1-4 dan OTDR test'],
                ['sso_open', 'SO-2026-103', 'Migrasi Port Pelanggan VIP', $empNames[2 % count($empNames)], 'PT Bank Jatim Kantor Pusat', 'Dedicated Fiber', 'medium', date('Y-m-d'), date('Y-m-d', strtotime('+5 days')), 'Pergantian perangkat SFP di POP Surabaya'],
            ];
        } elseif ($targetCategory === Task::CATEGORY_CONTRACT_VERIFICATION) {
            $sampleData = [
                ['contract_verification', 'KTR-VERIF-2026-001', 'Perbaikan Dokumen Kontrak Pelanggan', $empNames[0 % count($empNames)], 'PT Pelanggan Surabaya Satu', 'Metronet 1Gbps', 'high', date('Y-m-d'), date('Y-m-d', strtotime('+3 days')), 'Dokumen Perjanjian belum di unggah'],
                ['contract_verification', 'KTR-VERIF-2026-002', 'Verifikasi Kesesuaian Tanggal Kontrak', $empNames[1 % count($empNames)], 'Dinas Kominfo Malang', 'IP VPN 500Mbps', 'urgent', date('Y-m-d'), date('Y-m-d', strtotime('+2 days')), 'TANGGAL KONTRAK TIDAK SESUAI'],
                ['contract_verification', 'KTR-VERIF-2026-003', 'Verifikasi Dokumen NPWP Kontrak', $empNames[2 % count($empNames)], 'RSUD dr Soebandi Jember', 'Dedicated Internet', 'medium', date('Y-m-d'), date('Y-m-d', strtotime('+5 days')), 'NPWP tidak sesuai dengan NPWP upload'],
            ];
        } elseif ($targetCategory) {
            $catLabel = $validCategories[$targetCategory];
            $sampleData = [
                [$targetCategory, strtoupper($targetCategory).'-2026-101', "Penyelesaian Dokumen {$catLabel} Integrasi", $empNames[0 % count($empNames)], 'PLN UID Jawa Timur', 'Integrasi Sistem', 'high', date('Y-m-d'), date('Y-m-d', strtotime('+3 days')), 'Lengkapi berkas dan tanda tangan mitra'],
                [$targetCategory, strtoupper($targetCategory).'-2026-102', "Uji Terima {$catLabel} Penarikan Fiber Optik", $empNames[1 % count($empNames)], 'Dinas Kominfo Jawa Timur', 'Fiber Optic', 'urgent', date('Y-m-d'), date('Y-m-d', strtotime('+2 days')), 'Pemeriksaan fisik dan lampiran berita acara'],
                [$targetCategory, strtoupper($targetCategory).'-2026-103', "Verifikasi & Administrasi {$catLabel}", $empNames[2 % count($empNames)], 'PT Semen Indonesia', 'Konektivitas IP', 'medium', date('Y-m-d'), date('Y-m-d', strtotime('+5 days')), 'Tinjau catatan hasil pengerjaan'],
            ];
        } else {
            $sampleData = [
                ['baa', 'BAA-2026-901', 'BAA Aktivasi Link Fiber Optik', $empNames[0 % count($empNames)], 'PT Global Data', 'Metronet 1Gbps', 'high', date('Y-m-d'), date('Y-m-d', strtotime('+3 days')), 'Lengkapi BAA dan tanda tangan mitra'],
                ['bai', 'BAI-2026-902', 'BAI Penggantian SFP OLT Surabaya', $empNames[1 % count($empNames)], 'POP Surabaya Gubeng', 'OLT Upgrade', 'urgent', date('Y-m-d'), date('Y-m-d', strtotime('+2 days')), 'Pemeriksaan port fisik dan redudansi'],
                ['sso_open', 'SO-2026-903', 'Aktivasi Penambahan Bandwidth IP Transit', $empNames[2 % count($empNames)], 'Bank Mandiri', 'Dedicated Internet', 'urgent', date('Y-m-d'), date('Y-m-d', strtotime('+2 days')), 'Investigasi loss packet'],
                ['exception', 'EXC-2026-904', 'Laporan Exception Pemadaman Gardu', $empNames[0 % count($empNames)], 'PLN UID', 'SCADA', 'medium', date('Y-m-d'), date('Y-m-d', strtotime('+4 days')), 'Klaim SLA force majeure'],
                ['kontrak_exp', 'KTR-2026-905', 'Renewal Sewa Rack Co-Location', $empNames[1 % count($empNames)], 'PT Nusantara Cloud', 'Data Center', 'high', date('Y-m-d'), date('Y-m-d', strtotime('+7 days')), 'Konfirmasi perpanjangan sewa'],
            ];
        }

        $row = 2;
        foreach ($sampleData as $data) {
            $col = 'A';
            foreach ($data as $val) {
                $sheet->setCellValue($col.$row, $val);
                $col++;
            }
            $row++;
        }

        foreach (range('A', 'J') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        $filename = $targetCategory ? "template_import_{$targetCategory}.xlsx" : 'template_import_tugas_icon.xlsx';

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Process bulk import of tasks with anti-duplicate logic.
     */
    public function import(Request $request): RedirectResponse
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);

        $categoryLabels = Task::categories();
        $validCategories = array_keys($categoryLabels);

        if ($request->boolean('cancel_sync')) {
            $cancelToken = (string) $request->input('confirm_sync_token', '');
            if ($cancelToken !== '') {
                $pending = $request->session()->pull("kontrak_exp_preview_files.{$cancelToken}");
                if (is_array($pending) && ! empty($pending['temp_path']) && file_exists($pending['temp_path'])) {
                    @unlink($pending['temp_path']);
                }
            }

            $sourceCategory = $request->query('category') ?: $request->input('source_category');

            return redirect()->route('tasks.import.view', $sourceCategory ? ['category' => $sourceCategory] : [])
                ->with('info', 'Pratinjau sinkronisasi Kontrak Exp dibatalkan.');
        }

        if ($request->filled('confirm_sync_token')) {
            $token = (string) $request->input('confirm_sync_token');
            $pending = $request->session()->get("kontrak_exp_preview_files.{$token}");

            if (! is_array($pending) || empty($pending['temp_path']) || ! file_exists($pending['temp_path'])) {
                $sourceCategory = $request->query('category') ?: $request->input('source_category');

                return redirect()->route('tasks.import.view', $sourceCategory ? ['category' => $sourceCategory] : [])
                    ->withErrors(['file' => 'Sesi pratinjau telah berakhir atau file sementara tidak ditemukan. Silakan unggah ulang file CSV/Excel.']);
            }

            $request->session()->forget("kontrak_exp_preview_files.{$token}");

            try {
                return $this->executeKontrakExpFromPrepared(
                    $pending['temp_path'],
                    $pending['file_extension'],
                    $pending['default_user_id'] ?? null,
                    $pending['source_category'] ?? null,
                    false
                );
            } finally {
                if (file_exists($pending['temp_path'])) {
                    @unlink($pending['temp_path']);
                }
            }
        }

        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv,txt'],
            'duplicate_action' => ['required', 'in:skip,update,fail'],
            'default_user_id' => ['nullable', 'exists:users,id'],
            'target_category' => ['nullable', 'string', 'in:'.implode(',', $validCategories)],
            'source_category' => ['nullable', 'string', 'in:'.implode(',', $validCategories)],
        ], [
            'file.extensions' => 'File harus berupa file spreadsheet dengan format: .xlsx, .xls, .csv, atau .txt.',
        ]);

        $file = $request->file('file');
        $duplicateAction = $request->input('duplicate_action');
        $defaultUserId = $request->input('default_user_id');
        $targetCategory = $request->input('target_category');
        $sourceCategory = $request->query('category') ?: $request->input('source_category');

        // Requirement 3.4: Jika import dibuka dari modul tertentu, target_category wajib terkirim. Kalau tidak ada, tampilkan error, jangan menebak.
        if ($sourceCategory && ! $targetCategory) {
            $sourceLabel = $categoryLabels[$sourceCategory] ?? $sourceCategory;

            return back()->withInput()->withErrors([
                'target_category' => "Import dibuka khusus dari modul {$sourceLabel}. Target Modul Kategori Tugas wajib terkirim dan tidak boleh kosong.",
            ]);
        }

        $sbuMapper = new SbuSheetMapper;
        $realPath = $file->getRealPath() ?: $file->getPathname();
        $fileExtension = strtolower($file->getClientOriginalExtension() ?: ($file->extension() ?: ''));
        $isCsvFile = in_array($fileExtension, ['csv', 'txt'], true);

        $headerRowIndex = null;
        $headerRow = [];
        $selectedSheetName = 'Worksheet';
        $totalSheetRows = 0;
        $inMemoryRows = null;

        if ($isCsvFile) {
            try {
                $previewRows = $this->readCsvPreviewRows($realPath, 35);
            } catch (\Throwable $e) {
                return back()->withInput()->withErrors(['file' => 'Gagal membaca file CSV: '.$e->getMessage()]);
            }

            if (count($previewRows) <= 1) {
                return back()->withInput()->withErrors(['file' => "Sheet 'Worksheet' kosong atau hanya berisi baris judul header."]);
            }

            $headerRowIndex = $sbuMapper->findHeaderRowIndex($previewRows, $targetCategory);
            if ($headerRowIndex === null) {
                if ($targetCategory === Task::CATEGORY_BAA) {
                    return back()->withInput()->withErrors([
                        'file' => "Import ditolak: Kolom 'ID PA' dan 'NAMA PELANGGAN' tidak ditemukan di sheet 'Worksheet'. Pastikan sheet memiliki baris header yang valid.",
                    ]);
                }

                return back()->withInput()->withErrors([
                    'file' => "Import ditolak: Baris header kolom (ID PA atau Nomor Dokumen) tidak ditemukan di sheet 'Worksheet'.",
                ]);
            }

            $headerRow = $previewRows[$headerRowIndex];
        } elseif ($targetCategory === Task::CATEGORY_CONTRACT_VERIFICATION) {
            try {
                $reader = IOFactory::createReaderForFile($realPath);
                $reader->setReadDataOnly(true);
                if (method_exists($reader, 'setReadEmptyCells')) {
                    $reader->setReadEmptyCells(false);
                }
                $worksheetInfo = $reader->listWorksheetInfo($realPath);
            } catch (\Throwable $e) {
                return back()->withInput()->withErrors(['file' => 'Gagal membaca file spreadsheet: '.$e->getMessage()]);
            }

            if (empty($worksheetInfo)) {
                return back()->withInput()->withErrors(['file' => 'File tidak memiliki sheet yang dapat dibaca.']);
            }

            $sheetNames = array_values(array_map(fn (array $info): string => (string) $info['worksheetName'], $worksheetInfo));
            $sheetRowCountMap = [];
            foreach ($worksheetInfo as $info) {
                $sheetRowCountMap[(string) $info['worksheetName']] = (int) ($info['totalRows'] ?? 0);
            }

            $targetCategoryLabel = $categoryLabels[$targetCategory] ?? strtoupper($targetCategory);
            $sheetCategoryMap = [];
            $matchingSheetName = null;

            foreach ($sheetNames as $sName) {
                $detected = $this->detectCategoryFromSheetTitle($sName);
                if ($detected) {
                    $sheetCategoryMap[$sName] = $detected;
                    if ($detected === $targetCategory && $matchingSheetName === null) {
                        $matchingSheetName = $sName;
                    }
                }
            }

            if ($matchingSheetName !== null) {
                $selectedSheetName = $matchingSheetName;
            } elseif (! empty($sheetCategoryMap)) {
                $detectedDetails = [];
                $detectedCategoryNames = [];
                foreach ($sheetCategoryMap as $sName => $sCat) {
                    $lbl = $categoryLabels[$sCat] ?? $sCat;
                    $detectedDetails[] = "'{$sName}' (terdeteksi sebagai {$lbl})";
                    $detectedCategoryNames[$sCat] = $lbl;
                }
                $foundSheetsList = implode(', ', array_map(fn ($n) => "'{$n}'", $sheetNames));
                $detectedNamesStr = implode(', ', array_unique($detectedCategoryNames));

                return back()->withInput()->withErrors([
                    'file' => "Import ditolak: tidak ditemukan sheet untuk modul {$targetCategoryLabel}. "
                        ."Sheet yang ditemukan dalam file: {$foundSheetsList} [".implode(', ', $detectedDetails).']. '
                        ."File ini terdeteksi sebagai {$detectedNamesStr}, sedangkan modul yang dipilih {$targetCategoryLabel}.",
                ]);
            } else {
                $selectedSheetName = $sheetNames[0];
            }

            $totalSheetRows = $sheetRowCountMap[$selectedSheetName] ?? 0;
            $previewRows = $this->readExcelChunkRows($realPath, $selectedSheetName, 1, 35);
            if ($totalSheetRows <= 1 || count($previewRows) <= 1) {
                return back()->withInput()->withErrors(['file' => "Sheet '{$selectedSheetName}' kosong atau hanya berisi baris judul header."]);
            }

            $headerRowIndex = $sbuMapper->findHeaderRowIndex($previewRows, $targetCategory);
            if ($headerRowIndex === null) {
                return back()->withInput()->withErrors([
                    'file' => "Import ditolak: Baris header kolom (ID PA atau Nomor Dokumen) tidak ditemukan di sheet '{$selectedSheetName}'.",
                ]);
            }

            $headerRow = $previewRows[$headerRowIndex];
        } else {
            try {
                $spreadsheet = IOFactory::load($realPath);
            } catch (\Exception $e) {
                return back()->withInput()->withErrors(['file' => 'Gagal membaca file spreadsheet: '.$e->getMessage()]);
            }

            $sheetNames = $spreadsheet->getSheetNames();
            if (empty($sheetNames)) {
                return back()->withInput()->withErrors(['file' => 'File tidak memiliki sheet yang dapat dibaca.']);
            }

            /** @var Worksheet|null $sheet */
            $sheet = null;

            if ($targetCategory) {
                $targetCategoryLabel = $categoryLabels[$targetCategory] ?? strtoupper($targetCategory);

                // Requirement 3.1: Telusuri semua sheet (getSheetNames) dan pilih sheet yang namanya cocok dengan target.
                $sheetCategoryMap = [];
                $matchingSheetName = null;

                foreach ($sheetNames as $sName) {
                    $detected = $this->detectCategoryFromSheetTitle($sName);
                    if ($detected) {
                        $sheetCategoryMap[$sName] = $detected;
                        if ($detected === $targetCategory && $matchingSheetName === null) {
                            $matchingSheetName = $sName;
                        }
                    }
                }

                if ($matchingSheetName !== null) {
                    $sheet = $spreadsheet->getSheetByName($matchingSheetName);
                    if ($sheet) {
                        $rows = $sheet->toArray(null, true, false, false);
                        $headerRowIndex = $sbuMapper->findHeaderRowIndex($rows, $targetCategory);
                    }
                } elseif ($targetCategory === Task::CATEGORY_BAA) {
                    // Khusus BAA: Jika tidak ditemukan sheet dengan nama eksplisit BAA,
                    // cari sheet pertama yang header-nya cocok dengan format BAA (ada kolom "ID PA" dan "NAMA PELANGGAN").
                    foreach ($spreadsheet->getAllSheets() as $candSheet) {
                        $candDetected = $this->detectCategoryFromSheetTitle($candSheet->getTitle());
                        if ($candDetected && $candDetected !== Task::CATEGORY_BAA) {
                            continue;
                        }

                        $sRows = $candSheet->toArray(null, true, false, false);
                        $hIndex = $sbuMapper->findHeaderRowIndex($sRows, Task::CATEGORY_BAA);
                        if ($hIndex !== null) {
                            $catInfo = $sbuMapper->detectCategoryWithMarkers($sRows[$hIndex]);
                            if ($catInfo['category'] === null || $catInfo['category'] === Task::CATEGORY_BAA) {
                                $sheet = $candSheet;
                                $headerRowIndex = $hIndex;
                                break;
                            }
                        }
                    }

                    if (! $sheet && ! empty($sheetCategoryMap)) {
                        $detectedDetails = [];
                        $detectedCategoryNames = [];
                        foreach ($sheetCategoryMap as $sName => $sCat) {
                            $lbl = $categoryLabels[$sCat] ?? $sCat;
                            $detectedDetails[] = "'{$sName}' (terdeteksi sebagai {$lbl})";
                            $detectedCategoryNames[$sCat] = $lbl;
                        }
                        $foundSheetsList = implode(', ', array_map(fn ($n) => "'{$n}'", $sheetNames));
                        $detectedNamesStr = implode(', ', array_unique($detectedCategoryNames));

                        return back()->withInput()->withErrors([
                            'file' => "Import ditolak: tidak ditemukan sheet untuk modul {$targetCategoryLabel}. "
                                ."Sheet yang ditemukan dalam file: {$foundSheetsList} [".implode(', ', $detectedDetails).']. '
                                ."File ini terdeteksi sebagai {$detectedNamesStr}, sedangkan modul yang dipilih {$targetCategoryLabel}.",
                        ]);
                    }
                } elseif (! empty($sheetCategoryMap)) {
                    // Sheet teridentifikasi ada, tapi tidak ada yang cocok dengan target category
                    $detectedDetails = [];
                    $detectedCategoryNames = [];
                    foreach ($sheetCategoryMap as $sName => $sCat) {
                        $lbl = $categoryLabels[$sCat] ?? $sCat;
                        $detectedDetails[] = "'{$sName}' (terdeteksi sebagai {$lbl})";
                        $detectedCategoryNames[$sCat] = $lbl;
                    }
                    $foundSheetsList = implode(', ', array_map(fn ($n) => "'{$n}'", $sheetNames));
                    $detectedNamesStr = implode(', ', array_unique($detectedCategoryNames));

                    return back()->withInput()->withErrors([
                        'file' => "Import ditolak: tidak ditemukan sheet untuk modul {$targetCategoryLabel}. "
                            ."Sheet yang ditemukan dalam file: {$foundSheetsList} [".implode(', ', $detectedDetails).']. '
                            ."File ini terdeteksi sebagai {$detectedNamesStr}, sedangkan modul yang dipilih {$targetCategoryLabel}.",
                    ]);
                } else {
                    // Kategori tidak dapat dideteksi dari nama sheet; ambil sheet pertama
                    $sheet = $spreadsheet->getSheet(0);
                    if ($sheet) {
                        $rows = $sheet->toArray(null, true, false, false);
                        $headerRowIndex = $sbuMapper->findHeaderRowIndex($rows, $targetCategory);
                    }
                }
            } else {
                $sheet = $spreadsheet->getSheet(0);
                if ($sheet) {
                    $rows = $sheet->toArray(null, true, false, false);
                    $headerRowIndex = $sbuMapper->findHeaderRowIndex($rows, null);
                }
            }

            if (! $sheet) {
                if ($targetCategory === Task::CATEGORY_BAA) {
                    return back()->withInput()->withErrors([
                        'file' => "Import ditolak: Tidak ditemukan sheet yang cocok dengan format BAA (kolom 'ID PA' dan 'NAMA PELANGGAN' tidak ditemukan pada sheet mana pun di file ini).",
                    ]);
                }

                return back()->withInput()->withErrors(['file' => 'Tidak ada sheet yang dapat diproses dari file ini.']);
            }

            $selectedSheetName = $sheet->getTitle();
            $inMemoryRows = $sheet->toArray(null, true, false, false);
            if (count($inMemoryRows) <= 1) {
                return back()->withInput()->withErrors(['file' => "Sheet '{$selectedSheetName}' kosong atau hanya berisi baris judul header."]);
            }

            if ($headerRowIndex === null) {
                $headerRowIndex = $sbuMapper->findHeaderRowIndex($inMemoryRows, $targetCategory);
            }

            if ($headerRowIndex === null) {
                if ($targetCategory === Task::CATEGORY_BAA) {
                    return back()->withInput()->withErrors([
                        'file' => "Import ditolak: Kolom 'ID PA' dan 'NAMA PELANGGAN' tidak ditemukan di sheet '{$selectedSheetName}'. Pastikan sheet memiliki baris header yang valid.",
                    ]);
                }

                return back()->withInput()->withErrors([
                    'file' => "Import ditolak: Baris header kolom (ID PA atau Nomor Dokumen) tidak ditemukan di sheet '{$selectedSheetName}'.",
                ]);
            }

            $headerRow = $inMemoryRows[$headerRowIndex];
        }

        $makeRowChunks = function () use ($isCsvFile, $targetCategory, $realPath, $selectedSheetName, $headerRowIndex, $totalSheetRows, $inMemoryRows): iterable {
            if ($isCsvFile) {
                return $this->streamCsvRowChunks($realPath, $headerRowIndex + 1, 500);
            }
            if ($targetCategory === Task::CATEGORY_CONTRACT_VERIFICATION) {
                return $this->streamExcelRowChunks($realPath, $selectedSheetName, $headerRowIndex + 1, $totalSheetRows, 1000);
            }

            $sliced = array_slice($inMemoryRows ?? [], $headerRowIndex + 1, null, true);

            return array_chunk($sliced, 500, true);
        };

        $isSbuFormat = $sbuMapper->detectFormat($headerRow) === 'sbu';

        // Requirement 3.2 & 3.3: Pemeriksaan kedua (berdasarkan penanda isi) SEBELUM loop insert
        if ($isSbuFormat) {
            if (! $targetCategory) {
                return back()->withInput()->withErrors(['file' => 'Format file Project Monitoring (SBU) terdeteksi. Silakan pilih Target Modul Kategori Tugas di form sebelum mengimpor file ini.']);
            }

            $sbuCategoryInfo = $sbuMapper->detectCategoryWithMarkers($headerRow);
            $detectedSbuCat = $sbuCategoryInfo['category'];

            if ($detectedSbuCat && $detectedSbuCat !== $targetCategory) {
                $detectedLabel = $categoryLabels[$detectedSbuCat] ?? $detectedSbuCat;
                $targetLabel = $categoryLabels[$targetCategory] ?? $targetCategory;
                $markerInfo = ! empty($sbuCategoryInfo['markers']) ? " (penanda: '".implode("', '", $sbuCategoryInfo['markers'])."')" : '';

                return back()->withInput()->withErrors([
                    'file' => "Import ditolak: file ini terdeteksi sebagai {$detectedLabel}{$markerInfo}, sedangkan modul yang dipilih {$targetLabel}.",
                ]);
            }

            $columnMap = $sbuMapper->buildColumnMap($headerRow, $targetCategory);
        } else {
            // Format Template ICON
            $columnMap = [];

            if ($targetCategory) {
                $targetLabel = $categoryLabels[$targetCategory] ?? $targetCategory;
                $mismatchedRows = [];
                $mismatchedCategories = [];

                foreach ($makeRowChunks() as $chunk) {
                    foreach ($chunk as $i => $row) {
                        $rowNum = $i + 1;

                        // Lewati baris yang benar-benar kosong atau hanya berisi spasi
                        $hasAnyData = false;
                        foreach ($row as $val) {
                            $clean = preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', '', (string) ($val ?? ''));
                            if ($clean !== null && $clean !== '') {
                                $hasAnyData = true;
                                break;
                            }
                        }
                        if (! $hasAnyData) {
                            continue;
                        }

                        $rawCategory = trim((string) ($row[0] ?? ''));
                        $rowCategory = $this->normalizeCategory($rawCategory);
                        $docNumber = trim((string) ($row[1] ?? ''));

                        if ($rowCategory) {
                            if ($rowCategory !== $targetCategory) {
                                $mismatchedRows[] = $rowNum;
                                $mismatchedCategories[$rowCategory] = $categoryLabels[$rowCategory] ?? $rowCategory;
                            }
                        } else {
                            // Kolom Kategori kosong diperlakukan sebagai ikut target, tapi periksa apakah penanda nomor dokumen bertentangan
                            $detectedDocCat = $this->detectCategoryFromDocNumber($docNumber);
                            if ($detectedDocCat && $detectedDocCat !== $targetCategory) {
                                $mismatchedRows[] = $rowNum;
                                $catName = $categoryLabels[$detectedDocCat] ?? $detectedDocCat;
                                $mismatchedCategories[$detectedDocCat] = "{$catName} (nomor dokumen: {$docNumber})";
                            }
                        }
                    }
                }

                if (! empty($mismatchedRows)) {
                    $rowList = implode(', ', array_slice($mismatchedRows, 0, 10)).(count($mismatchedRows) > 10 ? ', ...' : '');
                    $catList = implode(', ', array_unique($mismatchedCategories));

                    return back()->withInput()->withErrors([
                        'file' => "Import ditolak: file ini terdeteksi sebagai {$catList}, sedangkan modul yang dipilih {$targetLabel}. "
                            .'Total '.count($mismatchedRows)." baris tidak sesuai (baris: {$rowList}). Tidak ada data yang diimpor.",
                    ]);
                }
            }
        }

        if ($targetCategory === Task::CATEGORY_KONTRAK_EXP) {
            return $this->prepareKontrakExpPreview(
                $file,
                $realPath,
                $fileExtension,
                $defaultUserId ? (int) $defaultUserId : null,
                $sourceCategory,
                $request
            );
        }

        // Cache all users for high-speed multi-attribute matching (Name, Email, NIP, First Name)
        $allUsers = User::all();
        $usersByEmail = [];
        $usersByNip = [];
        $usersByName = [];
        $usersByFirstName = [];

        foreach ($allUsers as $u) {
            if ($u->email) {
                $usersByEmail[strtolower(trim($u->email))] = $u;
            }
            if ($u->nip) {
                $usersByNip[strtolower(trim($u->nip))] = $u;
            }
            $cleanName = strtolower(preg_replace('/\s+/', ' ', trim($u->name)));
            $usersByName[$cleanName] = $u;

            // Index first name if unambiguous
            $parts = explode(' ', $cleanName);
            $firstName = $parts[0] ?? '';
            if ($firstName && strlen($firstName) >= 3) {
                if (! array_key_exists($firstName, $usersByFirstName)) {
                    $usersByFirstName[$firstName] = $u;
                } else {
                    $usersByFirstName[$firstName] = false; // ambiguous first name
                }
            }
        }

        $insertedCount = 0;
        $updatedCount = 0;
        $unchangedCount = 0;
        $skippedCount = 0;
        $totalRowsRead = 0;
        $skippedEmptyCount = 0;
        $skippedApprovedCount = 0; // APPROVED kini diproses, jadi selalu 0 (dipertahankan untuk ringkasan)
        $importedCommentsCount = 0;
        $importedDocNumbers = [];
        $importedContractKeys = [];
        $skippedReasons = [];
        $detailRecords = [];
        $errors = [];
        $importWarnings = [];
        $distribution = [];
        $currentSectionKp = null;

        DB::beginTransaction();
        try {
            // Process rows in chunks / streaming to avoid loading large files into memory at once
            foreach ($makeRowChunks() as $chunk) {
                foreach ($chunk as $i => $row) {
                    $rowNum = $i + 1;
                    $totalRowsRead++;
                    $normStatusVerif = null;

                    // Detect KP section header row (e.g. "KP JEMBER (8 data)" or "KP SURABAYA")
                    $nonEmptyCells = array_values(array_filter(array_map(function ($v) {
                        return trim(preg_replace('/^[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+|[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+$/u', '', (string) ($v ?? '')));
                    }, $row), fn ($v) => $v !== ''));
                    if (count($nonEmptyCells) <= 2 && ! empty($nonEmptyCells[0]) && preg_match('/^kp\s+(surabaya|malang|madiun|jember)\b/i', $nonEmptyCells[0], $kpMatch)) {
                        $currentSectionKp = strtolower($kpMatch[1]);
                        $skippedEmptyCount++;

                        continue;
                    }

                    // Verifikasi Kontrak (format SBU): semua baris valid diproses, termasuk APPROVED.
                    if ($isSbuFormat && $targetCategory === Task::CATEGORY_CONTRACT_VERIFICATION) {
                        if ($sbuMapper->isRowEmpty($row)) {
                            $skippedEmptyCount++;

                            continue;
                        }

                        $rawStatusVerif = '';
                        if (($columnMap['status_verifikasi'] ?? null) !== null) {
                            $rawStatusVerif = trim((string) ($row[$columnMap['status_verifikasi']] ?? ''), " \t\n\r\0\x0B");
                            $normStatusVerif = $sbuMapper->normalizeStatusVerifikasi($rawStatusVerif);

                            // Baris tanpa STATUS VERIFIKASI (catatan/legenda/footer) dilewati sebagai kosong, bukan error
                            if ($rawStatusVerif === '' || $normStatusVerif === null) {
                                $skippedEmptyCount++;

                                continue;
                            }
                        }

                        // Baris catatan/footer satu kolom tanpa data pendukung dilewati
                        if (count($nonEmptyCells) <= 1) {
                            $skippedEmptyCount++;

                            continue;
                        }

                        // Nomor kontrak diambil dari kolom "NOMOR KONTRAK", bukan "NOMOR KONTRAK MITRA".
                        $docColIdx = $columnMap['document_number'] ?? $columnMap['nomor_kontrak'] ?? null;
                        $rawDocCell = $docColIdx !== null ? ($row[$docColIdx] ?? '') : '';
                        $docCheck = $sbuMapper->formatDocumentNumber($rawDocCell);

                        if ($docCheck === '') {
                            $skippedEmptyCount++;

                            continue;
                        }

                        if (! preg_match('/[a-zA-Z0-9]/', $docCheck)) {
                            $errors[] = "Baris #{$rowNum}: Nomor Kontrak '{$docCheck}' tidak valid.";

                            continue;
                        }

                        if ($normStatusVerif !== null && ! in_array($normStatusVerif, ['SEND BACK', 'APPROVED', 'NEED CHECK'], true)) {
                            $errors[] = "Baris #{$rowNum} ({$docCheck}): Gagal diimpor karena STATUS VERIFIKASI '{$rawStatusVerif}' tidak valid (harus SEND BACK, NEED CHECK, atau APPROVED).";

                            continue;
                        }
                    } elseif ($sbuMapper->isRowEmpty($row)) {
                        $skippedEmptyCount++;

                        continue;
                    }

                    if ($isSbuFormat) {
                        $mapped = $sbuMapper->mapRow($row, $columnMap, $targetCategory);
                        if ($mapped === null) {
                            $skippedEmptyCount++;

                            continue;
                        }

                        $category = $mapped['category'];
                        $docNumber = $mapped['document_number'];
                        $title = $mapped['title'];
                        $description = $mapped['description'];
                        $verificationNote = $mapped['verification_note'] ?? null;
                        $customerName = $mapped['customer_name'];
                        $serviceType = $mapped['service_type'];
                        $kp = $mapped['kp'] ?: $currentSectionKp;
                        $kategoriSegmen = $mapped['kategori_segmen'];
                        $priority = $mapped['priority'];
                        $rawStatus = $mapped['raw_status'] ?? null;
                        if ($category === Task::CATEGORY_CONTRACT_VERIFICATION) {
                            $statusVerif = $mapped['status_verifikasi'] ?? $normStatusVerif ?? null;
                            $status = ($statusVerif === 'APPROVED') ? Task::STATUS_APPROVED : Task::STATUS_PENDING;
                            $rawStatus = $rawStatusVerif ?: ($statusVerif ?? $rawStatus);
                        } else {
                            $status = $mapped['status'] ?? Task::STATUS_PENDING;
                        }
                        $parsedStartDate = $mapped['start_date'];
                        $parsedDueDate = $mapped['due_date'];
                        $userIdentifier = $mapped['sales_identifier'];
                        $rpException = $mapped['rp_exception'] ?? 0;
                        $hargaBaru = $mapped['harga_baru'] ?? 0;
                        $comments = $mapped['comments'] ?? null;
                        $confirmTo = $mapped['confirm_to'] ?? null;
                        $idPelanggan = $mapped['id_pelanggan'] ?? null;
                    } else {
                        $rawCategory = strtolower(trim($row[0] ?? ''));
                        $docNumber = trim((string) ($row[1] ?? ''));
                        $title = trim($row[2] ?? '');
                        $userIdentifier = trim((string) ($row[3] ?? ''));
                        $customerName = trim($row[4] ?? '');
                        $serviceType = trim($row[5] ?? '');
                        $priority = strtolower(trim($row[6] ?? 'medium'));
                        $startDate = trim($row[7] ?? '');
                        $dueDate = trim($row[8] ?? '');
                        $description = trim($row[9] ?? '');
                        $verificationNote = null;
                        $kp = $currentSectionKp;
                        $kategoriSegmen = Task::SEGMEN_PUBLIK;
                        $status = Task::STATUS_PENDING;
                        $rawStatus = null;
                        $rpException = 0;
                        $hargaBaru = 0;
                        $comments = null;
                        $confirmTo = null;
                        $idPelanggan = null;

                        if ($targetCategory === Task::CATEGORY_CONTRACT_VERIFICATION && $docNumber === '') {
                            $skippedEmptyCount++;

                            continue;
                        }

                        // Skip completely empty rows
                        if (! $docNumber && ! $title && ! $rawCategory && ! $userIdentifier) {
                            $skippedEmptyCount++;

                            continue;
                        }

                        // Category resolution: use selected target_category if specified, otherwise parse from row or detect from doc number
                        if ($targetCategory) {
                            $category = $targetCategory;
                        } else {
                            $category = $this->normalizeCategory($rawCategory) ?? $this->detectCategoryFromDocNumber($docNumber);
                        }

                        if (! $category || ! in_array($category, $validCategories, true)) {
                            $errors[] = "Baris #{$rowNum}: Kategori '{$row[0]}' tidak dikenali. Tentukan Target Modul di form atau isi kolom kategori sesuai template.";

                            continue;
                        }

                        if (! $docNumber) {
                            $errors[] = "Baris #{$rowNum}: Nomor dokumen wajib diisi.";

                            continue;
                        }

                        $importedDocNumbers[$docNumber] = true;

                        if (! $title) {
                            $title = 'Tugas '.strtoupper($category).' - '.$docNumber;
                        }

                        if ($category === Task::CATEGORY_CONTRACT_VERIFICATION) {
                            $customerName = $sbuMapper->cleanCustomerName($customerName);
                            $userIdentifier = $sbuMapper->cleanSalesName($userIdentifier);
                            $verificationNote = $description ?: null;
                            $status = Task::STATUS_PENDING;
                        }

                        // Priority default check
                        if (! in_array($priority, ['low', 'medium', 'high', 'urgent'], true)) {
                            $priority = 'medium';
                        }

                        // Parse dates
                        $parsedStartDate = null;
                        $parsedDueDate = null;
                        try {
                            if ($startDate) {
                                $parsedStartDate = $sbuMapper->tryParseDate($startDate) ?: Carbon::parse($startDate)->toDateString();
                            }
                            if ($dueDate) {
                                $parsedDueDate = $sbuMapper->tryParseDate($dueDate) ?: Carbon::parse($dueDate)->toDateString();
                            } else {
                                $parsedDueDate = Carbon::today()->addDays(2)->toDateString();
                            }
                        } catch (\Exception) {
                            $parsedDueDate = Carbon::today()->addDays(2)->toDateString();
                        }
                    }

                    if ($category === Task::CATEGORY_CONTRACT_VERIFICATION) {
                        $customerName = $sbuMapper->cleanCustomerName($customerName);
                        $userIdentifier = $sbuMapper->cleanSalesName($userIdentifier);
                    }

                    // Check if sales identifier is an internal/system label
                    $cleanIdent = strtolower(trim((string) $userIdentifier));
                    $cleanIdent = preg_replace('/\s*\([^)]*\)/', '', $cleanIdent);
                    $cleanIdent = preg_replace('/[^a-z0-9\s]/', ' ', $cleanIdent);
                    $cleanIdent = preg_replace('/\s+/', ' ', trim($cleanIdent));
                    $isInternalSales = in_array($cleanIdent, ['iconnet', 'internal'], true);

                    // Match user by Email, NIP, Full Name, First Name, or Initials
                    $targetUser = null;
                    if ($cleanIdent !== '' && ! $isInternalSales) {
                        if (isset($usersByEmail[$cleanIdent])) {
                            $targetUser = $usersByEmail[$cleanIdent];
                        } elseif (isset($usersByNip[$cleanIdent])) {
                            $targetUser = $usersByNip[$cleanIdent];
                        } elseif (isset($usersByName[$cleanIdent])) {
                            $targetUser = $usersByName[$cleanIdent];
                        } else {
                            // Check partial / contains full name
                            foreach ($usersByName as $uname => $u) {
                                if (str_contains($cleanIdent, $uname) || str_contains($uname, $cleanIdent)) {
                                    $targetUser = $u;
                                    break;
                                }
                            }

                            // Check unique first name
                            if (! $targetUser) {
                                $identFirstWord = explode(' ', $cleanIdent)[0] ?? '';
                                if ($identFirstWord && ! empty($usersByFirstName[$identFirstWord])) {
                                    $targetUser = $usersByFirstName[$identFirstWord];
                                }
                            }

                            // Check initials / abbreviations (e.g. "JOHN MARI E S" matches "John Mari Ervian Saputra")
                            if (! $targetUser) {
                                $identWords = array_values(array_filter(explode(' ', $cleanIdent)));
                                if (count($identWords) >= 2) {
                                    foreach ($usersByName as $cleanUName => $u) {
                                        $userWords = array_values(array_filter(explode(' ', $cleanUName)));
                                        if (count($identWords) <= count($userWords)) {
                                            $allMatch = true;
                                            $exactCount = 0;
                                            foreach ($identWords as $idx => $iw) {
                                                $uw = $userWords[$idx];
                                                if ($iw === $uw) {
                                                    $exactCount++;
                                                } elseif (strlen($iw) <= 2 && str_starts_with($uw, $iw)) {
                                                    // Initial match (e.g. "e" matches "ervian", "s" matches "saputra")
                                                } elseif (str_starts_with($uw, $iw) || str_starts_with($iw, $uw)) {
                                                    // Prefix match
                                                } else {
                                                    $allMatch = false;
                                                    break;
                                                }
                                            }
                                            if ($allMatch && ($exactCount >= 1 || count($identWords) >= 2)) {
                                                $targetUser = $u;
                                                break;
                                            }
                                        }
                                    }
                                }
                            }

                            // Check name similarity using similar_text
                            if (! $targetUser) {
                                $bestSimilarity = 0.0;
                                $bestMatchUser = null;

                                foreach ($usersByName as $cleanUName => $u) {
                                    similar_text($cleanIdent, $cleanUName, $percent);
                                    if ($percent > $bestSimilarity) {
                                        $bestSimilarity = $percent;
                                        $bestMatchUser = $u;
                                    }
                                }

                                if ($bestMatchUser) {
                                    if ($bestSimilarity >= 90.0) {
                                        // Rule 1: >= 90% -> Auto match and assign
                                        $targetUser = $bestMatchUser;
                                    } elseif ($bestSimilarity >= 70.0) {
                                        // Rule 2: 70% - 89% -> Keep fallback, flag as "Perlu Konfirmasi"
                                        $percentFormatted = number_format($bestSimilarity, 1);
                                        $importWarnings[] = "Baris #{$rowNum} ({$docNumber}): Perlu Konfirmasi — '{$userIdentifier}' mirip ({$percentFormatted}%) dengan '{$bestMatchUser->name}'. Tugas sementara dialihkan ke fallback (Admin/Default). Tolong cek manual di halaman Kelola Karyawan atau edit task ini.";
                                    }
                                    // Rule 3: < 70% -> Ordinary fallback, no special note
                                }
                            }
                        }
                    }

                    if ($targetUser) {
                        $targetUserId = $targetUser->id;
                        $targetUserName = $targetUser->name;
                    } elseif ($isInternalSales) {
                        $targetUserId = $defaultUserId ?: Auth::id();
                        $targetUserName = $userIdentifier ?: 'INTERNAL';
                    } elseif ($category === Task::CATEGORY_CONTRACT_VERIFICATION) {
                        if ($defaultUserId) {
                            $targetUserId = (int) $defaultUserId;
                            $fallbackUser = $allUsers->firstWhere('id', $targetUserId);
                            $targetUserName = $fallbackUser ? $fallbackUser->name : ($userIdentifier ?: 'Belum ada PIC');
                        } else {
                            $targetUserId = null;
                            $targetUserName = $userIdentifier ?: 'Belum ada PIC';
                        }
                    } else {
                        $targetUserId = $defaultUserId ?: Auth::id();
                        $fallbackUser = $allUsers->firstWhere('id', $targetUserId);
                        $targetUserName = $fallbackUser ? $fallbackUser->name : 'Admin';
                    }

                    try {
                        // Anti-duplicate check!
                        $existing = null;
                        $contractKey = null;
                        if ($category === Task::CATEGORY_KONTRAK_EXP) {
                            $isContractLevel = $mapped['is_contract_level'] ?? false;
                            $nomorKontrakLama = $mapped['nomor_kontrak_lama'] ?? null;

                            if ($isContractLevel) {
                                $cleanContract = trim((string) ($nomorKontrakLama ?: $docNumber));
                                $cleanCustomer = trim((string) $customerName);
                                $contractKey = mb_strtolower($cleanContract.'|'.$cleanCustomer);

                                if (isset($importedContractKeys[$contractKey])) {
                                    $existing = Task::find($importedContractKeys[$contractKey]);
                                } else {
                                    // Baris tanpa SID dicocokkan HANYA dengan kombinasi Nomor Kontrak Lama + Nama Pelanggan (trim, case-insensitive).
                                    // Baris ini tidak boleh pernah cocok dengan tugas yang punya SID.
                                    $existing = Task::where('category', Task::CATEGORY_KONTRAK_EXP)
                                        ->whereRaw('LOWER(TRIM(customer_name)) = ?', [mb_strtolower($cleanCustomer)])
                                        ->whereRaw('LOWER(TRIM(document_number)) = ?', [mb_strtolower($cleanContract)])
                                        ->first();
                                }
                            } else {
                                // Baris ber-SID dicocokkan hanya dengan SID.
                                $existing = Task::where('category', Task::CATEGORY_KONTRAK_EXP)
                                    ->where('document_number', $docNumber)
                                    ->first();
                            }
                        } else {
                            $existing = Task::where('category', $category)
                                ->where('document_number', $docNumber)
                                ->first();
                        }

                        if ($existing) {
                            if ($contractKey) {
                                $importedContractKeys[$contractKey] = $existing->id;
                            }
                            if ($duplicateAction === 'fail') {
                                DB::rollBack();

                                return back()->withErrors([
                                    'file' => "Import dibatalkan: Dokumen duplikat terdeteksi pada baris #{$rowNum} ('{$docNumber}' dalam kategori {$category}).",
                                ]);
                            }

                            if ($duplicateAction === 'skip') {
                                if ($category === Task::CATEGORY_SSO_OPEN && $confirmTo !== null && $existing->confirm_to !== $confirmTo) {
                                    $existing->update(['confirm_to' => $confirmTo]);
                                }
                                $skippedCount++;
                                $skippedReasons[] = "Baris #{$rowNum} ({$docNumber}): Dilewati karena duplikat ({$customerName}).";

                                continue;
                            }

                            if ($duplicateAction === 'update') {
                                $updatePayload = [
                                    'user_id' => $targetUserId,
                                    'title' => $title,
                                    'description' => $description ?: $existing->description,
                                    'verification_note' => $verificationNote ?: $existing->verification_note,
                                    'customer_name' => $category === Task::CATEGORY_CONTRACT_VERIFICATION ? $customerName : ($customerName ?: $existing->customer_name),
                                    'service_type' => $serviceType ?: $existing->service_type,
                                    'priority' => $priority,
                                    'start_date' => $parsedStartDate ?: $existing->start_date,
                                    'due_date' => $parsedDueDate ?: $existing->due_date,
                                    'sales_name' => $category === Task::CATEGORY_CONTRACT_VERIFICATION ? $userIdentifier : ($userIdentifier ?: $existing->sales_name),
                                    'rp_exception' => $rpException,
                                    'harga_baru' => $hargaBaru,
                                ];
                                if ($idPelanggan !== null && $idPelanggan !== '') {
                                    $updatePayload['id_pelanggan'] = $idPelanggan;
                                }
                                if ($category === Task::CATEGORY_SSO_OPEN) {
                                    $updatePayload['confirm_to'] = $confirmTo;
                                }
                                if ($category === Task::CATEGORY_BAA || $category === Task::CATEGORY_SSO_OPEN) {
                                    $updatePayload['status'] = $status;
                                    if ($status === Task::STATUS_APPROVED && ! $existing->confirmed_at) {
                                        $updatePayload['completed_at'] = now();
                                        $updatePayload['confirmed_at'] = now();
                                        $updatePayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                        $updatePayload['reviewed_at'] = now();
                                        $updatePayload['admin_notes'] = $existing->admin_notes ?: 'Disetujui otomatis dari status import (Done/Selesai).';
                                    }
                                } elseif ($category === Task::CATEGORY_EXCEPTION) {
                                    $updatePayload['status'] = $status;
                                    if ($status === Task::STATUS_APPROVED && ! $existing->confirmed_at) {
                                        $updatePayload['completed_at'] = now();
                                        $updatePayload['confirmed_at'] = now();
                                        $updatePayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                        $updatePayload['reviewed_at'] = now();
                                        $updatePayload['admin_notes'] = $existing->admin_notes ?: 'Disetujui otomatis dari status import (CLOSE)';
                                    }
                                } elseif ($category === Task::CATEGORY_KONTRAK_EXP) {
                                    $updatePayload['status'] = $status;
                                    if ($status === Task::STATUS_APPROVED && ! $existing->confirmed_at) {
                                        $updatePayload['completed_at'] = now();
                                        $updatePayload['confirmed_at'] = now();
                                        $updatePayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                        $updatePayload['reviewed_at'] = now();
                                        $updatePayload['admin_notes'] = $existing->admin_notes ?: 'Disetujui otomatis dari status import (Done)';
                                    }
                                }
                                $allowedCommentCategories = SbuSheetMapper::allowedCommentCategories();

                                if (in_array($category, $allowedCommentCategories, true) && ! empty($comments)) {
                                    if (empty(trim((string) $existing->comments))) {
                                        $updatePayload['comments'] = $comments;
                                        $updatePayload['comment_updated_by'] = Auth::id();
                                        $updatePayload['comment_updated_at'] = now();
                                        $importedCommentsCount++;
                                    }
                                }
                                if ($kp) {
                                    $updatePayload['kp'] = $kp;
                                }
                                if ($kategoriSegmen) {
                                    $updatePayload['kategori_segmen'] = $kategoriSegmen;
                                }

                                // Verifikasi Kontrak: status pengerjaan strictly mengikuti Kolom G (STATUS VERIFIKASI: APPROVED vs SEND BACK)
                                if ($category === Task::CATEGORY_CONTRACT_VERIFICATION) {
                                    $hasStatusVerifCol = isset($columnMap['status_verifikasi']) && $columnMap['status_verifikasi'] !== null;
                                    $statusVerif = $mapped['status_verifikasi'] ?? $normStatusVerif ?? null;

                                    if ($hasStatusVerifCol) {
                                        if ($statusVerif === 'APPROVED') {
                                            $updatePayload['status'] = Task::STATUS_APPROVED;
                                            if (! $existing->confirmed_at) {
                                                $updatePayload['completed_at'] = now();
                                                $updatePayload['confirmed_at'] = now();
                                                $updatePayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                                $updatePayload['reviewed_at'] = now();
                                                $updatePayload['admin_notes'] = $existing->admin_notes ?: 'Disetujui otomatis dari status verifikasi import (APPROVED).';
                                            }
                                        } else {
                                            // Kolom G adalah SEND BACK atau selain APPROVED -> Belum Selesai (Pending)
                                            $updatePayload['status'] = Task::STATUS_PENDING;
                                            $updatePayload['confirmed_at'] = null;
                                            $updatePayload['confirmed_by'] = null;
                                            $updatePayload['completed_at'] = null;
                                            $updatePayload['reviewed_at'] = null;
                                        }
                                    } else {
                                        // Fallback untuk template/file tanpa kolom STATUS VERIFIKASI
                                        $updatePayload['status'] = $status;
                                        if ($status === Task::STATUS_APPROVED && ! $existing->confirmed_at) {
                                            $updatePayload['completed_at'] = now();
                                            $updatePayload['confirmed_at'] = now();
                                            $updatePayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                            $updatePayload['reviewed_at'] = now();
                                            $updatePayload['admin_notes'] = $existing->admin_notes ?: 'Disetujui otomatis dari status import (Done/Selesai).';
                                        }
                                    }

                                    if (! empty($rawStatus)) {
                                        $updatePayload['submission_notes'] = "[Status Excel: {$rawStatus}]";
                                    }
                                }

                                $existing->fill($updatePayload);
                                $dirty = $existing->getDirty();

                                $changedFields = [];
                                foreach ($dirty as $field => $newValue) {
                                    if (in_array($field, ['id', 'created_at', 'updated_at'], true)) {
                                        continue;
                                    }

                                    $oldValue = $existing->getOriginal($field);
                                    if (! $this->areValuesDifferent($field, $oldValue, $newValue)) {
                                        $existing->setAttribute($field, $oldValue);

                                        continue;
                                    }

                                    $changedFields[] = [
                                        'task_id' => $existing->id,
                                        'customer_name' => $existing->customer_name ?: $customerName,
                                        'sid' => $existing->document_number ?: $docNumber,
                                        'change_type' => 'updated',
                                        'field' => $field,
                                        'field_label' => $this->formatFieldLabel($field),
                                        'old_value' => $this->formatFieldValueForLog($field, $oldValue, $allUsers),
                                        'new_value' => $this->formatFieldValueForLog($field, $newValue, $allUsers),
                                    ];
                                }

                                if (! empty($changedFields)) {
                                    $existing->save();
                                    $updatedCount++;
                                    $distribution[$targetUserName] = ($distribution[$targetUserName] ?? 0) + 1;
                                    foreach ($changedFields as $cf) {
                                        $detailRecords[] = $cf;
                                    }
                                } else {
                                    $unchangedCount++;
                                }

                                continue;
                            }
                        }

                        // Insert new task
                        $newTaskPayload = [
                            'user_id' => $targetUserId,
                            'assigned_by' => Auth::id(),
                            'category' => $category,
                            'document_number' => $docNumber,
                            'title' => $title,
                            'description' => $description,
                            'verification_note' => $verificationNote,
                            'customer_name' => $customerName,
                            'id_pelanggan' => $idPelanggan ?: null,
                            'kp' => $kp,
                            'kategori_segmen' => $kategoriSegmen,
                            'service_type' => $serviceType,
                            'priority' => $priority,
                            'status' => $status,
                            'rp_exception' => $rpException,
                            'harga_baru' => $hargaBaru,
                            'start_date' => $parsedStartDate,
                            'due_date' => $parsedDueDate,
                            'sales_name' => $userIdentifier,
                            'confirm_to' => $confirmTo,
                        ];

                        if ($category === Task::CATEGORY_CONTRACT_VERIFICATION) {
                            $hasStatusVerifCol = isset($columnMap['status_verifikasi']) && $columnMap['status_verifikasi'] !== null;
                            $statusVerif = $mapped['status_verifikasi'] ?? $normStatusVerif ?? null;

                            if ($hasStatusVerifCol) {
                                if ($statusVerif === 'APPROVED') {
                                    $newTaskPayload['completed_at'] = now();
                                    $newTaskPayload['confirmed_at'] = now();
                                    $newTaskPayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                    $newTaskPayload['reviewed_at'] = now();
                                    $newTaskPayload['admin_notes'] = 'Disetujui otomatis dari status verifikasi import (APPROVED).';
                                }
                            } else {
                                // Fallback untuk template/file tanpa kolom STATUS VERIFIKASI
                                if ($status === Task::STATUS_APPROVED) {
                                    $newTaskPayload['completed_at'] = now();
                                    $newTaskPayload['confirmed_at'] = now();
                                    $newTaskPayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                    $newTaskPayload['reviewed_at'] = now();
                                    $newTaskPayload['admin_notes'] = 'Disetujui otomatis dari status import Excel (Done/Selesai).';
                                }
                            }
                        } elseif (($category === Task::CATEGORY_BAA || $category === Task::CATEGORY_SSO_OPEN) && $status === Task::STATUS_APPROVED) {
                            $newTaskPayload['completed_at'] = now();
                            $newTaskPayload['confirmed_at'] = now();
                            $newTaskPayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                            $newTaskPayload['reviewed_at'] = now();
                            $newTaskPayload['admin_notes'] = 'Disetujui otomatis dari status import Excel (Done/Selesai).';
                        } elseif ($category === Task::CATEGORY_EXCEPTION && $status === Task::STATUS_APPROVED) {
                            $newTaskPayload['completed_at'] = now();
                            $newTaskPayload['confirmed_at'] = now();
                            $newTaskPayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                            $newTaskPayload['reviewed_at'] = now();
                            $newTaskPayload['admin_notes'] = 'Disetujui otomatis dari status import (CLOSE)';
                        } elseif ($category === Task::CATEGORY_KONTRAK_EXP && $status === Task::STATUS_APPROVED) {
                            $newTaskPayload['completed_at'] = now();
                            $newTaskPayload['confirmed_at'] = now();
                            $newTaskPayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                            $newTaskPayload['reviewed_at'] = now();
                            $newTaskPayload['admin_notes'] = 'Disetujui otomatis dari status import (Done)';
                        }

                        $allowedCommentCategories = SbuSheetMapper::allowedCommentCategories();

                        if (in_array($category, $allowedCommentCategories, true) && ! empty($comments)) {
                            $newTaskPayload['comments'] = $comments;
                            $newTaskPayload['comment_updated_by'] = Auth::id();
                            $newTaskPayload['comment_updated_at'] = now();
                            $importedCommentsCount++;
                        }

                        if (! empty($rawStatus)) {
                            $newTaskPayload['submission_notes'] = "[Status Excel: {$rawStatus}]";
                        }

                        $newTask = Task::create($newTaskPayload);
                        if ($contractKey) {
                            $importedContractKeys[$contractKey] = $newTask->id;
                        }

                        $insertedCount++;
                        $distribution[$targetUserName] = ($distribution[$targetUserName] ?? 0) + 1;

                        $detailRecords[] = [
                            'task_id' => $newTask->id,
                            'customer_name' => $newTask->customer_name ?: $customerName,
                            'sid' => $newTask->document_number ?: $docNumber,
                            'change_type' => 'added',
                            'field' => 'task',
                            'field_label' => 'Tugas Baru',
                            'old_value' => null,
                            'new_value' => $this->formatInitialTaskValue($newTask),
                        ];
                    } catch (\Throwable $rowEx) {
                        $errors[] = "Baris #{$rowNum} ({$docNumber}): Gagal menyimpan data — {$rowEx->getMessage()}";
                    }
                }
            }

            // Khusus Verifikasi Kontrak dengan aksi update: sinkronkan data agar mencerminkan file monitoring terbaru
            // Data yang sudah tidak ada di file (data berkurang) otomatis dihapus agar total data selalu presisi mengikuti file
            $prunedCount = 0;
            if ($targetCategory === Task::CATEGORY_CONTRACT_VERIFICATION && $duplicateAction === 'update' && ! empty($importedDocNumbers)) {
                $staleTaskIds = Task::where('category', Task::CATEGORY_CONTRACT_VERIFICATION)
                    ->pluck('id', 'document_number')
                    ->filter(fn ($id, $doc) => ! isset($importedDocNumbers[$doc]))
                    ->values()
                    ->all();

                if (! empty($staleTaskIds)) {
                    $prunedCount = Task::whereIn('id', $staleTaskIds)->delete();
                }
            }

            $failedCount = count($errors);
            $catLabel = $targetCategory ? strtoupper($targetCategory) : 'SEMUA';
            if ($targetCategory === Task::CATEGORY_CONTRACT_VERIFICATION) {
                $importedTotal = $insertedCount + $updatedCount;
                $summary = "Import massal kategori {$catLabel}: {$totalRowsRead} baris dibaca, {$skippedEmptyCount} dilewati (kosong), {$importedTotal} berhasil diimpor ({$insertedCount} ditambahkan, {$updatedCount} diperbarui, {$unchangedCount} tidak berubah".($prunedCount > 0 ? ", {$prunedCount} dihapus (tidak ada di file)" : '').", {$skippedCount} duplikat), {$failedCount} gagal";
            } else {
                $summary = "Import massal kategori {$catLabel}: {$insertedCount} ditambahkan, {$updatedCount} diperbarui, {$unchangedCount} tidak berubah";
                if ($skippedCount > 0) {
                    $summary .= ", {$skippedCount} dilewati";
                }
                if ($failedCount > 0) {
                    $summary .= ", {$failedCount} gagal";
                }
                if ($importedCommentsCount > 0) {
                    $summary .= ", {$importedCommentsCount} komentar terisi";
                }
            }

            $activityLog = ActivityLogger::log(
                ActivityLogger::ACTION_IMPORT_DONE,
                $summary,
                null,
                null,
                null,
                null,
                ['category' => $targetCategory]
            );

            if ($activityLog && ! empty($detailRecords)) {
                $now = now();
                $rowsToInsert = [];
                foreach ($detailRecords as $rec) {
                    $rec['activity_log_id'] = $activityLog->id;
                    $rec['created_at'] = $now;
                    $rec['updated_at'] = $now;
                    $rowsToInsert[] = $rec;
                }

                foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                    ActivityLogDetail::insert($chunk);
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->withInput()->withErrors(['file' => 'Terjadi kesalahan saat memproses data import: '.$e->getMessage()]);
        }

        $totalSkipped = $skippedCount + $skippedEmptyCount + $skippedApprovedCount;

        if ($targetCategory === Task::CATEGORY_CONTRACT_VERIFICATION) {
            $importedTotal = $insertedCount + $updatedCount;
            $failedCount = count($errors);
            $feedback = ($isSbuFormat ? 'File Monitoring SBU terdeteksi. ' : '')
                .'Import Verifikasi Kontrak selesai! Ringkasan: '
                ."{$totalRowsRead} baris dibaca, "
                ."{$skippedEmptyCount} dilewati (kosong), "
                .($skippedApprovedCount > 0 ? "{$skippedApprovedCount} dilewati (APPROVED), " : '')
                ."{$importedTotal} berhasil diimpor ({$insertedCount} baru, {$updatedCount} diperbarui"
                .($unchangedCount > 0 ? ", {$unchangedCount} tidak berubah" : '')
                .($prunedCount > 0 ? ", {$prunedCount} dihapus karena tidak ada di file" : '')
                .'), '
                ."{$skippedCount} duplikat, "
                ."dan {$failedCount} gagal.";

            if ($failedCount > 0) {
                $feedback .= ' Alasan kegagalan: '.implode(' | ', array_slice($errors, 0, 5)).($failedCount > 5 ? ' ...' : '');
            }
        } else {
            $feedback = ($isSbuFormat ? 'File Monitoring SBU terdeteksi. ' : '')
                ."Hasil import: {$insertedCount} baru, {$updatedCount} diperbarui, {$unchangedCount} tidak berubah, {$totalSkipped} dilewati";
            if ($importedCommentsCount > 0) {
                $feedback .= ", {$importedCommentsCount} komentar terisi";
            }
            if (! empty($skippedReasons)) {
                $reasonsSummary = [];
                if ($skippedCount > 0) {
                    $reasonsSummary[] = "{$skippedCount} duplikat";
                }
                if ($skippedEmptyCount > 0) {
                    $reasonsSummary[] = "{$skippedEmptyCount} baris kosong/header";
                }
                if ($skippedApprovedCount > 0) {
                    $reasonsSummary[] = "{$skippedApprovedCount} status APPROVED";
                }
                if (! empty($reasonsSummary)) {
                    $feedback .= ' (Alasan dilewati: '.implode(', ', $reasonsSummary).')';
                }
            }
            $feedback .= '.';
        }

        if (! empty($distribution)) {
            $distList = [];
            foreach ($distribution as $uName => $count) {
                $distList[] = "{$uName} ({$count} tugas)";
            }
            $feedback .= ' Terdistribusi otomatis ke: '.implode(', ', $distList).'.';
        }

        if (! empty($importWarnings)) {
            $feedback .= ' (Perhatian: ada '.count($importWarnings).' tugas perlu konfirmasi penugasan).';
        }

        $importSummary = [
            'rows_read' => $totalRowsRead,
            'skipped_empty' => $skippedEmptyCount,
            'skipped_approved' => $skippedApprovedCount,
            'imported' => $insertedCount + $updatedCount,
            'inserted' => $insertedCount,
            'updated' => $updatedCount,
            'unchanged' => $unchangedCount,
            'skipped' => $totalSkipped,
            'skipped_duplicate' => $skippedCount,
            'skipped_reasons' => $skippedReasons,
            'duplicate' => $skippedCount,
            'failed' => count($errors),
            'errors' => $errors,
        ];

        if ($targetCategory) {
            return redirect()->route('tasks.category', $targetCategory)
                ->with('success', $feedback)
                ->with('import_summary', $importSummary)
                ->with('import_errors', $errors)
                ->with('import_warnings', $importWarnings)
                ->with('import_skipped', $skippedReasons);
        }

        return redirect()->route('tasks.index')
            ->with('success', $feedback)
            ->with('import_summary', $importSummary)
            ->with('import_errors', $errors)
            ->with('import_warnings', $importWarnings)
            ->with('import_skipped', $skippedReasons);
    }

    /**
     * Detect delimiter of a CSV file from its first non-empty line.
     */
    private function detectCsvDelimiter(string $filePath): string
    {
        $handle = @fopen($filePath, 'rb');
        if (! $handle) {
            return ',';
        }

        $sampleLine = '';
        for ($i = 0; $i < 10; $i++) {
            $line = fgets($handle);
            if ($line === false) {
                break;
            }
            if (trim($line) !== '') {
                $sampleLine = $line;
                break;
            }
        }
        fclose($handle);

        if ($sampleLine === '') {
            return ',';
        }

        $delimiters = [',' => 0, ';' => 0, "\t" => 0];
        foreach (array_keys($delimiters) as $delim) {
            $parsed = str_getcsv($sampleLine, $delim);
            $delimiters[$delim] = count($parsed);
        }

        arsort($delimiters);
        $best = (string) array_key_first($delimiters);

        return $delimiters[$best] > 1 ? $best : ',';
    }

    /**
     * Read up to $maxRows preview rows from a CSV file using streaming fgetcsv.
     *
     * @return list<list<string|null>>
     */
    private function readCsvPreviewRows(string $filePath, int $maxRows = 35): array
    {
        $delimiter = $this->detectCsvDelimiter($filePath);
        $handle = @fopen($filePath, 'rb');
        if (! $handle) {
            throw new \RuntimeException('Tidak dapat membuka file CSV.');
        }

        $rows = [];
        $rowIndex = 0;
        while ($rowIndex < $maxRows && ($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($data === [null]) {
                $rows[] = [];
                $rowIndex++;

                continue;
            }

            if ($rowIndex === 0 && isset($data[0])) {
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]) ?? (string) $data[0];
            }

            $rows[] = $data;
            $rowIndex++;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Stream CSV rows in chunks starting from 0-based $startRowIndex without loading entire file into memory.
     *
     * @return \Generator<int, array<int, list<string|null>>>
     */
    private function streamCsvRowChunks(string $filePath, int $startRowIndex, int $chunkSize = 500): \Generator
    {
        $delimiter = $this->detectCsvDelimiter($filePath);
        $handle = @fopen($filePath, 'rb');
        if (! $handle) {
            return;
        }

        $currentRowIndex = 0;
        $chunk = [];

        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($currentRowIndex === 0 && isset($data[0])) {
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]) ?? (string) $data[0];
            }

            if ($currentRowIndex < $startRowIndex) {
                $currentRowIndex++;

                continue;
            }

            if ($data === [null]) {
                $data = [];
            }

            $chunk[$currentRowIndex] = $data;
            $currentRowIndex++;

            if (count($chunk) >= $chunkSize) {
                yield $chunk;
                $chunk = [];
            }
        }

        fclose($handle);

        if (! empty($chunk)) {
            yield $chunk;
        }
    }

    /**
     * Read a specific range of 1-based rows from an Excel worksheet using a chunk read filter.
     *
     * @return list<list<mixed>>
     */
    private function readExcelChunkRows(string $filePath, string $sheetName, int $startRow1Based, int $endRow1Based): array
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        if (method_exists($reader, 'setReadEmptyCells')) {
            $reader->setReadEmptyCells(false);
        }
        if (method_exists($reader, 'setLoadSheetsOnly')) {
            $reader->setLoadSheetsOnly([$sheetName]);
        }

        $filter = new class($startRow1Based, $endRow1Based) implements IReadFilter
        {
            public function __construct(
                private int $startRow,
                private int $endRow,
            ) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row >= $this->startRow && $row <= $this->endRow;
            }
        };

        $reader->setReadFilter($filter);
        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getSheetByName($sheetName) ?? $spreadsheet->getSheet(0);

        $rows = [];
        $maxCol = $sheet->getHighestDataColumn();
        for ($r = $startRow1Based; $r <= min($endRow1Based, max($startRow1Based, $sheet->getHighestDataRow())); $r++) {
            $rowArray = $sheet->rangeToArray("A{$r}:{$maxCol}{$r}", null, true, false, false);
            $rows[] = $rowArray[0] ?? [];
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $rows;
    }

    /**
     * Stream Excel rows in chunks starting from 0-based $startRowIndex without loading entire sheet at once.
     *
     * @return \Generator<int, array<int, list<mixed>>>
     */
    private function streamExcelRowChunks(string $filePath, string $sheetName, int $startRowIndex, int $totalRows1Based, int $chunkSize = 1000): \Generator
    {
        $startRow1Based = $startRowIndex + 1;
        for ($chunkStart = $startRow1Based; $chunkStart <= $totalRows1Based; $chunkStart += $chunkSize) {
            $chunkEnd = min($chunkStart + $chunkSize - 1, $totalRows1Based);
            $rawRows = $this->readExcelChunkRows($filePath, $sheetName, $chunkStart, $chunkEnd);

            $chunk = [];
            foreach ($rawRows as $offset => $row) {
                $zeroBasedIndex = ($chunkStart - 1) + $offset;
                $chunk[$zeroBasedIndex] = $row;
            }

            if (! empty($chunk)) {
                yield $chunk;
            }
        }
    }

    /**
     * Map a raw category text from Excel (column "Kategori") to a valid category key.
     */
    private function normalizeCategory(string $raw): ?string
    {
        return match (strtolower(trim($raw))) {
            'sso', 'so', 'sso_open', 'sso open', 'so open' => Task::CATEGORY_SSO_OPEN,
            'baa' => Task::CATEGORY_BAA,
            'bai' => Task::CATEGORY_BAI,
            'exception', 'exc' => Task::CATEGORY_EXCEPTION,
            'contract_verification', 'verifikasi kontrak', 'verifikasi_kontrak' => Task::CATEGORY_CONTRACT_VERIFICATION,
            'kontrak_exp', 'kontrak exp', 'kontrak' => Task::CATEGORY_KONTRAK_EXP,
            default => null,
        };
    }

    /**
     * Detect the category from an Excel sheet title (e.g. "2 BAI Open", "3 BAA Open").
     * Returns null when the title does not reveal a category.
     */
    private function detectCategoryFromSheetTitle(string $title): ?string
    {
        $title = strtolower(trim($title));

        return match (true) {
            str_contains($title, 'verifikasi kontrak'), str_contains($title, 'contract verification'), str_contains($title, 'verifikasi') => Task::CATEGORY_CONTRACT_VERIFICATION,
            str_contains($title, 'baa') => Task::CATEGORY_BAA,
            str_contains($title, 'bai') => Task::CATEGORY_BAI,
            str_contains($title, 'exception'), str_contains($title, 'exc') => Task::CATEGORY_EXCEPTION,
            str_contains($title, 'contract'), str_contains($title, 'kontrak') => Task::CATEGORY_KONTRAK_EXP,
            str_contains($title, 'so open'), str_contains($title, 'sso'), (bool) preg_match('/\bso\b/i', $title) => Task::CATEGORY_SSO_OPEN,
            default => null,
        };
    }

    /**
     * Detect category from document number prefix/pattern.
     */
    private function detectCategoryFromDocNumber(string $docNumber): ?string
    {
        $doc = strtoupper(trim($docNumber));
        if ($doc === '') {
            return null;
        }

        if (str_starts_with($doc, 'BAA-') || str_starts_with($doc, 'BAA/') || str_starts_with($doc, 'BAA_') || (bool) preg_match('/^BAA\b/i', $doc)) {
            return Task::CATEGORY_BAA;
        }

        if (str_starts_with($doc, 'BAI-') || str_starts_with($doc, 'BAI/') || str_starts_with($doc, 'BAI_') || (bool) preg_match('/^BAI\b/i', $doc)) {
            return Task::CATEGORY_BAI;
        }

        if (str_starts_with($doc, 'SO-') || str_starts_with($doc, 'SSO-') || str_starts_with($doc, 'SO/') || str_starts_with($doc, 'SSO/') || (bool) preg_match('/^(SO|SSO)\b/i', $doc)) {
            return Task::CATEGORY_SSO_OPEN;
        }

        if (str_starts_with($doc, 'EXC-') || str_starts_with($doc, 'EXC/') || (bool) preg_match('/^EXC\b/i', $doc)) {
            return Task::CATEGORY_EXCEPTION;
        }

        if (str_starts_with($doc, 'KTR-') || str_starts_with($doc, 'KTR/') || (bool) preg_match('/^KTR\b/i', $doc)) {
            return Task::CATEGORY_KONTRAK_EXP;
        }

        return null;
    }

    /**
     * Export tasks to Excel (.xlsx).
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        /** @var User $user */
        $user = Auth::user();
        $query = Task::with(['user', 'assigner']);

        $exportCat = $request->input('category');
        ActivityLogger::log(
            ActivityLogger::ACTION_EXPORT_DONE,
            'Mengekspor data tugas'.($exportCat ? ' kategori '.strtoupper($exportCat) : '').' ke Excel',
            null,
            $user,
            null,
            null,
            ['category' => $exportCat]
        );

        // Scoping: Admin sees all, sales/user only sees assigned tasks
        if (! $user->isAdmin()) {
            $query->where('user_id', $user->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('sales_name')) {
            $query->where('sales_name', $request->input('sales_name'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('document_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('service_type', 'like', "%{$search}%")
                    ->orWhere('sales_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('verification_note', 'like', "%{$search}%");
            });
        }

        if ($request->filled('kp')) {
            $query->where('kp', $request->input('kp'));
        }

        if ($request->filled('kategori_segmen')) {
            $query->where('kategori_segmen', $request->input('kategori_segmen'));
        }

        if ($request->filled('deadline_filter')) {
            if ($request->input('deadline_filter') === 'tomorrow') {
                $query->whereDate('due_date', now()->addDay());
            } elseif ($request->input('deadline_filter') === 'today') {
                $query->whereDate('due_date', now());
            } elseif ($request->input('deadline_filter') === 'overdue') {
                $query->whereDate('due_date', '<', now())
                    ->where('status', '!=', Task::STATUS_APPROVED);
            }
        }

        if ($request->filled('month') && is_numeric($request->input('month'))) {
            $query->whereMonth('due_date', (int) $request->input('month'));
        }

        if ($request->filled('year') && is_numeric($request->input('year'))) {
            $query->whereYear('due_date', (int) $request->input('year'));
        }

        $isException = ($request->input('category') === Task::CATEGORY_EXCEPTION || $request->input('category') === 'exception');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Tugas ICON');

        // Headers: Kategori, KP, ID PA / SID, Nama Pelanggan, Nama Layanan, Sales, Status, Deadline, (rpException), Komentar terbaru
        $headers = [
            'A1' => 'Kategori',
            'B1' => 'KP',
            'C1' => 'ID PA / SID',
            'D1' => 'Nama Pelanggan',
            'E1' => 'Nama Layanan',
            'F1' => 'Sales',
            'G1' => 'Status',
            'H1' => 'Deadline',
        ];

        if ($isException) {
            $headers['I1'] = 'rpException';
            $headers['J1'] = 'Komentar terbaru';
            $highestColumn = 'J';
        } else {
            $headers['I1'] = 'Komentar terbaru';
            $highestColumn = 'I';
        }

        foreach ($headers as $cell => $val) {
            $sheet->setCellValue($cell, $val);
        }

        // Header Styling: Bold, background color, centered
        $sheet->getStyle('A1:'.$highestColumn.'1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1D4ED8'], // Blue-700
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);

        // Populate rows with query chunking for performance
        $row = 2;
        $query->orderBy('due_date', 'asc')->chunk(500, function ($tasks) use ($sheet, &$row, $isException): void {
            foreach ($tasks as $task) {
                $sheet->setCellValue('A'.$row, $task->category_label);
                $sheet->setCellValue('B'.$row, $task->kp_label ?: strtoupper($task->kp ?? '-'));
                $sheet->setCellValue('C'.$row, $task->document_number ?: '-');
                $sheet->setCellValue('D'.$row, $task->customer_name ?: '-');
                $sheet->setCellValue('E'.$row, $task->service_type ?: ($task->title ?: '-'));
                $sheet->setCellValue('F'.$row, $task->sales_name ?: ($task->user ? $task->user->name : '-'));
                $sheet->setCellValue('G'.$row, $task->status_label);
                $sheet->setCellValue('H'.$row, $task->due_date ? $task->due_date->format('d/m/Y') : '-');

                if ($isException) {
                    $sheet->setCellValue('I'.$row, (float) ($task->rp_exception ?? 0));
                    $sheet->setCellValue('J'.$row, $task->comments ?: '-');
                } else {
                    $sheet->setCellValue('I'.$row, $task->comments ?: '-');
                }

                $row++;
            }
        });

        $lastRow = max(1, $row - 1);

        // Auto-width for all columns
        foreach (range('A', $highestColumn) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Auto-filter on header
        $sheet->setAutoFilter('A1:'.$highestColumn.$lastRow);

        // Center deadline column
        if ($lastRow >= 2) {
            $sheet->getStyle('H2:H'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // Number format for rpException
        if ($isException && $lastRow >= 2) {
            $sheet->getStyle('I2:I'.$lastRow)->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('I2:I'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        $writer = new Xlsx($spreadsheet);
        $categorySuffix = $request->input('category') ? '_'.$request->input('category') : '_semua_tugas';
        $filename = 'export_tugas_icon'.$categorySuffix.'_'.date('Ymd_His').'.xlsx';

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Determine if two values are actually different after normalization.
     */
    protected function areValuesDifferent(string $field, mixed $old, mixed $new): bool
    {
        // 1. Check if both are empty (null, empty string, or whitespace-only)
        $isOldEmpty = $old === null || (is_string($old) && trim($old) === '');
        $isNewEmpty = $new === null || (is_string($new) && trim($new) === '');

        if ($isOldEmpty && $isNewEmpty) {
            return false;
        }

        // 2. Numeric / Currency fields (rp_exception, harga_baru)
        if (in_array($field, ['rp_exception', 'harga_baru'], true)) {
            $normalizeNum = function ($val): float {
                if ($val === null || $val === '' || $val === '-' || $val === ' - ') {
                    return 0.0;
                }
                if (is_string($val)) {
                    $clean = str_replace(['Rp', 'rp', '.', ' '], '', trim($val));
                    $clean = str_replace(',', '.', $clean);

                    return is_numeric($clean) ? (float) $clean : 0.0;
                }

                return (float) $val;
            };

            return abs($normalizeNum($old) - $normalizeNum($new)) >= 0.0001;
        }

        // 3. Date fields
        if (in_array($field, ['start_date', 'due_date'], true)) {
            $parseDate = function ($val): ?string {
                if ($val === null || $val === '' || $val === '-') {
                    return null;
                }
                try {
                    return ($val instanceof \DateTimeInterface ? Carbon::instance($val) : Carbon::parse($val))->toDateString();
                } catch (\Throwable) {
                    return is_string($val) ? trim($val) : (string) $val;
                }
            };

            return $parseDate($old) !== $parseDate($new);
        }

        // 4. Datetime fields
        if (in_array($field, ['completed_at', 'confirmed_at', 'reviewed_at', 'comment_updated_at', 'done_marked_at'], true)) {
            $parseDateTime = function ($val): ?string {
                if ($val === null || $val === '' || $val === '-') {
                    return null;
                }
                try {
                    return ($val instanceof \DateTimeInterface ? Carbon::instance($val) : Carbon::parse($val))->format('Y-m-d H:i:s');
                } catch (\Throwable) {
                    return is_string($val) ? trim($val) : (string) $val;
                }
            };

            return $parseDateTime($old) !== $parseDateTime($new);
        }

        // 5. Booleans
        if (is_bool($old) || is_bool($new)) {
            return (bool) $old !== (bool) $new;
        }

        // 6. Case-insensitive fields (kp, status, priority, category, kategori_segmen)
        if (in_array($field, ['kp', 'status', 'priority', 'category', 'kategori_segmen'], true)) {
            return strtolower(trim((string) $old)) !== strtolower(trim((string) $new));
        }

        // 7. Generic string / scalar comparison
        $oldStr = is_string($old) ? trim($old) : (string) $old;
        $newStr = is_string($new) ? trim($new) : (string) $new;

        return $oldStr !== $newStr;
    }

    /**
     * Map column name to Indonesian label.
     */
    protected function formatFieldLabel(string $field): string
    {
        $labels = [
            'user_id' => 'Penerima Tugas',
            'sales_name' => 'Nama Sales',
            'title' => 'Judul Tugas',
            'description' => 'Deskripsi',
            'verification_note' => 'Catatan Verifikasi',
            'customer_name' => 'Nama Pelanggan',
            'id_pelanggan' => 'ID Pelanggan',
            'document_number' => 'SID / Dokumen',
            'kp' => 'Kantor Perwakilan (KP)',
            'kategori_segmen' => 'Kategori Segmen',
            'service_type' => 'Jenis Layanan',
            'priority' => 'Prioritas',
            'status' => 'Status',
            'start_date' => 'Tanggal Mulai',
            'due_date' => 'Target Selesai',
            'rp_exception' => 'Nilai Exception',
            'harga_baru' => 'Harga Baru',
            'confirm_to' => 'Konfirmasi Ke',
            'comments' => 'Komentar / Kendala',
            'completed_at' => 'Waktu Selesai',
            'confirmed_at' => 'Waktu Konfirmasi',
            'confirmed_by' => 'Dikonfirmasi Oleh',
            'reviewed_at' => 'Waktu Review',
            'admin_notes' => 'Catatan Admin',
            'submission_notes' => 'Catatan Pengajuan',
            'mutation_id' => 'Klasifikasi Mutasi',
        ];

        return $labels[$field] ?? ucwords(str_replace('_', ' ', $field));
    }

    /**
     * Format field value into human-readable text for activity log details.
     */
    protected function formatFieldValueForLog(string $field, mixed $value, $allUsers): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (in_array($field, ['user_id', 'confirmed_by'], true)) {
            $user = $allUsers->firstWhere('id', (int) $value);

            return $user ? $user->name : (string) $value;
        }

        if (in_array($field, ['rp_exception', 'harga_baru'], true)) {
            if ($value === '-' || $value === 0 || $value === '0' || $value === '0.00') {
                return 'Rp 0';
            }
            $clean = is_string($value) ? str_replace(['Rp', 'rp', '.', ' '], '', $value) : $value;
            $clean = is_string($clean) ? str_replace(',', '.', $clean) : $clean;
            $num = is_numeric($clean) ? (float) $clean : 0.0;

            return 'Rp '.number_format($num, 0, ',', '.');
        }

        if (in_array($field, ['start_date', 'due_date'], true)) {
            try {
                return ($value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value))->format('d/m/Y');
            } catch (\Throwable) {
                return (string) $value;
            }
        }

        if (in_array($field, ['completed_at', 'confirmed_at', 'reviewed_at', 'comment_updated_at'], true)) {
            try {
                return ($value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value))->timezone('Asia/Jakarta')->format('d/m/Y H:i');
            } catch (\Throwable) {
                return (string) $value;
            }
        }

        if ($field === 'status') {
            return Task::statuses()[$value] ?? ucfirst((string) $value);
        }

        if ($field === 'priority') {
            return ucfirst((string) $value);
        }

        return trim((string) $value);
    }

    /**
     * Format initial summary representation for newly added tasks.
     */
    protected function formatInitialTaskValue(Task $task): string
    {
        $parts = [];
        if ($task->title) {
            $parts[] = $task->title;
        }
        if ($task->service_type) {
            $parts[] = 'Layanan: '.$task->service_type;
        }
        $statusLabel = Task::statuses()[$task->status] ?? ucfirst((string) $task->status);
        $parts[] = 'Status: '.$statusLabel;
        if ($task->harga_baru > 0) {
            $parts[] = 'Harga: Rp '.number_format((float) $task->harga_baru, 0, ',', '.');
        } elseif ($task->rp_exception > 0) {
            $parts[] = 'Rp Exception: Rp '.number_format((float) $task->rp_exception, 0, ',', '.');
        }

        return implode(' | ', $parts);
    }

    /**
     * Save uploaded Kontrak Exp file temporarily and build a dry-run preview before execution.
     */
    protected function prepareKontrakExpPreview(
        \Illuminate\Http\UploadedFile $file,
        string $realPath,
        string $fileExtension,
        ?int $defaultUserId,
        ?string $sourceCategory,
        Request $request
    ): RedirectResponse {
        $previewDir = storage_path('app/import_previews');
        if (! is_dir($previewDir)) {
            @mkdir($previewDir, 0775, true);
        }

        $token = (string) Str::uuid();
        $ext = $fileExtension ?: 'csv';
        $tempPath = $previewDir.DIRECTORY_SEPARATOR.$token.'.'.$ext;

        if (! @copy($realPath, $tempPath)) {
            return back()->withInput()->withErrors(['file' => 'Gagal menyimpan file sementara untuk pratinjau.']);
        }

        $previewResult = $this->executeKontrakExpFromPrepared(
            $tempPath,
            $ext,
            $defaultUserId,
            $sourceCategory,
            true,
            $token,
            $file->getClientOriginalName()
        );

        if ($previewResult instanceof RedirectResponse && $previewResult->getSession()?->has('errors')) {
            @unlink($tempPath);

            return $previewResult;
        }

        $request->session()->put("kontrak_exp_preview_files.{$token}", [
            'temp_path' => $tempPath,
            'file_extension' => $ext,
            'default_user_id' => $defaultUserId,
            'source_category' => $sourceCategory,
            'original_name' => $file->getClientOriginalName(),
        ]);

        return $previewResult;
    }

    /**
     * Run Kontrak Exp CSV/Excel synchronization (dry-run preview or transactional execution).
     */
    protected function executeKontrakExpFromPrepared(
        string $filePath,
        string $fileExtension,
        ?int $defaultUserId,
        ?string $sourceCategory,
        bool $dryRun,
        ?string $previewToken = null,
        ?string $originalName = null
    ): RedirectResponse {
        $sbuMapper = new SbuSheetMapper;
        $isCsvFile = in_array(strtolower($fileExtension), ['csv', 'txt'], true);

        $headerRowIndex = null;
        $headerRow = [];
        $inMemoryRows = null;

        if ($isCsvFile) {
            $previewRows = $this->readCsvPreviewRows($filePath, 35);
            $headerRowIndex = $sbuMapper->findHeaderRowIndex($previewRows, Task::CATEGORY_KONTRAK_EXP);
            if ($headerRowIndex === null) {
                return back()->withInput()->withErrors([
                    'file' => "Import ditolak: Baris header kolom (SID / Nomor Kontrak / Nama Pelanggan) tidak ditemukan di file CSV.",
                ]);
            }
            $headerRow = $previewRows[$headerRowIndex];
            $rowChunks = $this->streamCsvRowChunks($filePath, $headerRowIndex + 1, 500);
        } else {
            $spreadsheet = IOFactory::load($filePath);
            $sheetNames = $spreadsheet->getSheetNames();
            $sheet = null;
            foreach ($sheetNames as $sName) {
                if ($this->detectCategoryFromSheetTitle($sName) === Task::CATEGORY_KONTRAK_EXP) {
                    $sheet = $spreadsheet->getSheetByName($sName);
                    break;
                }
            }
            if (! $sheet) {
                $sheet = $spreadsheet->getSheet(0);
            }
            $inMemoryRows = $sheet->toArray(null, true, false, false);
            $headerRowIndex = $sbuMapper->findHeaderRowIndex($inMemoryRows, Task::CATEGORY_KONTRAK_EXP);
            if ($headerRowIndex === null) {
                return back()->withInput()->withErrors([
                    'file' => 'Import ditolak: Baris header kolom tidak ditemukan di sheet.',
                ]);
            }
            $headerRow = $inMemoryRows[$headerRowIndex];
            $sliced = array_slice($inMemoryRows, $headerRowIndex + 1, null, true);
            $rowChunks = array_chunk($sliced, 500, true);
        }

        $isSbuFormat = $sbuMapper->detectFormat($headerRow) === 'sbu';
        $columnMap = $isSbuFormat ? $sbuMapper->buildColumnMap($headerRow, Task::CATEGORY_KONTRAK_EXP) : [];

        // Build user lookup maps
        $allUsers = User::all();
        $usersByEmail = [];
        $usersByNip = [];
        $usersByName = [];
        $usersByFirstName = [];
        foreach ($allUsers as $u) {
            if ($u->email) {
                $usersByEmail[strtolower(trim($u->email))] = $u;
            }
            if ($u->nip) {
                $usersByNip[strtolower(trim($u->nip))] = $u;
            }
            $cleanName = strtolower(preg_replace('/\s+/', ' ', trim($u->name)));
            $usersByName[$cleanName] = $u;
            $parts = explode(' ', $cleanName);
            $firstName = $parts[0] ?? '';
            if ($firstName && strlen($firstName) >= 3) {
                $usersByFirstName[$firstName] = ! array_key_exists($firstName, $usersByFirstName) ? $u : false;
            }
        }

        $resolveUser = function (?string $userIdentifier) use ($allUsers, $usersByEmail, $usersByNip, $usersByName, $usersByFirstName, $defaultUserId): array {
            $cleanIdent = strtolower(trim((string) $userIdentifier));
            $cleanIdent = preg_replace('/\s*\([^)]*\)/', '', $cleanIdent);
            $cleanIdent = preg_replace('/[^a-z0-9\s]/', ' ', $cleanIdent);
            $cleanIdent = preg_replace('/\s+/', ' ', trim($cleanIdent));
            $isInternalSales = in_array($cleanIdent, ['iconnet', 'internal'], true);

            $targetUser = null;
            if ($cleanIdent !== '' && ! $isInternalSales) {
                if (isset($usersByEmail[$cleanIdent])) {
                    $targetUser = $usersByEmail[$cleanIdent];
                } elseif (isset($usersByNip[$cleanIdent])) {
                    $targetUser = $usersByNip[$cleanIdent];
                } elseif (isset($usersByName[$cleanIdent])) {
                    $targetUser = $usersByName[$cleanIdent];
                } else {
                    foreach ($usersByName as $uname => $u) {
                        if (str_contains($cleanIdent, $uname) || str_contains($uname, $cleanIdent)) {
                            $targetUser = $u;
                            break;
                        }
                    }
                    if (! $targetUser) {
                        $identFirstWord = explode(' ', $cleanIdent)[0] ?? '';
                        if ($identFirstWord && ! empty($usersByFirstName[$identFirstWord])) {
                            $targetUser = $usersByFirstName[$identFirstWord];
                        }
                    }
                    if (! $targetUser) {
                        $identWords = array_values(array_filter(explode(' ', $cleanIdent)));
                        if (count($identWords) >= 2) {
                            foreach ($usersByName as $cleanUName => $u) {
                                $userWords = array_values(array_filter(explode(' ', $cleanUName)));
                                if (count($identWords) <= count($userWords)) {
                                    $allMatch = true;
                                    $exactCount = 0;
                                    foreach ($identWords as $idx => $iw) {
                                        $uw = $userWords[$idx];
                                        if ($iw === $uw) {
                                            $exactCount++;
                                        } elseif (strlen($iw) <= 2 && str_starts_with($uw, $iw)) {
                                        } elseif (str_starts_with($uw, $iw) || str_starts_with($iw, $uw)) {
                                        } else {
                                            $allMatch = false;
                                            break;
                                        }
                                    }
                                    if ($allMatch && ($exactCount >= 1 || count($identWords) >= 2)) {
                                        $targetUser = $u;
                                        break;
                                    }
                                }
                            }
                        }
                    }
                    if (! $targetUser) {
                        $bestSimilarity = 0.0;
                        $bestMatchUser = null;
                        foreach ($usersByName as $cleanUName => $u) {
                            similar_text($cleanIdent, $cleanUName, $percent);
                            if ($percent > $bestSimilarity) {
                                $bestSimilarity = $percent;
                                $bestMatchUser = $u;
                            }
                        }
                        if ($bestMatchUser && $bestSimilarity >= 90.0) {
                            $targetUser = $bestMatchUser;
                        }
                    }
                }
            }

            if ($targetUser) {
                return [$targetUser->id, $targetUser->name];
            }
            if ($isInternalSales) {
                return [$defaultUserId ?: Auth::id(), $userIdentifier ?: 'INTERNAL'];
            }
            $fallbackId = $defaultUserId ?: Auth::id();
            $fallbackUser = $allUsers->firstWhere('id', $fallbackId);

            return [$fallbackId, $fallbackUser ? $fallbackUser->name : 'Admin'];
        };

        $existingTasks = Task::where('category', Task::CATEGORY_KONTRAK_EXP)->get();
        $existingById = $existingTasks->keyBy('id');

        $insertedCount = 0;
        $updatedCount = 0;
        $unchangedCount = 0;
        $skippedEmptyCount = 0;
        $totalRowsRead = 0;
        $syncedTaskIds = [];
        $importedContractKeys = [];
        $importedSidKeys = [];
        $docNumberOccurrences = [];
        $exactKeyOccurrences = [];
        $detailRecords = [];
        $errors = [];
        $distribution = [];
        $currentSectionKp = null;

        $csvStats = [
            'total' => 0,
            'done' => 0,
            'on_process' => 0,
            'pln' => 0,
            'publik' => 0,
            'by_kp' => [
                Task::KP_SURABAYA => 0,
                Task::KP_MALANG => 0,
                Task::KP_MADIUN => 0,
                Task::KP_JEMBER => 0,
                Task::KP_INTERNAL => 0,
            ],
        ];

        $processRows = function () use (
            &$rowChunks,
            $sbuMapper,
            $isSbuFormat,
            $columnMap,
            $resolveUser,
            $existingTasks,
            $existingById,
            $dryRun,
            &$insertedCount,
            &$updatedCount,
            &$unchangedCount,
            &$skippedEmptyCount,
            &$totalRowsRead,
            &$syncedTaskIds,
            &$importedContractKeys,
            &$importedSidKeys,
            &$docNumberOccurrences,
            &$exactKeyOccurrences,
            &$detailRecords,
            &$errors,
            &$distribution,
            &$currentSectionKp,
            &$csvStats,
            $allUsers
        ): void {
            foreach ($rowChunks as $chunk) {
                foreach ($chunk as $i => $row) {
                    $rowNum = $i + 1;
                    $totalRowsRead++;

                    $nonEmptyCells = array_values(array_filter(array_map(function ($v) {
                        return trim(preg_replace('/^[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+|[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+$/u', '', (string) ($v ?? '')));
                    }, $row), fn ($v) => $v !== ''));

                    if (count($nonEmptyCells) <= 2 && ! empty($nonEmptyCells[0]) && preg_match('/^kp\s+(surabaya|malang|madiun|jember)\b/i', $nonEmptyCells[0], $kpMatch)) {
                        $currentSectionKp = strtolower($kpMatch[1]);
                        $skippedEmptyCount++;

                        continue;
                    }

                    if ($sbuMapper->isRowEmpty($row)) {
                        $skippedEmptyCount++;

                        continue;
                    }

                    if ($isSbuFormat) {
                        $mapped = $sbuMapper->mapRow($row, $columnMap, Task::CATEGORY_KONTRAK_EXP);
                        if ($mapped === null) {
                            $skippedEmptyCount++;

                            continue;
                        }

                        $docNumber = $mapped['document_number'];
                        $title = $mapped['title'];
                        $description = $mapped['description'];
                        $customerName = $mapped['customer_name'];
                        $serviceType = $mapped['service_type'];
                        $kp = $mapped['kp'] ?: $currentSectionKp;
                        $kategoriSegmen = $mapped['kategori_segmen'];
                        $priority = $mapped['priority'];
                        $rawStatus = $mapped['raw_status'] ?? null;
                        $status = $mapped['status'] ?? Task::STATUS_IN_PROGRESS;
                        $parsedStartDate = $mapped['start_date'];
                        $parsedDueDate = $mapped['due_date'];
                        $userIdentifier = $mapped['sales_identifier'];
                        $comments = $mapped['comments'] ?? null;
                        $idPelanggan = $mapped['id_pelanggan'] ?? null;
                        $isContractLevel = $mapped['is_contract_level'] ?? false;
                        $nomorKontrakLama = $mapped['nomor_kontrak_lama'] ?? null;
                    } else {
                        $docNumber = trim((string) ($row[1] ?? ''));
                        $title = trim((string) ($row[2] ?? ''));
                        $userIdentifier = trim((string) ($row[3] ?? ''));
                        $customerName = trim((string) ($row[4] ?? ''));
                        $serviceType = trim((string) ($row[5] ?? ''));
                        $priority = strtolower(trim((string) ($row[6] ?? 'medium')));
                        $startDate = trim((string) ($row[7] ?? ''));
                        $dueDate = trim((string) ($row[8] ?? ''));
                        $description = trim((string) ($row[9] ?? ''));
                        if ($docNumber === '' && $customerName === '') {
                            $skippedEmptyCount++;

                            continue;
                        }
                        if ($docNumber === '') {
                            $docNumber = 'KTR-'.preg_replace('/[^a-zA-Z0-9]/', '', $customerName);
                        }
                        $title = $title ?: ('Kontrak Exp - '.$docNumber);
                        $kp = $currentSectionKp;
                        $kategoriSegmen = Task::SEGMEN_PUBLIK;
                        $status = Task::STATUS_IN_PROGRESS;
                        $rawStatus = null;
                        $parsedStartDate = $startDate ? ($sbuMapper->tryParseDate($startDate) ?: Carbon::parse($startDate)->toDateString()) : null;
                        $parsedDueDate = $dueDate ? ($sbuMapper->tryParseDate($dueDate) ?: Carbon::parse($dueDate)->toDateString()) : Carbon::today()->addDays(7)->toDateString();
                        $comments = null;
                        $idPelanggan = null;
                        $isContractLevel = false;
                        $nomorKontrakLama = null;
                        if (! in_array($priority, ['low', 'medium', 'high', 'urgent'], true)) {
                            $priority = 'medium';
                        }
                    }

                    // Track CSV statistics
                    $csvStats['total']++;
                    if ($status === Task::STATUS_APPROVED) {
                        $csvStats['done']++;
                    } else {
                        $csvStats['on_process']++;
                    }
                    if ($kategoriSegmen === Task::SEGMEN_PLN) {
                        $csvStats['pln']++;
                    } else {
                        $csvStats['publik']++;
                    }
                    if ($kp && isset($csvStats['by_kp'][$kp])) {
                        $csvStats['by_kp'][$kp]++;
                    }

                    // Track document_number occurrences for conflict reporting (Rule 8)
                    $docKeyLower = mb_strtolower(trim((string) $docNumber));
                    $docNumberOccurrences[$docKeyLower][] = [
                        'row' => $rowNum,
                        'document_number' => $docNumber,
                        'customer_name' => $customerName ?: '-',
                        'kp' => $kp ? strtoupper($kp) : '-',
                    ];

                    [$targetUserId, $targetUserName] = $resolveUser($userIdentifier);

                    // Match existing task using the exact existing Kontrak Exp key logic
                    $existing = null;
                    $contractKey = null;
                    if ($isContractLevel) {
                        $cleanContract = trim((string) ($nomorKontrakLama ?: $docNumber));
                        $cleanCustomer = trim((string) $customerName);
                        $contractKey = mb_strtolower($cleanContract.'|'.$cleanCustomer);

                        if (isset($importedContractKeys[$contractKey])) {
                            $existing = $existingById->get($importedContractKeys[$contractKey]);
                        } else {
                            $existing = $existingTasks->first(function (Task $t) use ($cleanCustomer, $cleanContract) {
                                return mb_strtolower(trim((string) $t->customer_name)) === mb_strtolower($cleanCustomer)
                                    && mb_strtolower(trim((string) $t->document_number)) === mb_strtolower($cleanContract);
                            });
                        }
                    } else {
                        if (isset($importedSidKeys[$docNumber])) {
                            $existing = $existingById->get($importedSidKeys[$docNumber]);
                        } else {
                            $existing = $existingTasks->first(fn (Task $t) => trim((string) $t->document_number) === $docNumber);
                        }
                    }

                    $exactKey = mb_strtolower(trim((string) $docNumber).'|'.trim((string) $customerName));
                    $exactKeyOccurrences[$exactKey][] = [
                        'row' => $rowNum,
                        'document_number' => $docNumber,
                        'customer_name' => $customerName ?: '-',
                    ];

                    if ($existing) {
                        $syncedTaskIds[$existing->id] = true;
                        if ($contractKey) {
                            $importedContractKeys[$contractKey] = $existing->id;
                        } else {
                            $importedSidKeys[$docNumber] = $existing->id;
                        }

                        $updatePayload = [
                            'user_id' => $targetUserId,
                            'title' => $title,
                            'description' => $description ?: $existing->description,
                            'customer_name' => $customerName ?: $existing->customer_name,
                            'service_type' => $serviceType ?: $existing->service_type,
                            'priority' => $priority,
                            'start_date' => $parsedStartDate ?: $existing->start_date,
                            'due_date' => $parsedDueDate ?: $existing->due_date,
                            'sales_name' => $userIdentifier ?: $existing->sales_name,
                            'status' => $status,
                        ];

                        if ($idPelanggan !== null && $idPelanggan !== '') {
                            $updatePayload['id_pelanggan'] = $idPelanggan;
                        }
                        if ($kp) {
                            $updatePayload['kp'] = $kp;
                        }
                        if ($kategoriSegmen) {
                            $updatePayload['kategori_segmen'] = $kategoriSegmen;
                        }
                        if (! empty($comments) && empty(trim((string) $existing->comments))) {
                            $updatePayload['comments'] = $comments;
                            $updatePayload['comment_updated_by'] = Auth::id();
                            $updatePayload['comment_updated_at'] = now();
                        }
                        if ($status === Task::STATUS_APPROVED) {
                            if (! $existing->confirmed_at) {
                                $updatePayload['completed_at'] = now();
                                $updatePayload['confirmed_at'] = now();
                                $updatePayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                $updatePayload['reviewed_at'] = now();
                                $updatePayload['admin_notes'] = $existing->admin_notes ?: 'Disetujui otomatis dari status import (Done)';
                            }
                        } else {
                            $updatePayload['completed_at'] = null;
                            $updatePayload['confirmed_at'] = null;
                            $updatePayload['confirmed_by'] = null;
                            $updatePayload['reviewed_at'] = null;
                            $updatePayload['done_marked_at'] = null;
                            $updatePayload['done_marked_by'] = null;
                        }
                        if (! empty($rawStatus)) {
                            $updatePayload['submission_notes'] = "[Status Excel: {$rawStatus}]";
                        }

                        $clone = clone $existing;
                        $clone->fill($updatePayload);
                        $dirty = $clone->getDirty();

                        $changedFields = [];
                        foreach ($dirty as $field => $newValue) {
                            if (in_array($field, ['id', 'created_at', 'updated_at', 'comment_updated_at', 'comment_updated_by', 'completed_at', 'confirmed_at', 'confirmed_by', 'reviewed_at'], true)) {
                                continue;
                            }
                            $oldValue = $existing->getOriginal($field);
                            if (! $this->areValuesDifferent($field, $oldValue, $newValue)) {
                                continue;
                            }
                            $changedFields[] = [
                                'task_id' => $existing->id,
                                'customer_name' => $existing->customer_name ?: $customerName,
                                'sid' => $existing->document_number ?: $docNumber,
                                'change_type' => 'updated',
                                'field' => $field,
                                'field_label' => $this->formatFieldLabel($field),
                                'old_value' => $this->formatFieldValueForLog($field, $oldValue, $allUsers),
                                'new_value' => $this->formatFieldValueForLog($field, $newValue, $allUsers),
                            ];
                        }

                        if (! empty($changedFields)) {
                            if (! $dryRun) {
                                $existing->fill($updatePayload);
                                $existing->save();
                                foreach ($changedFields as $cf) {
                                    $detailRecords[] = $cf;
                                }
                            }
                            $updatedCount++;
                            $distribution[$targetUserName] = ($distribution[$targetUserName] ?? 0) + 1;
                        } else {
                            $unchangedCount++;
                        }
                    } else {
                        if (! $dryRun) {
                            $newTaskPayload = [
                                'user_id' => $targetUserId,
                                'assigned_by' => Auth::id(),
                                'category' => Task::CATEGORY_KONTRAK_EXP,
                                'document_number' => $docNumber,
                                'title' => $title,
                                'description' => $description,
                                'customer_name' => $customerName,
                                'id_pelanggan' => $idPelanggan ?: null,
                                'kp' => $kp,
                                'kategori_segmen' => $kategoriSegmen,
                                'service_type' => $serviceType,
                                'priority' => $priority,
                                'status' => $status,
                                'rp_exception' => 0,
                                'harga_baru' => 0,
                                'start_date' => $parsedStartDate,
                                'due_date' => $parsedDueDate,
                                'sales_name' => $userIdentifier,
                            ];

                            if ($status === Task::STATUS_APPROVED) {
                                $newTaskPayload['completed_at'] = now();
                                $newTaskPayload['confirmed_at'] = now();
                                $newTaskPayload['confirmed_by'] = Auth::id() ?: $targetUserId;
                                $newTaskPayload['reviewed_at'] = now();
                                $newTaskPayload['admin_notes'] = 'Disetujui otomatis dari status import (Done)';
                            }
                            if (! empty($comments)) {
                                $newTaskPayload['comments'] = $comments;
                                $newTaskPayload['comment_updated_by'] = Auth::id();
                                $newTaskPayload['comment_updated_at'] = now();
                            }
                            if (! empty($rawStatus)) {
                                $newTaskPayload['submission_notes'] = "[Status Excel: {$rawStatus}]";
                            }

                            $newTask = Task::create($newTaskPayload);
                            $existingTasks->push($newTask);
                            $existingById->put($newTask->id, $newTask);
                            $syncedTaskIds[$newTask->id] = true;
                            if ($contractKey) {
                                $importedContractKeys[$contractKey] = $newTask->id;
                            } else {
                                $importedSidKeys[$docNumber] = $newTask->id;
                            }

                            $detailRecords[] = [
                                'task_id' => $newTask->id,
                                'customer_name' => $newTask->customer_name ?: $customerName,
                                'sid' => $newTask->document_number ?: $docNumber,
                                'change_type' => 'added',
                                'field' => 'task',
                                'field_label' => 'Tugas Baru',
                                'old_value' => null,
                                'new_value' => $this->formatInitialTaskValue($newTask),
                            ];
                        } else {
                            // Dry-run virtual ID to handle intra-CSV duplicates gracefully
                            $virtualId = 'new_'.$rowNum;
                            if ($contractKey) {
                                $importedContractKeys[$contractKey] = $virtualId;
                            } else {
                                $importedSidKeys[$docNumber] = $virtualId;
                            }
                        }

                        $insertedCount++;
                        $distribution[$targetUserName] = ($distribution[$targetUserName] ?? 0) + 1;
                    }
                }
            }
        };

        if ($dryRun) {
            $processRows();
        } else {
            DB::beginTransaction();
            try {
                $processRows();

                $staleTasks = $existingTasks->filter(fn (Task $t) => ! isset($syncedTaskIds[$t->id]));
                $prunedCount = 0;
                if ($staleTasks->isNotEmpty()) {
                    $staleIds = $staleTasks->pluck('id')->all();
                    foreach ($staleTasks as $st) {
                        $detailRecords[] = [
                            'task_id' => null,
                            'customer_name' => $st->customer_name ?: '-',
                            'sid' => $st->document_number ?: '-',
                            'change_type' => 'deleted',
                            'field' => 'task',
                            'field_label' => 'Dihapus (Tidak ada di CSV)',
                            'old_value' => $st->title ?: $st->document_number,
                            'new_value' => null,
                        ];
                    }
                    $prunedCount = Task::where('category', Task::CATEGORY_KONTRAK_EXP)
                        ->whereIn('id', $staleIds)
                        ->delete();
                }

                $summaryText = "Sinkronisasi Kontrak Exp: {$csvStats['total']} data CSV ({$csvStats['done']} selesai, {$csvStats['on_process']} on process, {$csvStats['pln']} PLN, {$csvStats['publik']} Publik) — {$insertedCount} baru, {$updatedCount} diperbarui, {$unchangedCount} tidak berubah, {$prunedCount} dihapus";

                $activityLog = ActivityLogger::log(
                    ActivityLogger::ACTION_IMPORT_DONE,
                    $summaryText,
                    null,
                    null,
                    null,
                    null,
                    ['category' => Task::CATEGORY_KONTRAK_EXP]
                );

                if ($activityLog && ! empty($detailRecords)) {
                    $now = now();
                    $rowsToInsert = [];
                    foreach ($detailRecords as $rec) {
                        $rec['activity_log_id'] = $activityLog->id;
                        $rec['created_at'] = $now;
                        $rec['updated_at'] = $now;
                        $rowsToInsert[] = $rec;
                    }
                    foreach (array_chunk($rowsToInsert, 500) as $chunk) {
                        ActivityLogDetail::insert($chunk);
                    }
                }

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();

                return redirect()->route('tasks.import.view', $sourceCategory ? ['category' => $sourceCategory] : [])
                    ->withErrors(['file' => 'Terjadi kesalahan saat sinkronisasi Kontrak Exp: '.$e->getMessage()]);
            }
        }

        // Collect contract number conflicts (Rule 8: e.g. PT Paiton Energy vs Bendahara Desa Purworejo)
        $conflicts = [];
        foreach ($docNumberOccurrences as $occurrences) {
            if (count($occurrences) > 1) {
                $rowDesc = implode(' & ', array_map(fn ($o) => "Baris #{$o['row']} ({$o['customer_name']})", $occurrences));
                $conflicts[] = "Nomor kontrak/dokumen sama '{$occurrences[0]['document_number']}': {$rowDesc}";
            }
        }

        if ($dryRun) {
            $staleTasks = $existingTasks->filter(fn (Task $t) => ! isset($syncedTaskIds[$t->id]));
            $toDeleteList = $staleTasks->map(fn (Task $t) => [
                'id' => $t->id,
                'customer_name' => $t->customer_name ?: 'Tanpa Nama Pelanggan',
                'document_number' => $t->document_number ?: '-',
                'status' => $t->status === Task::STATUS_APPROVED ? 'Selesai' : 'On Process',
                'kp' => $t->kp ? strtoupper($t->kp) : '-',
            ])->values()->all();

            $previewData = [
                'token' => $previewToken,
                'original_name' => $originalName ?: basename($filePath),
                'inserted' => $insertedCount,
                'updated' => $updatedCount,
                'unchanged' => $unchangedCount,
                'to_delete_count' => count($toDeleteList),
                'to_delete' => $toDeleteList,
                'skipped_empty' => $skippedEmptyCount,
                'csv_stats' => $csvStats,
                'conflicts' => $conflicts,
            ];

            return redirect()->route('tasks.import.view', $sourceCategory ? ['category' => $sourceCategory] : [])
                ->with('kontrak_exp_preview', $previewData);
        }

        $kpSummaryParts = [];
        foreach ($csvStats['by_kp'] as $kpKey => $kpCnt) {
            $kpSummaryParts[] = ucfirst($kpKey).": {$kpCnt}";
        }

        $feedback = "Sinkronisasi Kontrak Exp selesai! Total CSV: {$csvStats['total']} tugas "
            ."({$csvStats['done']} selesai, {$csvStats['on_process']} on process | "
            ."PLN: {$csvStats['pln']}, Publik: {$csvStats['publik']} | "
            .implode(', ', $kpSummaryParts).'). '
            ."Hasil: {$insertedCount} baru, {$updatedCount} diperbarui, {$unchangedCount} tidak berubah, {$prunedCount} dihapus.";

        if (! empty($conflicts)) {
            $feedback .= ' Bentrok nomor kontrak (tetap diimpor): '.count($conflicts).' kasus.';
        }

        $importSummary = [
            'rows_read' => $totalRowsRead,
            'skipped_empty' => $skippedEmptyCount,
            'imported' => $insertedCount + $updatedCount,
            'inserted' => $insertedCount,
            'updated' => $updatedCount,
            'unchanged' => $unchangedCount,
            'pruned' => $prunedCount,
            'kontrak_exp_stats' => $csvStats,
            'conflicts' => $conflicts,
            'failed' => count($errors),
            'errors' => $errors,
        ];

        return redirect()->route('tasks.category', Task::CATEGORY_KONTRAK_EXP)
            ->with('success', $feedback)
            ->with('import_summary', $importSummary)
            ->with('import_errors', $errors);
    }
}
