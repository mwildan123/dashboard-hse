<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\Http\UploadedFile;

class HseController extends Controller
{
    private const CACHE_FRESH_TTL = 120;

    private function storageFile(): string
    {
        return storage_path('app/hse_records.json');
    }

    private function getSpreadsheetId(): string
    {
        $rawId = env('GOOGLE_SPREADSHEET_ID', '153-vC1sOgz3aS4O2R_MuGlTg1x3BzgGRfV_C5YsTMxk');
        $spreadsheetId = $rawId;
        if (preg_match('/spreadsheets\/d\/([a-zA-Z0-9-_]+)/', $spreadsheetId, $matches)) {
            $spreadsheetId = $matches[1];
        }
        return trim($spreadsheetId, " \t\n\r\0\x0B\"'");
    }

    private function getRecordsSheetUrls(): array
    {
        $spreadsheetId = $this->getSpreadsheetId();
        if (! $spreadsheetId) {
            return [];
        }

        return [
            'records_sheet1' => "https://docs.google.com/spreadsheets/d/{$spreadsheetId}/gviz/tq?tqx=out:csv&sheet=" . urlencode('Sheet1'),
            'records_form' => "https://docs.google.com/spreadsheets/d/{$spreadsheetId}/gviz/tq?tqx=out:csv&sheet=" . urlencode('Form Responses 1'),
        ];
    }

    private function parseRecordsCsvContent(string $csvData): array
    {
        $records = [];
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $csvData);
        rewind($stream);

        fgetcsv($stream); // skip baris header
        while (($row = fgetcsv($stream)) !== false) {
            if (empty($row) || (empty($row[0]) && empty($row[1]))) continue;
            if (strtolower(trim($row[1] ?? '')) === 'tanggal') continue;

            $records[] = [
                'timestamp' => $row[0] ?? '',
                'tanggal' => $row[1] ?? '',
                'panel' => $row[12] ?? '',
                'bulan' => $row[13] ?? '',
                'tahun' => $row[14] ?? '',
                'watt' => $row[15] ?? '',
                'kw' => $row[16] ?? '',
                'kwh' => '',
                'consumed' => '',
                'keterangan' => $row[8] ?? '',

                // Utama
                'kw_utama' => $row[2] ?? '',
                'kwh_utama' => $row[3] ?? '',
                'consumed_utama' => $row[4] ?? '',

                // Office
                'kw_office' => $row[5] ?? '',
                'kwh_office' => $row[6] ?? '',
                'consumed_office' => $row[7] ?? '',

                'jam_pencatatan' => $row[9] ?? '',
                'picture' => $this->normalizePictureValue($row[11] ?? ($row[10] ?? '')),
            ];
        }
        fclose($stream);

        return $records;
    }

    private function isRecordsCacheFresh(): bool
    {
        $file = $this->storageFile();
        return file_exists($file) && (time() - filemtime($file) <= self::CACHE_FRESH_TTL);
    }

    /**
     * Fetch data from Google Spreadsheet via public CSV export URL.
     * Supports stale-while-revalidate caching and falls back to local JSON file if fetch fails.
     */
    private function readRecords(bool $allowStale = false): array
    {
        $local = $this->readLocalRecords();
        if (! empty($local) && ($allowStale || $this->isRecordsCacheFresh())) {
            return $local;
        }

        $spreadsheetId = $this->getSpreadsheetId();
        if ($spreadsheetId) {
            $allRecords = [];
            $urls = $this->getRecordsSheetUrls();

            // 1. Prioritas Utama: Tarik kedua sheet secara paralel via Google CSV export
            try {
                $responses = Http::pool(function (Pool $pool) use ($urls) {
                    $calls = [];
                    foreach ($urls as $key => $url) {
                        $calls[] = $pool->as($key)
                            ->timeout(20)
                            ->withHeaders([
                                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                                'Accept' => 'text/csv,text/plain,*/*',
                            ])
                            ->withOptions(['verify' => false, 'allow_redirects' => true])
                            ->get($url);
                    }
                    return $calls;
                });

                foreach ($urls as $key => $_url) {
                    $response = $responses[$key] ?? null;
                    if ($response instanceof Response && $response->successful()) {
                        $csvData = trim($response->body());
                        if ($csvData) {
                            $allRecords = array_merge($allRecords, $this->parseRecordsCsvContent($csvData));
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal membaca records via CSV pool: ' . $e->getMessage());
            }

            if (count($allRecords) > 0) {
                $this->writeRecords($allRecords);
                return $allRecords;
            }

            // 2. Fallback: coba Sheets API jika CSV export tidak tersedia
            $sheetsToRead = ['Sheet1', 'Form Responses 1'];
            try {
                foreach ($sheetsToRead as $sheetName) {
                    try {
                        $sheetData = \Revolution\Google\Sheets\Facades\Sheets::spreadsheet($spreadsheetId)->sheet($sheetName)->get();
                        if ($sheetData && count($sheetData) > 1) {
                            for ($i = 1; $i < count($sheetData); $i++) {
                                $row = $sheetData[$i];
                                if (empty($row) || (empty($row[0]) && empty($row[1]))) continue;
                                if (strtolower(trim($row[1] ?? '')) === 'tanggal') continue;

                                $allRecords[] = [
                                    'timestamp' => $row[0] ?? '',
                                    'tanggal' => $row[1] ?? '',
                                    'panel' => $row[12] ?? '',
                                    'bulan' => $row[13] ?? '',
                                    'tahun' => $row[14] ?? '',
                                    'watt' => $row[15] ?? '',
                                    'kw' => $row[16] ?? '',
                                    'kwh' => '',
                                    'consumed' => '',
                                    'keterangan' => $row[8] ?? '',

                                    // Utama
                                    'kw_utama' => $row[2] ?? '',
                                    'kwh_utama' => $row[3] ?? '',
                                    'consumed_utama' => $row[4] ?? '',

                                    // Office
                                    'kw_office' => $row[5] ?? '',
                                    'kwh_office' => $row[6] ?? '',
                                    'consumed_office' => $row[7] ?? '',

                                    'jam_pencatatan' => $row[9] ?? '',
                                    'picture' => $this->normalizePictureValue($row[11] ?? ($row[10] ?? '')),
                                ];
                            }
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("Gagal membaca {$sheetName} via Sheets API: " . $e->getMessage());
                    }
                }

                if (count($allRecords) > 0) {
                    $this->writeRecords($allRecords);
                    return $allRecords;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Google Sheets API Error: ' . $e->getMessage());
            }
        }

        return $local;
    }

    private function readLocalRecords(): array
    {
        $file = $this->storageFile();
        if (! file_exists($file)) return [];
        $contents = file_get_contents($file);
        $decoded = json_decode((string) $contents, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function writeRecords(array $records): void
    {
        $directory = dirname($this->storageFile());

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->storageFile(), json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function normalizePictureValue(?string $value): string
    {
        if (blank($value)) {
            return '';
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            $url = trim($value);
            // Ubah link menjadi format view agar tidak error 403 saat diklik user
            if (str_contains($url, 'drive.google.com/open?id=')) {
                $id = str_replace('https://drive.google.com/open?id=', '', $url);
                return 'https://drive.google.com/file/d/' . $id . '/view';
            }
            if (str_contains($url, 'drive.google.com/file/d/')) {
                $parts = explode('/', parse_url($url, PHP_URL_PATH));
                $id = $parts[3] ?? '';
                if ($id) {
                    return 'https://drive.google.com/file/d/' . $id . '/view';
                }
            }
            return $url;
        }

        if (str_starts_with($value, 'hse-pictures/')) {
            return Storage::url($value);
        }

        if (str_starts_with($value, '/hse-pictures/')) {
            return Storage::url(ltrim($value, '/'));
        }

        return trim($value);
    }

    private function saveUploadedPicture(?UploadedFile $file): ?string
    {
        if (! $file || ! $file->isValid()) {
            return null;
        }

        $mime = strtolower($file->getMimeType() ?? '');
        $allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];

        if (! in_array($mime, $allowed, true)) {
            return null;
        }

        $original = file_get_contents($file->getRealPath());
        if ($original === false) {
            return null;
        }

        $image = @imagecreatefromstring($original);
        if ($image === false) {
            return $file->storePublicly('hse-pictures', 'public');
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $maxDimension = 1200;
        $ratio = min(1, $maxDimension / max($width, $height));

        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $path = 'hse-pictures/' . uniqid('hse_', true) . '.jpg';
        $tempPath = tempnam(sys_get_temp_dir(), 'hseimg');

        if ($tempPath !== false) {
            imagejpeg($resized, $tempPath, 75);
            Storage::disk('public')->put($path, file_get_contents($tempPath));
            unlink($tempPath);
        }

        imagedestroy($image);
        imagedestroy($resized);

        return $path;
    }

    /**
     * Display the HSE dashboard.
     */
    public function beranda()
    {
        $sources = $this->scopeSources('beranda');
        if (request()->boolean('refresh')) {
            $this->syncSourcesParallel($sources, false);
        } else {
            // Pada cold start (cache belum ada), tarik semua cache yang hilang secara paralel
            $missing = array_values(array_filter($sources, fn ($s) => ! $this->hasCacheData($s)));
            if (count($missing) > 1) {
                $this->syncSourcesParallel($missing, false);
            }
        }
        $this->shareSyncMeta('beranda');

        // 1. KWh sum for today or latest record
        $kwhToday = 0;
        $kwhCardTitle = 'Konsumsi Hari Ini';
        $kwhStatusText = 'Menunggu Data';
        $kwhStatusClass = 'slate';

        try {
            $records = $this->readRecords(true);
            $mappedRecords = collect($records)->map(function ($record) {
                $rawTimestamp = trim($record['timestamp'] ?? '');
                $rawTanggal = trim($record['tanggal'] ?? '');
                $rawJam = trim($record['jam_pencatatan'] ?? '');

                $isGoogleForm = strlen($rawTimestamp) > 10;
                $carbon = null;

                if ($isGoogleForm) {
                    $dateStr = !empty($rawTanggal) ? $rawTanggal : explode(' ', $rawTimestamp)[0];
                    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $dateStr, $m)) {
                        $day = (int)$m[1];
                        $month = (int)$m[2];
                        $year = (int)$m[3];

                        $hour = 0; $min = 0; $sec = 0;
                        $timeSource = !empty($rawJam) ? $rawJam : $rawTimestamp;
                        if (preg_match('/(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?/', $timeSource, $tm)) {
                            $hour = (int)$tm[1];
                            $min = (int)$tm[2];
                            $sec = isset($tm[3]) ? (int)$tm[3] : 0;
                        }
                        $carbon = \Carbon\Carbon::create($year, $month, $day, $hour, $min, $sec);
                    }
                } else {
                    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $rawTanggal, $m)) {
                        $month = (int)$m[1];
                        $day = (int)$m[2];
                        $year = (int)$m[3];
                        $carbon = \Carbon\Carbon::create($year, $month, $day, 0, 0, 0);
                    }
                }

                if (!$carbon) {
                    try {
                        $carbon = \Carbon\Carbon::parse($rawTanggal ?: $rawTimestamp);
                    } catch (\Throwable $e) {
                        $carbon = now();
                    }
                }

                $record['_carbon'] = $carbon;
                return $record;
            });

            $sortedRecords = $mappedRecords->sortBy(function($record) {
                return $record['_carbon']->timestamp;
            })->values();

            $prevKwhUtama = null;
            $prevKwhOffice = null;
            $daysConsumption = [];

            foreach ($sortedRecords as $record) {
                $dateKey = $record['_carbon']->format('Y-m-d');
                $dateFormatted = $record['_carbon']->locale('id')->translatedFormat('d M Y');

                $rawKwhUtama = trim($record['kwh_utama'] ?? ($record['kwh'] ?? ''));
                $rawConsumedUtama = trim($record['consumed_utama'] ?? ($record['consumed'] ?? ''));
                $currentKwhUtama = floatval(str_replace(',', '.', $rawKwhUtama));
                $consumedUtama = floatval(str_replace(',', '.', $rawConsumedUtama));

                if ($consumedUtama <= 0 && $currentKwhUtama > 0 && $prevKwhUtama !== null && $currentKwhUtama >= $prevKwhUtama) {
                    $consumedUtama = round($currentKwhUtama - $prevKwhUtama, 1);
                }
                if ($currentKwhUtama > 0) $prevKwhUtama = $currentKwhUtama;

                $rawKwhOffice = trim($record['kwh_office'] ?? '');
                $rawConsumedOffice = trim($record['consumed_office'] ?? '');
                $currentKwhOffice = floatval(str_replace(',', '.', $rawKwhOffice));
                $consumedOffice = floatval(str_replace(',', '.', $rawConsumedOffice));

                if ($consumedOffice <= 0 && $currentKwhOffice > 0 && $prevKwhOffice !== null && $currentKwhOffice >= $prevKwhOffice) {
                    $consumedOffice = round($currentKwhOffice - $prevKwhOffice, 1);
                }
                if ($currentKwhOffice > 0) $prevKwhOffice = $currentKwhOffice;

                $totalDay = $consumedUtama + $consumedOffice;
                if ($totalDay > 0) {
                    $daysConsumption[$dateKey] = [
                        'date_key' => $dateKey,
                        'label' => $dateFormatted,
                        'consumed' => $totalDay,
                    ];
                }
            }

            $todayKey = now()->format('Y-m-d');
            if (isset($daysConsumption[$todayKey])) {
                $kwhToday = $daysConsumption[$todayKey]['consumed'];
                $kwhCardTitle = 'Konsumsi Hari Ini';
                $kwhStatusText = 'Hari Ini (Normal)';
                $kwhStatusClass = 'good';
            } elseif (!empty($daysConsumption)) {
                $lastDay = end($daysConsumption);
                $kwhToday = $lastDay['consumed'];
                $kwhCardTitle = 'Konsumsi Terakhir';
                $kwhStatusText = 'Terakhir: ' . $lastDay['label'];
                $kwhStatusClass = 'good';
            }
        } catch (\Throwable $e) {
            // Ignore error for homepage summary
        }

        // 2. Forklift Stats
        $forkliftReady = 0;
        $forkliftTotal = 0;
        try {
            $allForklifts = $this->readForkliftData(true);
            $forkliftTotal = count($allForklifts);
        } catch (\Throwable $e) {
            // Ignore error
        }

        // 3. Vehicles
        $vehicleTotal = 0;
        try {
            $vehicleTotal = count($this->readVehicleData(true));
        } catch (\Throwable $e) {
            // Ignore error
        }

        // 4. Prycam
        $prycamCount = 0;
        $prycamKw = 0;
        $prycamStatusText = 'Belum Ada Data';
        $prycamStatusClass = 'slate';
        try {
            $sessionRecords = session('temp_monitoring_data', []);
            $permanentRecords = $this->readPrycamRecords();
            $allPrycam = array_merge($permanentRecords, $sessionRecords);

            $todayStr1 = now()->format('Y-m-d');
            $todayStr2 = now()->format('d/m/Y');
            
            // Cek apakah ada input sesi hari ini
            $sessionToday = collect($sessionRecords)->filter(function($r) use ($todayStr1, $todayStr2) {
                $tgl = $r['timestamp'] ?? '';
                return strpos($tgl, $todayStr1) !== false || strpos($tgl, $todayStr2) !== false;
            });

            if ($sessionToday->isNotEmpty()) {
                $prycamCount = $sessionToday->count();
                $prycamKw = $sessionToday->sum(function($r) {
                    $kw = floatval(str_replace(',', '.', $r['kw'] ?? '0'));
                    if ($kw == 0 && !empty($r['watt'])) {
                        $kw = floatval(str_replace(',', '.', $r['watt'])) / 1000;
                    }
                    return $kw;
                });
                $prycamStatusText = $prycamCount . ' Panel Dicek Hari Ini';
                $prycamStatusClass = 'good';
            } else {
                // Gunakan data periode monitoring terakhir dari data permanent
                $lastPeriod = collect($permanentRecords)->filter(fn($r) => !empty($r['bulan']) && !empty($r['tahun']))
                    ->groupBy(fn($r) => $r['bulan'] . ' ' . $r['tahun'])
                    ->last();

                if ($lastPeriod && $lastPeriod->isNotEmpty()) {
                    $periodName = ($lastPeriod[0]['bulan'] ?? '') . ' ' . ($lastPeriod[0]['tahun'] ?? '');
                    $activePanels = $lastPeriod->filter(function($r) {
                        $kw = floatval(str_replace(',', '.', $r['kw'] ?? '0'));
                        if ($kw == 0 && !empty($r['watt'])) {
                            $kw = floatval(str_replace(',', '.', $r['watt'])) / 1000;
                        }
                        return $kw > 0;
                    });
                    
                    $prycamKw = $activePanels->sum(function($r) {
                        $kw = floatval(str_replace(',', '.', $r['kw'] ?? '0'));
                        if ($kw == 0 && !empty($r['watt'])) {
                            $kw = floatval(str_replace(',', '.', $r['watt'])) / 1000;
                        }
                        return $kw;
                    });
                    $prycamCount = $lastPeriod->count();
                    $prycamStatusText = $prycamCount . ' Panel (' . $periodName . ')';
                    $prycamStatusClass = 'good';
                } else {
                    $prycamCount = count($allPrycam);
                    $prycamKw = 0;
                    $prycamStatusText = $prycamCount > 0 ? ($prycamCount . ' Panel Terdata') : 'Belum Ada Data';
                    $prycamStatusClass = $prycamCount > 0 ? 'good' : 'slate';
                }
            }
        } catch (\Throwable $e) {
            // Ignore error
        }
        
        // 5. Permit To Entry Stats
        $permitTotal = 0;
        try {
            $allPermits = $this->getMergedPermitEntryData(true);
            $permitTotal = count($allPermits);
        } catch (\Throwable $e) {
            // Ignore error
        }

        // 6. Permit To Work Stats
        $ptwTotal = 0;
        $ptwActive = 0;
        try {
            $allPtw = $this->getMergedPermitWorkData(true);
            $ptwTotal = count($allPtw);
            $ptwActive = collect($allPtw)->where('status', 'Aktif')->count();
        } catch (\Throwable $e) {
            // Ignore error
        }

        return view('pages.beranda', [
            'kwhToday' => $kwhToday,
            'kwhCardTitle' => $kwhCardTitle,
            'kwhStatusText' => $kwhStatusText,
            'kwhStatusClass' => $kwhStatusClass,
            'forkliftReady' => $forkliftReady,
            'forkliftTotal' => $forkliftTotal,
            'vehicleTotal' => $vehicleTotal,
            'prycamCount' => $prycamCount,
            'prycamKw' => $prycamKw,
            'prycamStatusText' => $prycamStatusText,
            'prycamStatusClass' => $prycamStatusClass,
            'permitTotal' => $permitTotal,
            'ptwTotal' => $ptwTotal,
            'ptwActive' => $ptwActive,
        ]);
    }

    public function index()
    {
        $googleRecords = collect($this->readRecords())
            ->map(function ($record, $index) {
                $kwValue = $record['kw'] ?? '';
                if ($kwValue === '' && ! empty($record['kwh'])) {
                    $kwValue = (string) ((float) str_replace(',', '.', (string) $record['kwh']) / 1000);
                }

                return [
                    'No' => $index + 1,
                    'Machine' => $record['panel'] ?? '',
                    'Bulan' => $record['bulan'] ?? '',
                    'Tahun' => $record['tahun'] ?? '',
                    'Watt' => $record['watt'] ?? '',
                    'Kw' => $kwValue,
                    'Ket' => $record['keterangan'] ?? '',
                    '_timestamp' => $record['timestamp'] ?? now()->toDateTimeString(),
                ];
            })
            ->values();

        $sessionRecords = collect(session('temp_monitoring_data', []))
            ->map(function ($record, $index) use ($googleRecords) {
                $kwValue = $record['kw'] ?? '';
                if ($kwValue === '' && ! empty($record['kwh'])) {
                    $kwValue = (string) ((float) str_replace(',', '.', (string) $record['kwh']) / 1000);
                }

                return [
                    'No' => $googleRecords->count() + $index + 1,
                    'Machine' => $record['panel'] ?? '',
                    'Bulan' => $record['bulan'] ?? '',
                    'Tahun' => $record['tahun'] ?? '',
                    'Watt' => $record['watt'] ?? '',
                    'Kw' => $kwValue,
                    'Ket' => $record['keterangan'] ?? '',
                    '_timestamp' => $record['timestamp'] ?? now()->toDateTimeString(),
                ];
            })
            ->values();

        $values = $googleRecords
            ->merge($sessionRecords)
            ->sortByDesc('_timestamp')
            ->values()
            ->map(function ($row, $index) {
                $row['No'] = $index + 1;
                return $row;
            });

        return view('dashboard', compact('values'));
    }

    /**
     * Normalize jenis kendaraan to consistent values: Motor, Mobil, Motor & Mobil
     */
    private function normalizeJenis(string $jenis): string
    {
        $lower = strtolower(trim($jenis));
        if ($lower === '' || $lower === '-') return 'Motor';
        if (str_contains($lower, 'motor') && str_contains($lower, 'mobil')) return 'Motor & Mobil';
        if (str_contains($lower, 'mobil')) return 'Mobil';
        if (str_contains($lower, 'motor')) return 'Motor';
        return ucfirst($lower);
    }

    /**
     * Display Monitoring kWh (Gabungan Google Sheets + Data Sementara dari Session)
     */
    private function parseVehicleCsvRows(array $rows): array
    {
        if (count($rows) === 0) {
            return [];
        }

        $header = array_map(function ($value) {
            $normalized = strtolower(trim((string) $value));
            $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized);
            return trim((string) $normalized, '_');
        }, $rows[0]);

        $result = [];
        for ($i = 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (! is_array($row) || count($row) === 0) {
                continue;
            }

            $data = [];
            foreach ($header as $index => $key) {
                $data[$key] = $row[$index] ?? '';
            }

            $nama = $data['nama'] ?? $data['nama_pegawai'] ?? $data['nama_karyawan'] ?? '';
            $jenis = $data['jenis'] ?? $data['jenis_kendaraan'] ?? $data['jenis_kendaraan_terdaftar'] ?? '';
            $plat = $data['plat_nomor'] ?? $data['plat'] ?? $data['nomor_plat'] ?? '';
            $sim = $data['sim'] ?? $data['sim_nomor'] ?? $data['nomor_sim'] ?? '';
            $simExp = $data['masa_berlaku_sim'] ?? $data['berlaku_sim'] ?? $data['tanggal_berlaku_sim'] ?? '';
            $stnkExp = $data['masa_berlaku_stnk'] ?? $data['berlaku_stnk'] ?? $data['tanggal_berlaku_stnk'] ?? '';

            if (stripos($sim, 'SIM A') !== false && stripos($sim, 'SIM C') !== false) {
                $jenis = 'Motor & Mobil';
            }

            if ($nama === '' && $plat === '') {
                continue;
            }

            $simStatus = strtolower((string) ($data['status_sim'] ?? ''));
            if ($simStatus === '') {
                if (str_contains(strtolower((string) $sim), 'tidak') || str_contains(strtolower((string) $sim), 'none')) {
                    $simStatus = 'bad';
                } elseif ($sim === '' && ($simExp === '' || str_starts_with($simExp, 'http'))) {
                    $simStatus = 'empty';
                } else {
                    $simStatus = 'good';
                }
            }
            if ($simStatus === 'good') {
                if ($simExp === '' || $simExp === '-' || str_starts_with($simExp, 'http')) {
                    $simStatus = 'empty';
                } else {
                    try {
                        $expDate = \Carbon\Carbon::parse($simExp);
                        $daysLeft = now()->diffInDays($expDate, false);
                        if ($daysLeft <= 30 && $daysLeft >= 0) {
                            $simStatus = 'warn';
                        } elseif ($daysLeft < 0) {
                            $simStatus = 'bad';
                        }
                    } catch (\Throwable $e) {
                    }
                }
            }

            $stnkStatus = strtolower((string) ($data['status_stnk'] ?? ''));
            if ($stnkStatus === '') {
                $stnkStatus = 'good';
            }

            $result[] = [
                'nama' => trim((string) $nama),
                'jenis' => $this->normalizeJenis($jenis),
                'plat' => trim((string) $plat),
                'sim' => trim((string) $sim ?: 'Tidak Ada'),
                'sim_exp' => trim((string) $simExp ?: now()->toDateString()),
                'sim_status' => in_array($simStatus, ['good', 'warn', 'bad', 'empty'], true) ? $simStatus : 'good',
                'stnk_exp' => trim((string) $stnkExp ?: now()->toDateString()),
                'stnk_status' => in_array($stnkStatus, ['good', 'warn', 'bad'], true) ? $stnkStatus : 'good',
                'updated_at' => trim((string) ($data['updated_at'] ?? $data['terakhir_update'] ?? now()->format('Y-m-d H:i:s'))),
            ];
        }

        return $result;
    }

    /**
     * Cache key & TTL untuk data kendaraan dari Google Apps Script
     */
    private function vehicleCacheFile(): string
    {
        return storage_path('app/vehicle_cache.json');
    }

    private function getVehicleCache(bool $allowStale = false): ?array
    {
        $cacheFile = $this->vehicleCacheFile();
        if (! file_exists($cacheFile)) {
            return null;
        }

        $content = json_decode((string) file_get_contents($cacheFile), true);
        if (! is_array($content) || ! isset($content['data']) || ! is_array($content['data'])) {
            return null;
        }

        if (! $allowStale && (! isset($content['expires_at']) || time() > $content['expires_at'])) {
            return null;
        }

        return $content['data'];
    }

    private function isVehicleCacheFresh(): bool
    {
        $cacheFile = $this->vehicleCacheFile();
        if (! file_exists($cacheFile)) {
            return false;
        }
        $content = json_decode((string) file_get_contents($cacheFile), true);
        return is_array($content) && isset($content['expires_at']) && time() <= $content['expires_at'] && ! empty($content['data']);
    }

    private function setVehicleCache(array $data): void
    {
        $directory = dirname($this->vehicleCacheFile());
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->vehicleCacheFile(), json_encode([
            'expires_at' => time() + self::CACHE_FRESH_TTL,
            'cached_at' => now()->format('Y-m-d H:i:s'),
            'data' => $data,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function clearVehicleCache(): void
    {
        $cacheFile = $this->vehicleCacheFile();
        if (file_exists($cacheFile)) {
            unlink($cacheFile);
        }
    }

    /**
     * Normalize header dari Google Apps Script response ke format internal
     */
    private function normalizeAppsScriptData(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            // Normalize semua key ke lowercase + underscore
            $normalized = [];
            foreach ($row as $key => $value) {
                $k = strtolower(trim((string) $key));
                $k = preg_replace('/[^a-z0-9]+/', '_', $k);
                $k = trim((string) $k, '_');
                $normalized[$k] = trim((string) $value);
            }

            $nama = $normalized['nama'] ?? $normalized['nama_pegawai'] ?? $normalized['nama_karyawan'] ?? $normalized['nama_lengkap'] ?? '';
            $jenis = $normalized['jenis'] ?? $normalized['jenis_kendaraan'] ?? $normalized['jenis_kendaraan_terdaftar'] ?? $normalized['kendaraan_yang_digunakan_ke_pci'] ?? $normalized['kendaraan'] ?? '';
            
            // Collect any plate number
            $platFields = ['plat_nomor', 'plat', 'nomor_plat', 'no_polisi', 'nopol', 'plat_nomor_motor_yang_digunakan_ke_pci_tulis_keduanya_jika_berganti_ganti_kendaraan', 'plat_nomor_mobil_yang_digunakan_ke_pci_tulis_keduanya_jika_berganti_ganti_kendaraan'];
            $platArr = [];
            foreach ($platFields as $f) {
                if (!empty($normalized[$f])) $platArr[] = $normalized[$f];
            }
            $plat = implode(' / ', array_unique($platArr));

            $sim = $normalized['sim'] ?? $normalized['sim_nomor'] ?? $normalized['nomor_sim'] ?? $normalized['no_sim'] ?? $normalized['kepemilikan_sim'] ?? $normalized['sim_apa_yang_dimiliki'] ?? '';
            
            // Collect SIM exp
            $simExpFields = ['masa_berlaku_sim', 'berlaku_sim', 'tanggal_berlaku_sim', 'expired_sim', 'sim_exp', 'masa_berlaku_sim_a_sesuai_foto_yg_diupload', 'masa_berlaku_sim_c_sesuai_foto_yg_diupload'];
            $simExpArr = [];
            foreach ($simExpFields as $f) {
                if (!empty($normalized[$f])) $simExpArr[] = $normalized[$f];
            }
            $simExp = implode(' / ', array_unique($simExpArr));

            if (stripos($sim, 'SIM A') !== false && stripos($sim, 'SIM C') !== false) {
                $jenis = 'Motor & Mobil';
            }

            $stnkExp = $normalized['masa_berlaku_stnk'] ?? $normalized['berlaku_stnk'] ?? $normalized['tanggal_berlaku_stnk'] ?? $normalized['expired_stnk'] ?? $normalized['stnk_exp'] ?? '';
            
            $timestamp = $normalized['timestamp'] ?? $normalized['waktu'] ?? $normalized['tanggal'] ?? $normalized['updated_at'] ?? '';
            
            // Links to photos - Smartly distribute them because Google Form uploads might end up in the wrong column
            $raw_sim_a = $normalized['foto_sim_a'] ?? '';
            $raw_sim_c = $normalized['foto_sim_c'] ?? '';
            $all_sim_photos = array_values(array_filter(array_map('trim', explode(',', $raw_sim_a . ',' . $raw_sim_c))));
            
            $sim_list = strtolower((string) $sim);
            $has_sim_a = str_contains($sim_list, 'sim a');
            $has_sim_c = str_contains($sim_list, 'sim c');
            
            $foto_sim_a = implode(',', $all_sim_photos);
            $foto_sim_c = '';
            $raw_stnk = $normalized['foto_stnk_kendaraan_yang_dipakai_ke_pci'] ?? '';
            $stnk_photos = array_values(array_filter(array_map('trim', explode(',', $raw_stnk))));
            $foto_stnk = implode(',', $stnk_photos);

            if ($nama === '' && $plat === '') {
                continue;
            }

            // Infer SIM type if empty but date exists
            if ($sim === '' && $simExp !== '') {
                if (strtolower($jenis) === 'motor') {
                    $sim = 'SIM C';
                } elseif (strtolower($jenis) === 'mobil') {
                    $sim = 'SIM A';
                } else {
                    $sim = 'Ada (Tidak Disebutkan)';
                }
            }

            // Determine SIM status
            $simStatus = strtolower((string) ($normalized['status_sim'] ?? $normalized['sim_status'] ?? ''));
            if ($simStatus === '') {
                $simLower = strtolower((string) $sim);
                if ((str_contains($simLower, 'tidak') && !str_contains($simLower, 'disebutkan')) || str_contains($simLower, 'none') || str_contains($simLower, 'belum') || $sim === '-') {
                    $simStatus = 'bad';
                } elseif ($sim === '' && ($simExp === '' || str_starts_with($simExp, 'http'))) {
                    $simStatus = 'empty';
                } else {
                    $simStatus = 'good';
                }
            }

            // Determine STNK status
            $stnkStatus = strtolower((string) ($normalized['status_stnk'] ?? $normalized['stnk_status'] ?? ''));
            if ($stnkStatus === '') {
                $stnkStatus = 'good';
            }

            // Warn if expiring within 30 days, and mark empty if no date
            if ($simStatus === 'good') {
                if ($simExp === '' || $simExp === '-' || str_starts_with($simExp, 'http')) {
                    $simStatus = 'empty';
                } else {
                    try {
                        $expDate = \Carbon\Carbon::parse($simExp);
                        $daysLeft = now()->diffInDays($expDate, false);
                        if ($daysLeft <= 30 && $daysLeft >= 0) {
                            $simStatus = 'warn';
                        } elseif ($daysLeft < 0) {
                            $simStatus = 'bad';
                        }
                    } catch (\Throwable $e) {
                        // ignore parse errors
                    }
                }
            }

            if ($stnkStatus === 'good') {
                if ($stnkExp !== '' && $stnkExp !== '-') {
                    try {
                        $expDate = \Carbon\Carbon::parse($stnkExp);
                        $daysLeft = now()->diffInDays($expDate, false);
                        if ($daysLeft <= 30 && $daysLeft >= 0) {
                            $stnkStatus = 'warn';
                        } elseif ($daysLeft < 0) {
                            $stnkStatus = 'bad';
                        }
                    } catch (\Throwable $e) {
                        // ignore parse errors
                    }
                } else {
                    // Karena form sheet tidak meminta tanggal STNK, anggap sah jika foto STNK ada
                    $stnkStatus = !empty($foto_stnk) ? 'good' : 'empty';
                }
            }

            $result[] = [
                'nama' => $nama,
                'jenis' => $this->normalizeJenis($jenis),
                'plat' => $plat,
                'sim' => $sim ?: 'Tidak Ada',
                'sim_exp' => $simExp ?: '-',
                'sim_status' => in_array($simStatus, ['good', 'warn', 'bad', 'empty'], true) ? $simStatus : 'good',
                'stnk_exp' => $stnkExp ?: '-',
                'stnk_status' => in_array($stnkStatus, ['good', 'warn', 'bad'], true) ? $stnkStatus : 'good',
                'foto_sim_a' => $foto_sim_a,
                'foto_sim_c' => $foto_sim_c,
                'foto_stnk' => $foto_stnk,
                'updated_at' => $timestamp ?: now()->format('Y-m-d H:i:s'),
            ];
        }

        return $result;
    }

    private function getVehicleCsvUrl(): string
    {
        return 'https://docs.google.com/spreadsheets/d/1CO8pQHO_ABBRgTYMZMV95WtHz68E16GbBQb53At81nQ/export?format=csv';
    }

    private function parseVehicleCsvContent(string $csvData): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $csvData);
        rewind($stream);

        $headers = fgetcsv($stream);
        if (! $headers) {
            fclose($stream);
            return [];
        }

        $normHeaders = [];
        foreach ($headers as $h) {
            $k = strtolower(trim((string) $h));
            $k = preg_replace('/[^a-z0-9]+/', '_', $k);
            $k = trim((string) $k, '_');
            $normHeaders[] = $k;
        }

        $parsed = [];
        while (($rowVals = fgetcsv($stream)) !== false) {
            if ($rowVals === [null] || count($rowVals) === 0) continue;

            $row = [];
            foreach ($normHeaders as $idx => $key) {
                $val = trim($rowVals[$idx] ?? '');
                if ($val !== '') {
                    if (!isset($row[$key]) || $row[$key] === '') {
                        $row[$key] = $val;
                    } else {
                        if ($row[$key] !== $val && !str_contains($row[$key], $val)) {
                            $row[$key] .= ' / ' . $val;
                        }
                    }
                }
            }
            if (count($row) > 0) {
                $parsed[] = $row;
            }
        }
        fclose($stream);

        return $this->normalizeAppsScriptData($parsed);
    }

    private function readVehicleDataFromGoogle(bool $allowStale = false): array
    {
        // ── 1) Cek cache dulu ──────────────────────────────────────
        $cached = $this->getVehicleCache($allowStale);
        if ($cached !== null && count($cached) > 0) {
            return $cached;
        }

        // ── 2) PRIORITAS UTAMA: Parse CSV langsung dari spreadsheet yang diminta user
        $csvUrl = $this->getVehicleCsvUrl();
        try {
            $response = Http::timeout(30)->withOptions(['verify' => false])->get($csvUrl);
            if ($response->successful()) {
                $csvData = trim($response->body());
                if ($csvData) {
                    $finalParsed = $this->parseVehicleCsvContent($csvData);
                    if (count($finalParsed) > 0) {
                        $this->setVehicleCache($finalParsed);
                        \Illuminate\Support\Facades\Log::info('Vehicle data loaded from CSV: ' . count($finalParsed) . ' records');
                        return $finalParsed;
                    }
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Google CSV fetch failed: ' . $e->getMessage());
        }

        return $this->getVehicleCache(true) ?? [];
    }

    private function readVehicleData(bool $allowStale = false): array
    {
        $googleVehicles = $this->readVehicleDataFromGoogle($allowStale);
        if (count($googleVehicles) > 0) {
            return $googleVehicles;
        }

        $candidates = [
            storage_path('app/vehicle_data.json'),
            storage_path('app/vehicle-data.json'),
            storage_path('app/vehicle_monitoring.json'),
            storage_path('app/vehicle-data.csv'),
            storage_path('app/vehicle_data.csv'),
        ];

        foreach ($candidates as $file) {
            if (! file_exists($file)) {
                continue;
            }

            $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if ($extension === 'json') {
                $contents = file_get_contents($file);
                $decoded = json_decode((string) $contents, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    return $decoded;
                }
            }

            if ($extension === 'csv') {
                $handle = fopen($file, 'r');
                if ($handle === false) {
                    continue;
                }

                $rows = [];
                while (($row = fgetcsv($handle)) !== false) {
                    if ($row === [null] || count($row) === 0) {
                        continue;
                    }
                    $rows[] = $row;
                }
                fclose($handle);

                $parsed = $this->parseVehicleCsvRows($rows);
                if (count($parsed) > 0) {
                    return $parsed;
                }
            }
        }

        return [];
    }

    public function vehicleMonitoring()
    {
        if (request()->boolean('refresh')) {
            $this->syncSourcesParallel(['vehicle'], false);
        }
        $this->shareSyncMeta('kendaraan');

        $vehicles = collect($this->readVehicleData(true))
            ->map(function ($vehicle, $index) {
                $simStatus = strtolower((string) ($vehicle['sim_status'] ?? ''));
                if (! in_array($simStatus, ['good', 'warn', 'bad', 'empty'], true)) {
                    $simStatus = str_contains(strtolower((string) ($vehicle['sim'] ?? '')), 'tidak') ? 'bad' : 'good';
                }

                $stnkStatus = strtolower((string) ($vehicle['stnk_status'] ?? ''));
                if (! in_array($stnkStatus, ['good', 'warn', 'bad', 'empty'], true)) {
                    $stnkStatus = 'good';
                }

                return [
                    'nama' => (string) ($vehicle['nama'] ?? 'Nama tidak tersedia'),
                    'jenis' => (string) ($vehicle['jenis'] ?? 'Motor'),
                    'plat' => (string) ($vehicle['plat'] ?? ''),
                    'sim' => (string) ($vehicle['sim'] ?? 'SIM A'),
                    'sim_exp' => (string) ($vehicle['sim_exp'] ?? now()->toDateString()),
                    'sim_status' => $simStatus,
                    'stnk_exp' => (string) ($vehicle['stnk_exp'] ?? now()->toDateString()),
                    'stnk_status' => $stnkStatus,
                    'foto_sim_a' => (string) ($vehicle['foto_sim_a'] ?? ''),
                    'foto_sim_c' => (string) ($vehicle['foto_sim_c'] ?? ''),
                    'foto_stnk' => (string) ($vehicle['foto_stnk'] ?? ''),
                    'updated_at' => (string) ($vehicle['updated_at'] ?? now()->format('Y-m-d H:i:s')),
                    'no' => $index + 1,
                ];
            })
            ->reverse()
            ->values()
            ->all();

        $withSim = collect($vehicles)->filter(fn ($item) => $item['sim_status'] === 'good' || $item['sim_status'] === 'warn')->values()->all();
        $withoutSim = collect($vehicles)->filter(fn ($item) => $item['sim_status'] === 'bad')->values()->all();
        $emptySim = collect($vehicles)->filter(fn ($item) => $item['sim_status'] === 'empty')->values()->all();
        $totalVehicle = count($vehicles);
        $motorCount = collect($vehicles)->filter(fn ($v) => strtolower($v['jenis']) === 'motor')->count();
        $mobilCount = collect($vehicles)->filter(fn ($v) => strtolower($v['jenis']) === 'mobil')->count();
        $bothCount = collect($vehicles)->filter(fn ($v) => strtolower($v['jenis']) === 'motor & mobil')->count();
        $warnCount = collect($vehicles)->filter(fn ($v) => $v['sim_status'] === 'warn' || $v['stnk_status'] === 'warn')->count();
        $lastSync = now()->translatedFormat('d M Y, H:i');

        $submits = collect($vehicles)
            ->map(function ($vehicle, $index) {
                $updatedAt = \Carbon\Carbon::parse($vehicle['updated_at'] ?? now()->toDateTimeString());

                return [
                    'tgl' => $updatedAt->translatedFormat('d/m/Y'),
                    'waktu' => $updatedAt->format('H:i'),
                    'nama' => $vehicle['nama'],
                    'jenis' => $vehicle['jenis'],
                    'plat' => $vehicle['plat'],
                    'aksi' => $index % 2 === 0 ? 'Baru' : 'Update',
                ];
            })
            ->take(10)
            ->values()
            ->all();

        return view('pages.monitor-kendaraan', compact(
            'vehicles',
            'withSim',
            'withoutSim',
            'emptySim',
            'submits',
            'totalVehicle',
            'motorCount',
            'mobilCount',
            'bothCount',
            'warnCount',
            'lastSync'
        ));
    }

    private function vehicleFilePath(): string
    {
        return storage_path('app/vehicle_data.json');
    }

    private function writeVehicleData(array $vehicles): void
    {
        $directory = dirname($this->vehicleFilePath());
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->vehicleFilePath(), json_encode($vehicles, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $csvPath = storage_path('app/vehicle_data.csv');
        $headers = ['nama', 'jenis', 'plat', 'sim', 'sim_exp', 'sim_status', 'stnk_exp', 'stnk_status', 'updated_at'];
        $handle = fopen($csvPath, 'w');
        if ($handle !== false) {
            fputcsv($handle, $headers);
            foreach ($vehicles as $vehicle) {
                fputcsv($handle, [
                    $vehicle['nama'] ?? '',
                    $vehicle['jenis'] ?? '',
                    $vehicle['plat'] ?? '',
                    $vehicle['sim'] ?? '',
                    $vehicle['sim_exp'] ?? '',
                    $vehicle['sim_status'] ?? 'good',
                    $vehicle['stnk_exp'] ?? '',
                    $vehicle['stnk_status'] ?? 'good',
                    $vehicle['updated_at'] ?? now()->format('Y-m-d H:i:s'),
                ]);
            }
            fclose($handle);
        }
    }

    private function syncVehicleToGoogleSheet(array $vehicle): void
    {
        $spreadsheetId = env('GOOGLE_SPREADSHEET_ID');
        $sheetName = env('GOOGLE_SHEET_NAME', 'Data untuk GDrive');

        if (! $spreadsheetId) {
            return;
        }

        try {
            $sheetData = \Revolution\Google\Sheets\Facades\Sheets::spreadsheet($spreadsheetId)->sheet($sheetName)->get();
            if (! is_array($sheetData)) {
                return;
            }

            $rows = array_values($sheetData);
            $latest = collect($rows)->map(fn ($row) => is_array($row) ? $row : [])
                ->filter(fn ($row) => count($row) > 0)
                ->values();

            if ($latest->count() === 0) {
                return;
            }

            $payload = [
                $vehicle['nama'] ?? '',
                $vehicle['jenis'] ?? '',
                $vehicle['plat'] ?? '',
                $vehicle['sim'] ?? '',
                $vehicle['sim_exp'] ?? '',
                $vehicle['sim_status'] ?? 'good',
                $vehicle['stnk_exp'] ?? '',
                $vehicle['stnk_status'] ?? 'good',
                $vehicle['updated_at'] ?? now()->format('Y-m-d H:i:s'),
            ];

            \Revolution\Google\Sheets\Facades\Sheets::spreadsheet($spreadsheetId)->sheet($sheetName)->append([$payload]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Vehicle Google sync failed: ' . $e->getMessage());
        }
    }

    public function vehicleStore(Request $request)
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', 'string', 'max:100'],
            'plat' => ['required', 'string', 'max:50'],
            'sim' => ['nullable', 'string', 'max:100'],
            'sim_exp' => ['nullable', 'date'],
            'stnk_exp' => ['nullable', 'date'],
        ]);

        $vehicle = [
            'nama' => trim((string) ($validated['nama'] ?? '')),
            'jenis' => trim((string) ($validated['jenis'] ?? 'Motor')),
            'plat' => trim((string) ($validated['plat'] ?? '')),
            'sim' => trim((string) ($validated['sim'] ?? 'Tidak Ada')),
            'sim_exp' => trim((string) ($validated['sim_exp'] ?? now()->toDateString())),
            'sim_status' => str_contains(strtolower((string) ($validated['sim'] ?? '')), 'tidak') ? 'bad' : 'good',
            'stnk_exp' => trim((string) ($validated['stnk_exp'] ?? now()->toDateString())),
            'stnk_status' => 'good',
            'updated_at' => now()->format('Y-m-d H:i:s'),
        ];

        $vehicles = $this->readVehicleData();
        $normalizedPlat = strtolower($vehicle['plat']);
        $vehicles = collect($vehicles)
            ->filter(function ($item) use ($normalizedPlat) {
                return strtolower((string) ($item['plat'] ?? '')) !== $normalizedPlat;
            })
            ->values()
            ->all();

        $vehicles[] = $vehicle;
        $this->writeVehicleData($vehicles);
        $this->syncVehicleToGoogleSheet($vehicle);

        return redirect()->route('registrasi-kendaraan')->with('success', 'Data kendaraan berhasil disimpan dan di-sync.');
    }

    public function monitorKwh()
    {
        if (request()->boolean('refresh')) {
            $this->syncSourcesParallel(['records'], false);
        }
        $this->shareSyncMeta('kwh');

        $records = $this->readRecords(true);

        // Parse dates and add a sortable timestamp
        $mappedRecords = collect($records)->map(function ($record) {
            $rawTimestamp = trim($record['timestamp'] ?? '');
            $rawTanggal = trim($record['tanggal'] ?? '');
            $rawJam = trim($record['jam_pencatatan'] ?? '');

            $isGoogleForm = strlen($rawTimestamp) > 10;
            $carbon = null;

            if ($isGoogleForm) {
                // Dari Google Form: format tanggal adalah d/m/Y (Indonesian DD/MM/YYYY)
                $dateStr = !empty($rawTanggal) ? $rawTanggal : explode(' ', $rawTimestamp)[0];
                if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $dateStr, $m)) {
                    $day = (int)$m[1];
                    $month = (int)$m[2];
                    $year = (int)$m[3];

                    $hour = 0; $min = 0; $sec = 0;
                    $timeSource = !empty($rawJam) ? $rawJam : $rawTimestamp;
                    if (preg_match('/(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?/', $timeSource, $tm)) {
                        $hour = (int)$tm[1];
                        $min = (int)$tm[2];
                        $sec = isset($tm[3]) ? (int)$tm[3] : 0;
                    }
                    $carbon = \Carbon\Carbon::create($year, $month, $day, $hour, $min, $sec);
                }
            } else {
                // Dari Sheet1: format tanggal adalah m/d/Y (US Month/Day/Year)
                if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $rawTanggal, $m)) {
                    $month = (int)$m[1];
                    $day = (int)$m[2];
                    $year = (int)$m[3];
                    $carbon = \Carbon\Carbon::create($year, $month, $day, 0, 0, 0);
                }
            }

            if (!$carbon) {
                try {
                    $carbon = \Carbon\Carbon::parse($rawTanggal ?: $rawTimestamp);
                } catch (\Throwable $e) {
                    $carbon = now();
                }
            }

            $record['_carbon'] = $carbon;
            return $record;
        });

        // Sort chronologically (oldest first) to calculate differences correctly
        $sortedRecords = $mappedRecords->sortBy(function($record) {
            return $record['_carbon']->timestamp;
        })->values();

        $formattedRecords = [];
        $prevKwhUtama = null;
        $prevKwhOffice = null;

        foreach ($sortedRecords as $record) {
            $parsedDate = $record['_carbon']->translatedFormat('d M Y');
            
            // --- UTAMA ---
            $rawKwhUtama = trim($record['kwh_utama'] ?? ($record['kwh'] ?? ''));
            $rawKwUtama = trim($record['kw_utama'] ?? ($record['kw'] ?? ''));
            $rawConsumedUtama = trim($record['consumed_utama'] ?? ($record['consumed'] ?? ''));
            
            $currentKwhUtama = floatval(str_replace(',', '.', $rawKwhUtama));
            $currentKwUtama = floatval(str_replace(',', '.', $rawKwUtama));
            $consumedUtama = floatval(str_replace(',', '.', $rawConsumedUtama));

            // Auto-calculate consumed utama jika kosong di sheet
            if ($consumedUtama <= 0 && $currentKwhUtama > 0 && $prevKwhUtama !== null && $currentKwhUtama >= $prevKwhUtama) {
                $consumedUtama = round($currentKwhUtama - $prevKwhUtama, 1);
                $rawConsumedUtama = (string) $consumedUtama;
            }
            if ($currentKwhUtama > 0) {
                $prevKwhUtama = $currentKwhUtama;
            }
            
            // --- OFFICE ---
            $rawKwhOffice = trim($record['kwh_office'] ?? '');
            $rawKwOffice = trim($record['kw_office'] ?? '0');
            $rawConsumedOffice = trim($record['consumed_office'] ?? '');
            
            $currentKwhOffice = floatval(str_replace(',', '.', $rawKwhOffice));
            $currentKwOffice = floatval(str_replace(',', '.', $rawKwOffice));
            $consumedOffice = floatval(str_replace(',', '.', $rawConsumedOffice));

            // Auto-calculate consumed office jika kosong di sheet
            if ($consumedOffice <= 0 && $currentKwhOffice > 0 && $prevKwhOffice !== null && $currentKwhOffice >= $prevKwhOffice) {
                $consumedOffice = round($currentKwhOffice - $prevKwhOffice, 1);
                $rawConsumedOffice = (string) $consumedOffice;
            }
            if ($currentKwhOffice > 0) {
                $prevKwhOffice = $currentKwhOffice;
            }
            
            $pictureUrl = !empty($record['picture']) ? $this->normalizePictureValue($record['picture']) : '';
            $hasPicture = !empty($pictureUrl);
            $hasCatatan = !empty(trim($record['keterangan'] ?? ''));

            if ($currentKwhUtama > 0 || $currentKwUtama > 0 || $consumedUtama > 0 || $currentKwhOffice > 0 || $currentKwOffice > 0 || $consumedOffice > 0 || $hasPicture || $hasCatatan) {
                $formattedRecords[] = [
                    'tgl' => $parsedDate,
                    'date_key' => $record['_carbon']->format('Y-m-d'),
                    'jam' => $record['jam_pencatatan'] ?? '',
                    'kw_utama' => ($rawKwUtama !== '' && $rawKwUtama !== '-') ? $rawKwUtama : '-',
                    'kwh_utama' => ($rawKwhUtama !== '' && $rawKwhUtama !== '-') ? $rawKwhUtama : '-',
                    'consumed_utama' => ($rawConsumedUtama !== '' && $rawConsumedUtama !== '-') ? $rawConsumedUtama : '-',
                    'kw_office' => ($rawKwOffice !== '' && $rawKwOffice !== '-') ? $rawKwOffice : '-',
                    'kwh_office' => ($rawKwhOffice !== '' && $rawKwhOffice !== '-') ? $rawKwhOffice : '-',
                    'consumed_office' => ($rawConsumedOffice !== '' && $rawConsumedOffice !== '-') ? $rawConsumedOffice : '-',
                    // Keep float values for chart aggregations
                    '_float_consumed_utama' => $consumedUtama,
                    '_float_consumed_office' => $consumedOffice,
                    'catatan' => $record['keterangan'] ?? '',
                    'picture' => $pictureUrl,
                ];
            }
        }

        // Newest first — data terbaru di paling atas tabel
        $formattedRecords = array_reverse($formattedRecords);

        $trendData = collect($formattedRecords)
            ->groupBy(fn ($record) => $record['date_key'] ?? ($record['tgl'] ?? ''))
            ->map(function ($items) {
                $dateKey = $items[0]['date_key'] ?? ($items[0]['tgl'] ?? '');
                $utama = collect($items)->sum('_float_consumed_utama');
                $office = collect($items)->sum('_float_consumed_office');

                return [
                    'date_key' => $dateKey,
                    'label' => $items[0]['tgl'] ?? '',
                    'utama' => (float) $utama,
                    'office' => (float) $office,
                ];
            })
            ->filter(fn ($item) => $item['utama'] > 0 || $item['office'] > 0)
            ->sortBy('date_key', SORT_STRING)
            ->values()
            ->all();

        $totalRecord = count($formattedRecords);
        $totalConsumed = collect($formattedRecords)->sum('_float_consumed_utama') + collect($formattedRecords)->sum('_float_consumed_office');
        $recordsWithConsumption = collect($formattedRecords)->filter(fn($r) => ($r['_float_consumed_utama'] > 0 || $r['_float_consumed_office'] > 0))->count();
        $rataRata = $recordsWithConsumption > 0 ? $totalConsumed / $recordsWithConsumption : 0;
        
        // Gabungkan data input permanen dan session
        $permanentInput = $this->readPrycamRecords();
        $sessionInput = session('temp_monitoring_data', []);
        $allInputRecords = array_merge($permanentInput, $sessionInput);

        // Format session input data for the new dedicated input table
        $inputRecords = collect($allInputRecords)
            ->filter(function ($record) {
                $panel = strtolower(trim($record['panel'] ?? ''));
                return !in_array($panel, ['utama', 'office', 'panel utama', 'panel office']);
            })
            ->map(function ($record, $index) {
                $kwValue = $record['kw'] ?? '';
                if ($kwValue === '' && ! empty($record['watt'])) {
                    $kwValue = (string) ((float) str_replace(',', '.', (string) $record['watt']) / 1000);
                }

                $timestamp = $record['timestamp'] ?? now()->format('Y-m-d H:i:s');
                
                $bulanMap = [
                    'Januari' => '01', 'Februari' => '02', 'Maret' => '03', 'April' => '04',
                    'Mei' => '05', 'Juni' => '06', 'Juli' => '07', 'Agustus' => '08',
                    'September' => '09', 'Oktober' => '10', 'November' => '11', 'Desember' => '12'
                ];
                $m = $bulanMap[$record['bulan'] ?? ''] ?? '01';
                $y = $record['tahun'] ?? date('Y');
                $syntheticDate = "{$y}-{$m}-01";

                return [
                    '_original_index' => $index,
                    'No' => $index + 1,
                    'Machine' => $record['panel'] ?? '',
                    'Bulan' => $record['bulan'] ?? '',
                    'Tahun' => $record['tahun'] ?? '',
                    'Watt' => $record['watt'] ?? '',
                    'Kw' => $kwValue,
                    'Ket' => $record['keterangan'] ?? '',
                    '_timestamp' => $timestamp,
                    '_date_key' => $syntheticDate,
                ];
            })
            ->reverse()
            ->values()
            ->map(function ($row, $index) {
                $row['No'] = $index + 1;
                return $row;
            });

        // Calculate latest sync time
        $maxCarbonRecord = $mappedRecords->max(fn($r) => clone $r['_carbon']);
        
        $sessionMax = collect(session('temp_monitoring_data', []))->map(function($item) {
             try { return \Carbon\Carbon::parse($item['timestamp'] ?? now()); } 
             catch (\Exception $e) { return now(); }
        })->max();

        $latestCarbon = null;
        if ($maxCarbonRecord && $sessionMax) {
            $latestCarbon = $maxCarbonRecord->greaterThan($sessionMax) ? $maxCarbonRecord : $sessionMax;
        } else {
            $latestCarbon = $maxCarbonRecord ?: ($sessionMax ?: now());
        }

        $lastSync = $latestCarbon->translatedFormat('d M Y, H:i');

        return view('pages.monitor-kwh', [
            'records' => $formattedRecords,
            'trendData' => $trendData,
            'days' => array_map(fn ($row) => $row['label'], $trendData),
            'fullDates' => array_map(fn ($row) => $row['date_key'], $trendData),
            'utama' => array_map(fn ($row) => (float) ($row['utama'] ?? 0), $trendData),
            'office' => array_map(fn ($row) => (float) ($row['office'] ?? 0), $trendData),
            'totalRecord' => $totalRecord,
            'totalConsumed' => $totalConsumed,
            'rataRata' => $rataRata,
            'inputRecords' => $inputRecords,
            'lastSync' => $lastSync,
        ]);
    }

    /**
     * Path ke prycam_kwh.json di storage, auto-seed dari database/data jika belum ada.
     */
    public function prycamPath(): string
    {
        $storage = storage_path('app/prycam_kwh.json');
        $seed = database_path('data/prycam_kwh.json');

        if (!file_exists($storage) && file_exists($seed)) {
            $dir = dirname($storage);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @copy($seed, $storage);
        }
        return $storage;
    }

    /**
     * Baca data permanen Prycam, fallback ke seed database jika storage kosong/hilang.
     */
    public function readPrycamRecords(): array
    {
        $path = $this->prycamPath();
        if (file_exists($path)) {
            $data = json_decode(file_get_contents($path), true);
            if (!empty($data) && is_array($data)) {
                return $data;
            }
        }
        $seed = database_path('data/prycam_kwh.json');
        if (file_exists($seed)) {
            $data = json_decode(file_get_contents($seed), true);
            if (!empty($data) && is_array($data)) {
                return $data;
            }
        }
        return [];
    }

    /**
     * Show the form page.
     */
    public function form()
    {
        return view('hse-form');
    }

    /**
     * Store submitted HSE form entry (Simpan ke Session & Redirect ke Monitoring kWh).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'panel' => ['nullable', 'string', 'max:255'],
            'bulan' => ['nullable', 'string', 'max:100'],
            'tahun' => ['nullable', 'string', 'max:20'],
            'watt' => ['nullable', 'string', 'max:255'],
            'kwh' => ['nullable', 'string', 'max:255'],
            'kw' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $kwhValue = trim((string) ($validated['kwh'] ?? ''));
        $kwValue = trim((string) ($validated['kw'] ?? ''));
        if ($kwValue === '' && $kwhValue !== '') {
            $kwValue = (string) ((float) str_replace(',', '.', $kwhValue) / 1000);
        }

        $row = [
            'timestamp' => now()->format('Y-m-d H:i:s'),
            'panel' => $validated['panel'] ?? '',
            'bulan' => $validated['bulan'] ?? '',
            'tahun' => $validated['tahun'] ?? '',
            'watt' => $validated['watt'] ?? '',
            'kwh' => $kwhValue,
            'kw' => $kwValue,
            'keterangan' => $validated['keterangan'] ?? '',
        ];

        $jsonPath = $this->prycamPath();
        $permanentInput = $this->readPrycamRecords();
        $permanentInput[] = $row;
        file_put_contents($jsonPath, json_encode($permanentInput, JSON_PRETTY_PRINT));

        return redirect()->route('hse.form')->with('success', 'Data tersimpan! Silakan cek di Dashboard jika diperlukan.');
    }

    /**
     * Clear local dashboard records.
     */
    public function reset()
    {
        $this->writeRecords([]);
        session()->forget('temp_monitoring_data');

        return redirect()->route('monitor-kwh')->with('success', 'Data dashboard berhasil dibersihkan.');
    }

    /**
     * API endpoint untuk AJAX polling real-time data.
     */
    public function apiRecords()
    {
        $records = collect($this->readRecords())
            ->sortByDesc('timestamp')
            ->values()
            ->toArray();

        return response()->json([
            'status' => 'ok',
            'count' => count($records),
            'data' => $records,
        ]);
    }

    /**
     * Hapus data session dari tabel Data Input Monitoring.
     */
    public function deleteSessionData($id)
    {
        $id = (int) $id;
        $permanentInput = $this->readPrycamRecords();
        $jsonPath = $this->prycamPath();
        
        $sessionData = session('temp_monitoring_data', []);
        
        if ($id < count($permanentInput)) {
            unset($permanentInput[$id]);
            file_put_contents($jsonPath, json_encode(array_values($permanentInput), JSON_PRETTY_PRINT));
        } else {
            $sessionIdx = $id - count($permanentInput);
            if (isset($sessionData[$sessionIdx])) {
                unset($sessionData[$sessionIdx]);
                session(['temp_monitoring_data' => array_values($sessionData)]);
            }
        }
        
        return redirect(route('konsumsi-listrik') . '#dashboard-input')->with('success', 'Data berhasil dihapus.');
    }

    /**
     * Webhook endpoint — dipanggil oleh Google Apps Script saat ada form submit baru.
     * Menghapus cache sehingga data terbaru langsung dimuat di halaman berikutnya.
     */
    public function vehicleWebhook(Request $request)
    {
        // Validasi secret sederhana (opsional)
        $secret = env('VEHICLE_WEBHOOK_SECRET', '');
        $requestSecret = $request->header('X-Webhook-Secret', $request->input('secret', ''));

        if ($secret !== '' && $requestSecret !== $secret) {
            \Illuminate\Support\Facades\Log::warning('Vehicle webhook: invalid secret');
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        // Clear cache agar data terbaru langsung dimuat
        $this->clearVehicleCache();

        $payload = $request->all();
        \Illuminate\Support\Facades\Log::info('Vehicle webhook received', $payload);

        return response()->json([
            'status' => 'ok',
            'message' => 'Webhook received, cache cleared',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * API endpoint untuk AJAX polling data kendaraan (real-time refresh).
     */
    public function apiVehicles(Request $request)
    {
        $vehicles = collect($this->readVehicleData())
            ->map(function ($vehicle, $index) {
                $simStatus = strtolower((string) ($vehicle['sim_status'] ?? ''));
                if (! in_array($simStatus, ['good', 'warn', 'bad', 'empty'], true)) {
                    $simStatus = str_contains(strtolower((string) ($vehicle['sim'] ?? '')), 'tidak') ? 'bad' : 'good';
                }

                $stnkStatus = strtolower((string) ($vehicle['stnk_status'] ?? ''));
                if (! in_array($stnkStatus, ['good', 'warn', 'bad'], true)) {
                    $stnkStatus = 'good';
                }

                return [
                    'nama' => (string) ($vehicle['nama'] ?? 'Nama tidak tersedia'),
                    'jenis' => (string) ($vehicle['jenis'] ?? 'Motor'),
                    'plat' => (string) ($vehicle['plat'] ?? ''),
                    'sim' => (string) ($vehicle['sim'] ?? 'SIM A'),
                    'sim_exp' => (string) ($vehicle['sim_exp'] ?? now()->toDateString()),
                    'sim_status' => $simStatus,
                    'stnk_exp' => (string) ($vehicle['stnk_exp'] ?? now()->toDateString()),
                    'stnk_status' => $stnkStatus,
                    'foto_sim_a' => (string) ($vehicle['foto_sim_a'] ?? ''),
                    'foto_sim_c' => (string) ($vehicle['foto_sim_c'] ?? ''),
                    'foto_stnk' => (string) ($vehicle['foto_stnk'] ?? ''),
                    'updated_at' => (string) ($vehicle['updated_at'] ?? now()->format('Y-m-d H:i:s')),
                    'no' => $index + 1,
                ];
            })
            ->values()
            ->all();

        // Server-side filtering
        $fJenis = strtolower(trim($request->input('jenis', '')));
        $fStatus = strtolower(trim($request->input('status', '')));
        $fQ = strtolower(trim($request->input('q', '')));

        $statusLabelMap = [
            'good' => 'sim aktif',
            'warn' => 'peringatan',
            'bad' => 'sim tidak aktif',
            'empty' => 'belum mengisi',
        ];

        if ($fJenis || $fStatus || $fQ) {
            $vehicles = array_values(array_filter($vehicles, function ($v) use ($fJenis, $fStatus, $fQ, $statusLabelMap) {
                if ($fJenis && strtolower($v['jenis']) !== $fJenis) return false;
                if ($fStatus) {
                    if ($fStatus === 'peringatan') {
                        if ($v['sim_status'] !== 'warn' && $v['stnk_status'] !== 'warn') return false;
                    } else {
                        $vStatusLabel = $statusLabelMap[$v['sim_status']] ?? 'sim aktif';
                        if ($vStatusLabel !== $fStatus) return false;
                    }
                }
                if ($fQ) {
                    $searchText = strtolower($v['nama'] . ' ' . $v['plat']);
                    if (strpos($searchText, $fQ) === false) return false;
                }
                return true;
            }));
        }

        $collection = collect($vehicles);

        return response()->json([
            'status' => 'ok',
            'count' => count($vehicles),
            'withSim' => $collection->filter(fn ($item) => $item['sim_status'] !== 'bad')->count(),
            'withoutSim' => $collection->filter(fn ($item) => $item['sim_status'] === 'bad')->count(),
            'motorCount' => $collection->filter(fn ($v) => strtolower($v['jenis']) === 'motor')->count(),
            'mobilCount' => $collection->filter(fn ($v) => strtolower($v['jenis']) === 'mobil')->count(),
            'bothCount' => $collection->filter(fn ($v) => strtolower($v['jenis']) === 'motor & mobil')->count(),
            'warnCount' => $collection->filter(fn ($v) => $v['sim_status'] === 'warn' || $v['stnk_status'] === 'warn')->count(),
            'simSummary' => [
                'good' => $collection->filter(fn ($v) => $v['sim_status'] === 'good' || $v['sim_status'] === 'warn')
                    ->map(fn ($v) => ['nama' => $v['nama'], 'plat' => $v['plat']])->values()->all(),
                'bad' => $collection->filter(fn ($v) => $v['sim_status'] === 'bad')
                    ->map(fn ($v) => ['nama' => $v['nama'], 'plat' => $v['plat']])->values()->all(),
                'empty' => $collection->filter(fn ($v) => $v['sim_status'] === 'empty')
                    ->map(fn ($v) => ['nama' => $v['nama'], 'plat' => $v['plat']])->values()->all(),
            ],
            'data' => $vehicles,
            'lastSync' => now()->translatedFormat('d M Y, H:i'),
        ]);
    }

    /**
     * Force refresh — hapus cache dan redirect ke halaman kendaraan.
     */
    public function vehicleRefresh()
    {
        $this->clearVehicleCache();
        return redirect()->route('registrasi-kendaraan')->with('success', 'Cache dibersihkan, data terbaru sedang dimuat.');
    }

    // ==========================================
    // FORKLIFT CHECKLIST LOGIC
    // ==========================================

    private function forkliftCacheFile(): string
    {
        return storage_path('app/forklift_cache.json');
    }

    private function getForkliftCache(bool $allowStale = false): ?array
    {
        $cacheFile = $this->forkliftCacheFile();
        if (! file_exists($cacheFile)) {
            return null;
        }

        if (! $allowStale && (time() - filemtime($cacheFile) > self::CACHE_FRESH_TTL)) {
            return null;
        }

        $json = file_get_contents($cacheFile);
        $data = json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    private function isForkliftCacheFresh(): bool
    {
        $cacheFile = $this->forkliftCacheFile();
        return file_exists($cacheFile) && (time() - filemtime($cacheFile) <= self::CACHE_FRESH_TTL) && filesize($cacheFile) > 5;
    }

    private function putForkliftCache(array $data): void
    {
        file_put_contents($this->forkliftCacheFile(), json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    private function getForkliftCsvUrl(): string
    {
        return 'https://docs.google.com/spreadsheets/d/19FnuiEp-R_HYhnOD6JmgpdF1id-8Is_coEJ-_55hd3Y/export?format=csv';
    }

    private function parseForkliftCsvContent(string $csvData): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $csvData);
        rewind($stream);

        $headers = fgetcsv($stream);
        if (! $headers) {
            fclose($stream);
            return [];
        }

        // Normalize headers
        $headers = array_map(function ($h) {
            return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $h), '_'));
        }, $headers);

        // Find exactly which columns are "Kondisi..." to check for issues
        $kondisiColumns = [];
        $catatanColumn = null;
        foreach ($headers as $index => $h) {
            if (str_starts_with($h, 'kondisi_')) {
                $kondisiColumns[] = $h;
            }
            if (str_contains($h, 'catatan') || str_contains($h, 'note')) {
                $catatanColumn = $h;
            }
        }

        $masterOperatorsList = [
            "Abdurahman Soleh", "Ade Rohmat", "Ahmad Hasan", "Amar Saidin", "Asep Dedi", "Asep Mulyana",
            "Bambang Wiyono", "Catur Febriawan", "Deni Hermawan", "Dudi Rusdi", "Ego Setyadi Prakoso",
            "Eko Dwi Prasetyo", "Fadzri Aprimursid", "Iprul Zupri", "Irfan Zidny", "Isminto", "Iwan",
            "Jamal Lulail", "M. Ridwansyah", "Sobari", "Suady Iskandar", "Syamsul Bahri", "Tohid",
            "Williyanto Adi Sumantri", "Yordiansyah Hari Pangestu", "Yulianto (QC)", "Dwi Syahrudin (Forklift & Scissor Lift)",
            "Dwiyanto (Forklift & Scissor Lift)", "Mas'ud (Forklift & Scissor Lift)", "Nanang Budianto (Scissor Lift)",
            "Refa Diyatu Lukmana (Scissor Lift)", "Muhamad Maulana (Scissor Lift)", "Dion Permana (Scissor Lift)", "Warto (Scissor Lift)"
        ];
        $masterOperatorsMap = [];
        foreach ($masterOperatorsList as $masterOp) {
            $masterOperatorsMap[preg_replace('/[^a-z0-9]/i', '', strtolower($masterOp))] = $masterOp;
        }

        $aliases = [
            'samsul' => 'Syamsul Bahri',
            'samsulbahri' => 'Syamsul Bahri',
            'asep d' => 'Asep Dedi',
            'asep m' => 'Asep Mulyana',
        ];

        $records = [];
        while (($row = fgetcsv($stream)) !== false) {
            if (count($row) < count($headers)) {
                $row = array_pad($row, count($headers), '');
            }
            if (count($row) > count($headers)) {
                $row = array_slice($row, 0, count($headers));
            }

            $dataRow = array_combine($headers, $row);

            $masalahCount = 0;
            $adaRusak = false;
            $issues = [];
            foreach ($kondisiColumns as $col) {
                $val = strtolower(trim($dataRow[$col] ?? ''));
                if ($val !== '' && $val !== 'baik') {
                    $masalahCount++;
                    $cleanCol = str_replace('kondisi_', '', $col);
                    $cleanCol = ucwords(str_replace('_', ' ', $cleanCol));
                    $issues[] = $cleanCol;

                    if (str_contains($val, 'rusak')) {
                        $adaRusak = true;
                    }
                }
            }

            $timestampStr = $dataRow['timestamp'] ?? $dataRow['waktu'] ?? $dataRow['tanggal'] ?? '';
            try {
                if ($timestampStr) {
                    $safeTimestampStr = str_replace('/', '-', $timestampStr);
                    $dateObj = \Carbon\Carbon::parse($safeTimestampStr);
                    $tgl = $dateObj->format('d/m/Y');
                    $waktu = $dateObj->format('H:i');
                } else {
                    $tgl = '-';
                    $waktu = '-';
                }
            } catch (\Exception $e) {
                $tgl = $timestampStr;
                $waktu = '-';
            }

            $operator = trim($dataRow['nama_operator_forklift'] ?? $dataRow['operator'] ?? $dataRow['nama'] ?? '-');
            $rawLower = strtolower($operator);
            $opRawClean = preg_replace('/[^a-z0-9]/i', '', $rawLower);

            $matchedAlias = false;
            foreach ($aliases as $k => $v) {
                if (strpos($rawLower, $k) !== false || $opRawClean === str_replace(' ', '', $k)) {
                    $operator = $v;
                    $matchedAlias = true;
                    break;
                }
            }

            if (!$matchedAlias && isset($masterOperatorsMap[$opRawClean])) {
                $operator = $masterOperatorsMap[$opRawClean];
            }

            $shift = trim($dataRow['shift'] ?? '-');
            $unit = trim($dataRow['jenis_forklift_alat_angkut'] ?? $dataRow['unit'] ?? '-');
            $dept = trim($dataRow['departemen'] ?? $dataRow['dept'] ?? '-');

            $catatan = '';
            if ($catatanColumn && isset($dataRow[$catatanColumn])) {
                $catatan = trim($dataRow[$catatanColumn]);
            }

            $records[] = [
                'tgl' => $tgl,
                'waktu' => $waktu,
                'operator' => $operator,
                'unit' => $unit,
                'dept' => $dept,
                'shift' => $shift,
                'masalah' => $masalahCount,
                'rusak' => $adaRusak,
                'issues' => $issues,
                'catatan' => $catatan,
                'raw_timestamp' => $timestampStr,
            ];
        }
        fclose($stream);

        usort($records, function ($a, $b) {
            try {
                $timeA = strtotime(str_replace('/', '-', $a['raw_timestamp']));
                $timeB = strtotime(str_replace('/', '-', $b['raw_timestamp']));
                return $timeB <=> $timeA;
            } catch (\Exception $e) {
                return 0;
            }
        });

        return $records;
    }

    private function readForkliftDataFromGoogle(): array
    {
        $csvUrl = $this->getForkliftCsvUrl();
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(30)->withOptions(['verify' => false])->get($csvUrl);
            if ($response->successful()) {
                $csvData = trim($response->body());
                if ($csvData) {
                    return $this->parseForkliftCsvContent($csvData);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Google CSV Forklift fetch failed: ' . $e->getMessage());
        }

        return [];
    }

    private function readForkliftData(bool $allowStale = false): array
    {
        // 1) Cek cache dulu
        $cached = $this->getForkliftCache($allowStale);
        if ($cached !== null && count($cached) > 0) {
            return $cached;
        }

        // 2) Parse CSV dari Google
        $googleData = $this->readForkliftDataFromGoogle();

        // Simpan ke cache jika sukses
        if (count($googleData) > 0) {
            $this->putForkliftCache($googleData);
            return $googleData;
        }

        // Fallback ke stale cache jika Google gagal
        return $this->getForkliftCache(true) ?? [];
    }

    private function getForkliftStats(array $allRows, $filterOp = null, $filterUnit = null): array
    {
        $total = count($allRows);
        $perhatian = collect($allRows)->where('masalah', '>', 0)->count();
        
        $unitCountsArray = [];
        foreach ($allRows as $r) {
            $unitStr = str_replace('2,5 Ton', '2_COMMA_5 Ton', $r['unit'] ?? '');
            $units = explode(',', $unitStr);
            foreach ($units as $u) {
                $u = trim(str_replace('2_COMMA_5 Ton', '2,5 Ton', $u));
                if (!$u) continue;
                
                if ($filterUnit) {
                    $cleanFUnit = preg_replace('/[^a-z0-9]/i', '', strtolower($filterUnit));
                    $cleanU = preg_replace('/[^a-z0-9]/i', '', strtolower($u));
                    if (strpos($cleanU, $cleanFUnit) === false) continue;
                }
                
                if (!isset($unitCountsArray[$u])) $unitCountsArray[$u] = 0;
                $unitCountsArray[$u]++;
            }
        }
        $unitCounts = collect($unitCountsArray);
        $topUnit = $unitCounts->sortDesc()->keys()->first() ?? '-';
        $topUnitCount = $unitCounts->sortDesc()->first() ?? 0;
        
        // Daftar lengkap semua operator sesuai dropdown
        $masterOperators = [
            "Abdurahman Soleh", "Ade Rohmat", "Ahmad Hasan", "Amar Saidin", "Asep Dedi", "Asep Mulyana",
            "Bambang Wiyono", "Catur Febriawan", "Deni Hermawan", "Dudi Rusdi", "Ego Setyadi Prakoso",
            "Eko Dwi Prasetyo", "Fadzri Aprimursid", "Iprul Zupri", "Irfan Zidny", "Isminto", "Iwan",
            "Jamal Lulail", "M. Ridwansyah", "Sobari", "Suady Iskandar", "Syamsul Bahri", "Tohid",
            "Williyanto Adi Sumantri", "Yordiansyah Hari Pangestu", "Yulianto (QC)", "Dwi Syahrudin (Forklift & Scissor Lift)",
            "Dwiyanto (Forklift & Scissor Lift)", "Mas'ud (Forklift & Scissor Lift)", "Nanang Budianto (Scissor Lift)",
            "Refa Diyatu Lukmana (Scissor Lift)", "Muhamad Maulana (Scissor Lift)", "Dion Permana (Scissor Lift)", "Warto (Scissor Lift)"
        ];

        // Inisialisasi operator dengan 0
        $opArray = [];
        foreach ($masterOperators as $opName) {
            // Jika user memilih filter spesifik, abaikan nama lain
            if ($filterOp && strpos(strtolower($opName), strtolower($filterOp)) === false) {
                continue;
            }
            $opArray[$opName] = 0;
        }

        // Tambah hasil perhitungan dari data CSV dengan normalisasi
        foreach ($allRows as $r) {
            $opRaw = trim($r['operator'] ?? '');
            if (!$opRaw) continue;

            $matched = false;
            foreach ($masterOperators as $masterOp) {
                if ($masterOp === $opRaw) {
                    $opArray[$masterOp]++;
                    $matched = true;
                    break;
                }
            }

        }
        
        // Urutkan dari yang terbanyak ke terkecil
        arsort($opArray);

        $opData = [];
        $i = 0;
        foreach($opArray as $op => $count) {
            $tone = $i === 0 ? 'blue-dark' : 'blue';
            $label = $op;
            $opData[] = ['label' => $label, 'count' => $count, 'tone' => $tone];
            $i++;
        }

        // Hitung unit mana saja yang paling banyak dilaporkan rusak / perlu perhatian
        $unitIssueCounts = [];
        foreach ($allRows as $r) {
            if ($r['masalah'] > 0 || $r['rusak']) {
                $unitStr = str_replace('2,5 Ton', '2_COMMA_5 Ton', $r['unit'] ?? 'Unknown');
                $units = explode(',', $unitStr);
                foreach ($units as $u) {
                    $u = trim(str_replace('2_COMMA_5 Ton', '2,5 Ton', $u));
                    if (!$u) continue;
                    
                    if ($filterUnit) {
                        $cleanFUnit = preg_replace('/[^a-z0-9]/i', '', strtolower($filterUnit));
                        $cleanU = preg_replace('/[^a-z0-9]/i', '', strtolower($u));
                        if (strpos($cleanU, $cleanFUnit) === false) continue;
                    }
                    
                    if (!isset($unitIssueCounts[$u])) {
                        $unitIssueCounts[$u] = 0;
                    }
                    $unitIssueCounts[$u]++;
                }
            }
        }
        
        arsort($unitIssueCounts);
        $rusakData = [];
        $limit = 0;
        foreach ($unitIssueCounts as $label => $count) {
            if ($limit >= 10) break;
            $tone = $limit === 0 ? 'blue-dark' : 'blue';
            $rusakData[] = ['label' => $label, 'count' => $count, 'tone' => $tone];
            $limit++;
        }

        return [
            'total' => $total,
            'perhatian' => $perhatian,
            'topUnit' => $topUnit,
            'topUnitCount' => $topUnitCount,
            'opData' => $opData,
            'rusakData' => $rusakData
        ];
    }

    public function monitorForklift()
    {
        if (request()->boolean('refresh')) {
            $this->syncSourcesParallel(['forklift'], false);
        }
        $this->shareSyncMeta('forklift');

        $allRows = $this->readForkliftData(true);
        $stats = $this->getForkliftStats($allRows);
        
        // Ambil 5000 data terbaru untuk render awal agar tidak ada yang tenggelam
        $rows = array_slice($allRows, 0, 5000);

        return view('pages.monitor-forklift', compact('rows', 'stats'));
    }

    public function apiForklift(\Illuminate\Http\Request $request)
    {
        $allRows = $this->readForkliftData();

        // Server-side filtering
        if ($request->anyFilled(['dari', 'sampai', 'unit', 'dept', 'op', 'status', 'q'])) {
            $dariTime = $request->dari ? strtotime($request->dari . ' 00:00:00') : 0;
            $sampaiTime = $request->sampai ? strtotime($request->sampai . ' 23:59:59') : PHP_INT_MAX;
            
            $fUnit = strtolower(trim($request->unit ?? ''));
            $fDept = strtolower(trim($request->dept ?? ''));
            $fOp = strtolower(trim($request->op ?? ''));
            $fStatus = $request->status ?? 'all';
            $fQ = strtolower(trim($request->q ?? ''));

            $allRows = array_filter($allRows, function($r) use ($dariTime, $sampaiTime, $fUnit, $fDept, $fOp, $fStatus, $fQ) {
                // 1. Date Filter
                $rowTime = strtotime(str_replace('/', '-', $r['raw_timestamp']));
                if ($rowTime < $dariTime || $rowTime > $sampaiTime) return false;

                // 2. Unit Filter (Robust match)
                if ($fUnit !== '') {
                    $cleanFUnit = preg_replace('/[^a-z0-9]/i', '', strtolower($fUnit));
                    $cleanRUnit = preg_replace('/[^a-z0-9]/i', '', strtolower($r['unit']));
                    if (strpos($cleanRUnit, $cleanFUnit) === false) return false;
                }

                // 3. Dept Filter
                if ($fDept !== '' && strpos(strtolower($r['dept']), $fDept) === false) return false;

                // 4. Operator Filter
                if ($fOp !== '' && strpos(strtolower($r['operator']), $fOp) === false) return false;

                // 5. Status Filter
                if ($fStatus === 'rusak' && empty($r['rusak'])) return false;
                if ($fStatus === 'baik' && !empty($r['rusak'])) return false;

                // 6. Search Filter
                if ($fQ !== '') {
                    $rowText = strtolower(implode(' ', [
                        $r['tgl'], $r['waktu'], $r['operator'], $r['unit'], $r['dept']
                    ]));
                    if (strpos($rowText, $fQ) === false) return false;
                }

                return true;
            });
            // Re-index array after filter
            $allRows = array_values($allRows);
        }

        $fOpParam = $request->anyFilled(['op']) ? strtolower(trim($request->op)) : null;
        $fUnitParam = $request->anyFilled(['unit']) ? strtolower(trim($request->unit)) : null;
        $stats = $this->getForkliftStats($allRows, $fOpParam, $fUnitParam);
        // Tampilkan hingga 5000 baris hasil filter
        $rows = array_slice($allRows, 0, 5000);

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'stats' => $stats,
            'lastSync' => now()->translatedFormat('d M Y, H:i')
        ]);
    }

    private function permitEntryCacheFile(): string
    {
        return storage_path('app/permit_entry_cache.json');
    }

    private function getPermitEntryCache(bool $allowStale = false): ?array
    {
        $cacheFile = $this->permitEntryCacheFile();
        if (! file_exists($cacheFile)) {
            return null;
        }

        $content = json_decode((string) file_get_contents($cacheFile), true);
        if (! is_array($content) || ! isset($content['data']) || ! is_array($content['data'])) {
            return null;
        }

        if (! $allowStale && (! isset($content['expires_at']) || time() > $content['expires_at'])) {
            return null;
        }

        return $content['data'];
    }

    private function isPermitEntryCacheFresh(): bool
    {
        $cacheFile = $this->permitEntryCacheFile();
        if (! file_exists($cacheFile)) {
            return false;
        }
        $content = json_decode((string) file_get_contents($cacheFile), true);
        return is_array($content) && isset($content['expires_at']) && time() <= $content['expires_at'] && ! empty($content['data']);
    }

    private function setPermitEntryCache(array $data): void
    {
        $directory = dirname($this->permitEntryCacheFile());
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->permitEntryCacheFile(), json_encode([
            'expires_at' => time() + self::CACHE_FRESH_TTL,
            'cached_at' => now()->format('Y-m-d H:i:s'),
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES));
    }

    private function getPermitEntryCsvUrl(): string
    {
        $defaultUrl = 'https://docs.google.com/spreadsheets/d/1jjXHlsznuZhVJWJxJyh7AqLZf_xEY7sdK4TCIrukO0M/export?format=csv';
        return (string) env('PERMIT_ENTRY_CSV_URL', $defaultUrl);
    }

    private function permitEntryInputCacheFile(): string
    {
        return storage_path('app/permit_entry_sheet_cache.json');
    }

    private function getPermitEntryInputCache(bool $allowStale = false): ?array
    {
        $cacheFile = $this->permitEntryInputCacheFile();
        if (! file_exists($cacheFile)) {
            return null;
        }

        $content = json_decode((string) file_get_contents($cacheFile), true);
        if (! is_array($content) || ! isset($content['data']) || ! is_array($content['data'])) {
            return null;
        }

        if (! $allowStale && (! isset($content['expires_at']) || time() > $content['expires_at'])) {
            return null;
        }

        return $content['data'];
    }

    private function isPermitEntryInputCacheFresh(): bool
    {
        $cacheFile = $this->permitEntryInputCacheFile();
        if (! file_exists($cacheFile)) {
            return false;
        }
        $content = json_decode((string) file_get_contents($cacheFile), true);
        return is_array($content) && isset($content['expires_at']) && time() <= $content['expires_at'];
    }

    private function setPermitEntryInputCache(array $data): void
    {
        $directory = dirname($this->permitEntryInputCacheFile());
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->permitEntryInputCacheFile(), json_encode([
            'expires_at' => time() + self::CACHE_FRESH_TTL,
            'cached_at' => now()->format('Y-m-d H:i:s'),
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES));
    }

    private function getPermitEntryInputSheetId(): string
    {
        return (string) env('PERMIT_ENTRY_INPUT_SHEET_ID', '18D83jjvyQxjDOpRagBoJyzx7W4fz6kak3bZTCknfObU');
    }

    private function getPermitEntryInputCsvUrl(): string
    {
        $defaultUrl = 'https://docs.google.com/spreadsheets/d/18D83jjvyQxjDOpRagBoJyzx7W4fz6kak3bZTCknfObU/export?format=csv';
        return (string) env('PERMIT_ENTRY_INPUT_CSV_URL', $defaultUrl);
    }

    private function readPermitEntryInputFromGoogle(bool $allowStale = false): array
    {
        $cached = $this->getPermitEntryInputCache($allowStale);
        if ($cached !== null) {
            return $cached;
        }

        $csvUrl = $this->getPermitEntryInputCsvUrl();
        if (empty($csvUrl)) {
            return [];
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(25)->withOptions(['verify' => false])->get($csvUrl);
            if ($response->successful()) {
                $csvData = trim($response->body());
                if ($csvData !== '') {
                    $records = $this->parsePermitEntryCsvContent($csvData, true);
                    $this->setPermitEntryInputCache($records);
                    return $records;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Google CSV Permit Entry Input fetch failed: ' . $e->getMessage());
        }

        return $this->getPermitEntryInputCache(true) ?? [];
    }

    private function readPermitDataFromGoogle(bool $allowStale = false): array
    {
        $cached = $this->getPermitEntryCache($allowStale);
        if ($cached !== null && count($cached) > 0) {
            return $cached;
        }

        $csvUrl = $this->getPermitEntryCsvUrl();
        if (empty($csvUrl)) {
            return [];
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(30)->withOptions(['verify' => false])->get($csvUrl);
            if ($response->successful()) {
                $csvData = trim($response->body());
                if ($csvData) {
                    $records = $this->parsePermitEntryCsvContent($csvData);
                    if (count($records) > 0) {
                        $this->setPermitEntryCache($records);
                    }
                    return $records;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Google CSV Permit Entry fetch failed: ' . $e->getMessage());
        }

        return $this->getPermitEntryCache(true) ?? [];
    }

    private function parsePermitEntryCsvContent(string $csvData, bool $tagAsForm = false): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $csvData);
        rewind($stream);

        $headers = fgetcsv($stream);
        if (! $headers) {
            fclose($stream);
            return [];
        }

                    // Normalize headers (lowercase, replace spaces with _)
                    $headers = array_map(function ($h) {
                        return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $h), '_'));
                    }, $headers);

                    $records = [];
                    while (($row = fgetcsv($stream)) !== false) {
                        $rawColId = trim((string) ($row[6] ?? ''));
                        if (count($row) < count($headers)) {
                            $row = array_pad($row, count($headers), '');
                        }
                        if (count($row) > count($headers)) {
                            $row = array_slice($row, 0, count($headers));
                        }

                        $dataRow = array_combine($headers, $row);
                        
                        // Parse relevant columns using fallback names based on user's actual sheet
                        $tanggal = $dataRow['tanggal_kunjungan'] ?? $dataRow['tanggal'] ?? '';
                        $nama = $dataRow['nama'] ?? '';
                        $instansi = $dataRow['asal_instansi'] ?? $dataRow['instansi'] ?? '-';
                        
                        // Ekstrak nama PT/CV dari kolom Nama jika Asal Instansi kosong/strip
                        if (empty(trim($instansi)) || trim($instansi) === '-') {
                            if (strpos($nama, '/') !== false) {
                                $parts = explode('/', $nama, 2);
                                $nama = trim($parts[0]);
                                $instansi = trim($parts[1]);
                            }
                        }
                        $jam_masuk = $dataRow['waktu_kedatangan'] ?? $dataRow['jam_masuk'] ?? '';
                        $jam_keluar = $dataRow['waktu_keluar'] ?? $dataRow['jam_keluar'] ?? '';
                        
                        // Advanced time parsing to handle extreme typos (e.g. 09:3u -> 09:30)
                        $formatTime = function($timeStr) {
                            $t = strtolower(trim($timeStr));
                            $t = str_replace(['wib', 'wita', 'wit', 'am', 'pm'], '', $t);
                            $t = str_replace(['.', ',', ';', '-', ' '], ':', $t);
                            $t = preg_replace('/:+/', ':', $t);
                            
                            $parts = explode(':', $t);
                            if (count($parts) >= 2) {
                                $h = preg_replace('/[^0-9]/', '', $parts[0]);
                                $m = preg_replace('/[^0-9]/', '', $parts[1]);
                                if ($h === '') return '';
                                if (strlen($m) === 1) $m .= '0';
                                if ($m === '') $m = '00';
                                return str_pad($h, 2, '0', STR_PAD_LEFT) . ':' . str_pad($m, 2, '0', STR_PAD_LEFT);
                            } else {
                                $clean = preg_replace('/[^0-9]/', '', $t);
                                if (strlen($clean) === 3) {
                                    // if '930' -> 09:30, if '093' -> wait, '093' means 09:30?
                                    // For 3 digits, we usually assume HMM (e.g. 930 -> 09:30)
                                    // If it's 093, they probably meant 09:30
                                    $h = substr($clean, 0, 1) == '0' ? '09' : '0' . substr($clean, 0, 1);
                                    $m = substr($clean, 1, 2);
                                    if (substr($clean, 0, 1) == '0' && substr($clean, 1, 1) != '0') {
                                        // 093 -> H=09, M=30
                                        $h = '0' . substr($clean, 1, 1);
                                        $m = substr($clean, 2, 1) . '0';
                                    }
                                    return $h . ':' . $m;
                                } elseif (strlen($clean) >= 4) {
                                    return substr($clean, 0, 2) . ':' . substr($clean, 2, 2);
                                }
                                return '';
                            }
                        };

                        $jam_masuk = $formatTime($jam_masuk);
                        $jam_keluar = $formatTime($jam_keluar);

                        // Calculate total hours and duration if both times are present
                        $durationInfo = $this->calculatePermitDuration($jam_masuk, $jam_keluar);
                        $total_jam = $durationInfo['total_jam'];
                        $durasi = $durationInfo['durasi'];

                        $rawDurasi = trim((string) ($dataRow['total_durasi'] ?? ($dataRow['durasi'] ?? '')));
                        if ($durasi === '-' && $rawDurasi !== '' && $rawDurasi !== '-') {
                            $durasi = $rawDurasi;
                        }

                        if (!empty($nama) && !empty($tanggal)) {
                            // Extract date part only if timestamp
                            if (str_contains($tanggal, ' ')) {
                                $tanggal = explode(' ', $tanggal)[0];
                            }
                            $tanggalParts = explode('/', $tanggal);
                            if (count($tanggalParts) === 3 && strlen($tanggalParts[2]) === 4) {
                                $p0 = (int) $tanggalParts[0];
                                $p1 = (int) $tanggalParts[1];
                                $p2 = (int) $tanggalParts[2];
                                if ($p0 > 12 || ($tagAsForm && $p1 <= 12)) {
                                    // DD/MM/YYYY
                                    $tanggal = sprintf('%04d-%02d-%02d', $p2, $p1, $p0);
                                } else {
                                    // MM/DD/YYYY (Google Forms default)
                                    $tanggal = sprintf('%04d-%02d-%02d', $p2, $p0, $p1);
                                }
                            } else {
                                $tanggal = str_replace('/', '-', $tanggal);
                            }

                            $item = [
                                'tanggal' => $tanggal,
                                'nama' => $nama,
                                'instansi' => $instansi ?: '-',
                                'jam_masuk' => $jam_masuk ?: '-',
                                'jam_keluar' => $jam_keluar ?: '-',
                                'total_jam' => $total_jam,
                                'durasi' => $durasi,
                            ];

                            if ($tagAsForm) {
                                $rowId = trim((string) ($dataRow['id'] ?? ''));
                                if ($rowId === '') {
                                    $rowId = $rawColId;
                                }
                                if ($rowId === '') {
                                    $rowId = 'sheet_' . md5($tanggal . '|' . strtolower($nama) . '|' . ($jam_masuk ?: '-') . '|' . ($jam_keluar ?: '-'));
                                }
                                $item['id'] = $rowId;
                                $item['_source'] = 'form';
                                $item['_delete_key'] = $rowId;
                            }

                            $records[] = $item;
                        }
                    }
                    fclose($stream);

                    // Sort descending (newest first) to ensure we get the latest data
                    usort($records, function ($a, $b) {
                        $dateA = $a['tanggal'] . ' ' . ($a['jam_masuk'] !== '-' ? $a['jam_masuk'] : '00:00');
                        $dateB = $b['tanggal'] . ' ' . ($b['jam_masuk'] !== '-' ? $b['jam_masuk'] : '00:00');
                        return $dateB <=> $dateA;
                    });

                    // Limit to 5000 records to prevent frontend lag
                    return array_slice($records, 0, 5000);
    }

    /**
     * Hitung total_jam dan label durasi dari jam_masuk & jam_keluar.
     */
    private function calculatePermitDuration(string $jamMasuk, string $jamKeluar): array
    {
        if (empty($jamMasuk) || empty($jamKeluar) || ! str_contains($jamMasuk, ':') || ! str_contains($jamKeluar, ':')) {
            return ['total_jam' => 0, 'durasi' => '-'];
        }

        try {
            $tMasuk = strtotime($jamMasuk);
            $tKeluar = strtotime($jamKeluar);
            if ($tMasuk && $tKeluar) {
                $diff = $tKeluar - $tMasuk;
                if ($diff < 0) {
                    $diff += 86400;
                }
                $totalMenit = (int) round($diff / 60);
                $totalJam = round($diff / 3600, 1);

                if ($totalMenit < 60) {
                    $durasi = $totalMenit . ' Menit';
                } else {
                    $h = floor($totalMenit / 60);
                    $m = $totalMenit % 60;
                    $durasi = $m > 0 ? "{$h} Jam {$m} Menit" : "{$h} Jam";
                }

                return ['total_jam' => $totalJam, 'durasi' => $durasi];
            }
        } catch (\Throwable $e) {
            // Fall through to default
        }

        return ['total_jam' => 0, 'durasi' => '-'];
    }

    private function permitEntryInputsFile(): string
    {
        return storage_path('app/permit_entry_inputs.json');
    }

    private function readPermitEntryInputs(): array
    {
        $file = $this->permitEntryInputsFile();
        if (! file_exists($file)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function deleteManualInputById(string $file, string $id): bool
    {
        if (! file_exists($file)) {
            return false;
        }

        $decoded = json_decode((string) file_get_contents($file), true);
        if (! is_array($decoded)) {
            return false;
        }

        $filtered = [];
        $deleted = false;
        foreach (array_values($decoded) as $idx => $item) {
            $itemKey = (string) ($item['id'] ?? ('idx_' . $idx));
            if ($itemKey === $id && ! $deleted) {
                $deleted = true;
                continue;
            }
            $filtered[] = $item;
        }

        if ($deleted) {
            file_put_contents($file, json_encode($filtered, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        return $deleted;
    }

    private function postToAppsScriptJson(string $appsScriptUrl, array $payload, array $acceptedStatuses, string $logLabel, int $timeoutSeconds = 20): ?array
    {
        if ($appsScriptUrl === '') {
            return null;
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout($timeoutSeconds)
                ->withOptions(['verify' => false, 'allow_redirects' => true])
                ->post($appsScriptUrl, $payload);

            if ($response->successful()) {
                $json = $response->json();
                if (is_array($json) && in_array($json['status'] ?? '', $acceptedStatuses, true)) {
                    return $json;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning($logLabel . ' failed: ' . $e->getMessage());
        }

        return null;
    }

    private function postToAppsScript(string $appsScriptUrl, array $payload, array $acceptedStatuses, string $logLabel, int $timeoutSeconds = 12): bool
    {
        return $this->postToAppsScriptJson($appsScriptUrl, $payload, $acceptedStatuses, $logLabel, $timeoutSeconds) !== null;
    }

    private function getPermitEntryAppsScriptUrl(): string
    {
        $defaultUrl = 'https://script.google.com/macros/s/AKfycbyLc0TdUnsZ_0Pg9z96uaMNmlZ9Z8kOPxLdG-MaXr75D4F1HWA0gyNgoy9Soc2P28OD/exec';
        $url = trim((string) env('PERMIT_ENTRY_APPS_SCRIPT_URL', ''));
        return $url !== '' ? $url : $defaultUrl;
    }

    private function syncPermitEntryRowToGoogleSheet(array $row): bool
    {
        $sent = $this->postToAppsScript($this->getPermitEntryAppsScriptUrl(), [
            'action' => 'append',
            'id' => $row['id'] ?? '',
            'tanggal' => $row['tanggal'] ?? '',
            'nama' => $row['nama'] ?? '',
            'instansi' => $row['instansi'] ?? '-',
            'jam_masuk' => $row['jam_masuk'] ?? '-',
            'jam_keluar' => $row['jam_keluar'] ?? '-',
            'durasi' => $row['durasi'] ?? '-',
        ], ['ok'], 'Apps Script PTE append');
        if ($sent) {
            return true;
        }

        // Fallback via Google Service Account API (jika sheet di-share Editor ke service account)
        $sheetId = $this->getPermitEntryInputSheetId();
        $credFile = (string) config('google.service.file');
        if ($sheetId !== '' && config('google.service.enable') && $credFile !== '' && file_exists($credFile)) {
            try {
                $spreadsheet = \Revolution\Google\Sheets\Facades\Sheets::spreadsheet($sheetId);
                $sheetsList = $spreadsheet->sheetList();
                $sheetName = ! empty($sheetsList) ? reset($sheetsList) : 'Sheet1';
                $existing = $spreadsheet->sheet($sheetName)->get()->toArray();

                $targetRow = max(2, count($existing) + 1);
                for ($i = 1; $i < count($existing); $i++) {
                    $colA = trim((string) ($existing[$i][0] ?? ''));
                    $colB = trim((string) ($existing[$i][1] ?? ''));
                    if ($colA === '' && $colB === '') {
                        $targetRow = $i + 1;
                        break;
                    }
                }

                $spreadsheet->sheet($sheetName)
                    ->range('A' . $targetRow . ':G' . $targetRow)
                    ->update([[
                        $row['tanggal'] ?? '',
                        $row['nama'] ?? '',
                        $row['instansi'] ?? '-',
                        $row['jam_masuk'] ?? '-',
                        $row['jam_keluar'] ?? '-',
                        $row['durasi'] ?? '-',
                        $row['id'] ?? '',
                    ]]);

                return true;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::info('Google Service Account PTE write skipped: ' . $e->getMessage());
            }
        }

        return false;
    }

    private function deletePermitEntryRowFromGoogleSheet(string $id, ?array $rowContext = null): bool
    {
        $deleted = $this->postToAppsScript($this->getPermitEntryAppsScriptUrl(), [
            'action' => 'delete',
            'id' => $id,
            'tanggal' => $rowContext['tanggal'] ?? '',
            'nama' => $rowContext['nama'] ?? '',
            'jam_masuk' => $rowContext['jam_masuk'] ?? '',
        ], ['ok', 'deleted', 'not_found'], 'Apps Script PTE delete');
        if ($deleted) {
            return true;
        }

        $sheetId = $this->getPermitEntryInputSheetId();
        $credFile = (string) config('google.service.file');
        if ($sheetId !== '' && config('google.service.enable') && $credFile !== '' && file_exists($credFile)) {
            try {
                $spreadsheet = \Revolution\Google\Sheets\Facades\Sheets::spreadsheet($sheetId);
                $sheetsList = $spreadsheet->sheetList();
                $sheetName = ! empty($sheetsList) ? reset($sheetsList) : 'Sheet1';
                $rows = $spreadsheet->sheet($sheetName)->get()->toArray();

                for ($i = 1; $i < count($rows); $i++) {
                    $rowId = trim((string) ($rows[$i][6] ?? ''));
                    $matchById = $rowId !== '' && $rowId === $id;
                    $matchByContent = $rowContext !== null
                        && trim((string) ($rows[$i][1] ?? '')) === trim((string) ($rowContext['nama'] ?? ''))
                        && trim((string) ($rows[$i][3] ?? '')) === trim((string) ($rowContext['jam_masuk'] ?? ''));

                    if ($matchById || $matchByContent) {
                        $rowNum = $i + 1;
                        $spreadsheet->sheet($sheetName)->range('A' . $rowNum . ':G' . $rowNum)->update([['', '', '', '', '', '', '']]);
                        return true;
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::info('Google Service Account PTE delete skipped: ' . $e->getMessage());
            }
        }

        return false;
    }

    private function getMergedPermitEntryData(bool $allowStale = true): array
    {
        $legacyData = $this->readPermitDataFromGoogle($allowStale);
        $sheetInputs = $this->readPermitEntryInputFromGoogle($allowStale);

        $formRows = [];
        $seenKeys = [];

        foreach ($sheetInputs as $item) {
            $idKey = (string) ($item['id'] ?? '');
            $fallbackKey = ($item['tanggal'] ?? '') . '|' . strtolower(trim((string) ($item['nama'] ?? ''))) . '|' . ($item['jam_masuk'] ?? '-');
            if ($idKey !== '') {
                $seenKeys[$idKey] = true;
            }
            $seenKeys[$fallbackKey] = true;
            $formRows[] = $item;
        }

        foreach (array_values($this->readPermitEntryInputs()) as $idx => $item) {
            $idKey = (string) ($item['id'] ?? ('idx_' . $idx));
            $fallbackKey = ($item['tanggal'] ?? '') . '|' . strtolower(trim((string) ($item['nama'] ?? ''))) . '|' . ($item['jam_masuk'] ?? '-');
            if (isset($seenKeys[$idKey]) || isset($seenKeys[$fallbackKey])) {
                continue;
            }
            $item['_source'] = 'form';
            $item['_delete_key'] = $idKey;
            $formRows[] = $item;
        }

        $merged = array_merge($formRows, $legacyData);

        usort($merged, function ($a, $b) {
            $dateA = ($a['tanggal'] ?? '') . ' ' . (($a['jam_masuk'] ?? '-') !== '-' ? $a['jam_masuk'] : '00:00');
            $dateB = ($b['tanggal'] ?? '') . ' ' . (($b['jam_masuk'] ?? '-') !== '-' ? $b['jam_masuk'] : '00:00');
            return $dateB <=> $dateA;
        });

        return array_slice($merged, 0, 5000);
    }

    public function permitEntryForm()
    {
        return view('permit-entry-form');
    }

    public function permitEntryStore(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nama' => ['required', 'string', 'max:255'],
            'instansi' => ['required', 'string', 'max:255'],
            'jam_masuk' => ['required', 'string', 'max:10'],
            'jam_keluar' => ['nullable', 'string', 'max:10'],
        ]);

        $jamMasuk = trim((string) $validated['jam_masuk']);
        $jamKeluar = trim((string) ($validated['jam_keluar'] ?? ''));
        $durationInfo = $this->calculatePermitDuration($jamMasuk, $jamKeluar);

        $row = [
            'id' => str_replace('.', '', uniqid('pte_', true)),
            'tanggal' => trim((string) $validated['tanggal']),
            'nama' => trim((string) $validated['nama']),
            'instansi' => trim((string) $validated['instansi']) ?: '-',
            'jam_masuk' => $jamMasuk ?: '-',
            'jam_keluar' => $jamKeluar ?: '-',
            'total_jam' => $durationInfo['total_jam'],
            'durasi' => $durationInfo['durasi'],
        ];

        $file = $this->permitEntryInputsFile();
        $dir = dirname($file);
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $inputs = $this->readPermitEntryInputs();
        array_unshift($inputs, $row);
        file_put_contents($file, json_encode($inputs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $sheetSynced = $this->syncPermitEntryRowToGoogleSheet($row);
        if ($sheetSynced) {
            $cachedSheet = $this->getPermitEntryInputCache(true) ?? [];
            $rowWithMeta = $row;
            $rowWithMeta['_source'] = 'form';
            $rowWithMeta['_delete_key'] = $row['id'];
            array_unshift($cachedSheet, $rowWithMeta);
            $this->setPermitEntryInputCache($cachedSheet);
        }

        $msg = $sheetSynced
            ? 'Data Permit to Entry berhasil disimpan & langsung masuk ke Google Sheet!'
            : 'Data tersimpan di Dashboard! (Agar otomatis tertulis ke Google Sheet, share akses Editor atau pasang Apps Script terlebih dahulu).';

        return redirect()->route('permit-entry.form')->with('success', $msg);
    }

    public function permitEntryDelete(string $id)
    {
        $rowContext = null;
        foreach ($this->readPermitEntryInputs() as $item) {
            if ((string) ($item['id'] ?? '') === $id) {
                $rowContext = $item;
                break;
            }
        }
        if ($rowContext === null) {
            foreach ($this->getPermitEntryInputCache(true) ?? [] as $item) {
                if ((string) ($item['id'] ?? '') === $id || (string) ($item['_delete_key'] ?? '') === $id) {
                    $rowContext = $item;
                    break;
                }
            }
        }

        $this->deleteManualInputById($this->permitEntryInputsFile(), $id);

        $cachedSheet = $this->getPermitEntryInputCache(true);
        if (is_array($cachedSheet)) {
            $filteredSheet = array_values(array_filter($cachedSheet, fn ($item) => (string) ($item['id'] ?? '') !== $id && (string) ($item['_delete_key'] ?? '') !== $id));
            $this->setPermitEntryInputCache($filteredSheet);
        }

        $this->deletePermitEntryRowFromGoogleSheet($id, $rowContext);

        return redirect(route('permit-entry') . '#h-riwayat')->with('success', 'Data Permit to Entry berhasil dihapus.');
    }

    public function permitEntry(Request $request)
    {
        if ($request->boolean('refresh')) {
            $this->syncSourcesParallel(['permit_entry', 'permit_entry_input'], false);
        }
        $this->shareSyncMeta('pte');

        $realData = $this->getMergedPermitEntryData(true);
        
        $isDummy = false;
        if (count($realData) > 0) {
            $data = $realData;
        } else {
            // Dummy Data Fallback (if env not set or fetch fails)
            $isDummy = true;
            $data = [
                ['tanggal' => '2026-10-09', 'nama' => 'Budi Santoso', 'instansi' => 'PT Maju Jaya', 'jam_masuk' => '08:00', 'jam_keluar' => '10:00', 'total_jam' => 2, 'durasi' => '2 Jam'],
                ['tanggal' => '2026-10-09', 'nama' => 'Siti Aminah', 'instansi' => 'CV Sejahtera', 'jam_masuk' => '09:15', 'jam_keluar' => '12:15', 'total_jam' => 3, 'durasi' => '3 Jam'],
                ['tanggal' => '2026-10-09', 'nama' => 'Agus Setiawan', 'instansi' => 'PT Maju Jaya', 'jam_masuk' => '10:30', 'jam_keluar' => '11:30', 'total_jam' => 1, 'durasi' => '1 Jam'],
                ['tanggal' => '2026-10-08', 'nama' => 'Wahyu Hidayat', 'instansi' => 'PT Karya Bersama', 'jam_masuk' => '13:00', 'jam_keluar' => '17:00', 'total_jam' => 4, 'durasi' => '4 Jam'],
                ['tanggal' => '2026-10-08', 'nama' => 'Rina Kartika', 'instansi' => 'CV Sejahtera', 'jam_masuk' => '08:30', 'jam_keluar' => '11:00', 'total_jam' => 2.5, 'durasi' => '2 Jam 30 Menit'],
                ['tanggal' => '2026-10-08', 'nama' => 'Hendra Pratama', 'instansi' => 'PT Bangun Persada', 'jam_masuk' => '09:00', 'jam_keluar' => '15:00', 'total_jam' => 6, 'durasi' => '6 Jam'],
                ['tanggal' => '2026-10-07', 'nama' => 'Budi Santoso', 'instansi' => 'PT Maju Jaya', 'jam_masuk' => '09:00', 'jam_keluar' => '12:00', 'total_jam' => 3, 'durasi' => '3 Jam'],
                ['tanggal' => '2026-10-07', 'nama' => 'Dwi Purnomo', 'instansi' => 'PT Sentosa Abadi', 'jam_masuk' => '08:00', 'jam_keluar' => '16:00', 'total_jam' => 8, 'durasi' => '8 Jam'],
                ['tanggal' => '2026-10-06', 'nama' => 'Eko Prasetyo', 'instansi' => 'PT Karya Bersama', 'jam_masuk' => '14:00', 'jam_keluar' => '15:30', 'total_jam' => 1.5, 'durasi' => '1 Jam 30 Menit'],
                ['tanggal' => '2026-10-06', 'nama' => 'Joko Widodo', 'instansi' => 'CV Mitra Sejati', 'jam_masuk' => '10:00', 'jam_keluar' => '12:00', 'total_jam' => 2, 'durasi' => '2 Jam'],
                ['tanggal' => '2026-10-05', 'nama' => 'Ahmad Jais', 'instansi' => 'PT Bangun Persada', 'jam_masuk' => '08:00', 'jam_keluar' => '17:00', 'total_jam' => 9, 'durasi' => '9 Jam'],
                ['tanggal' => '2026-10-05', 'nama' => 'Fajar Nugroho', 'instansi' => 'CV Mitra Sejati', 'jam_masuk' => '09:00', 'jam_keluar' => '11:00', 'total_jam' => 2, 'durasi' => '2 Jam'],
            ];
        }

        return view('pages.permit-entry', ['dummyData' => $data, 'isDummy' => $isDummy]);
    }

    /**
     * Cache key & TTL untuk data Permit to Work dari Google Spreadsheet
     */
    private function permitWorkCacheFile(): string
    {
        return storage_path('app/permit_work_cache.json');
    }

    private function getPermitWorkCache(bool $allowStale = false): ?array
    {
        $cacheFile = $this->permitWorkCacheFile();
        if (! file_exists($cacheFile)) {
            return null;
        }

        $content = json_decode((string) file_get_contents($cacheFile), true);
        if (! is_array($content) || ! isset($content['data']) || ! is_array($content['data'])) {
            return null;
        }

        if (! $allowStale && (! isset($content['expires_at']) || time() > $content['expires_at'])) {
            return null;
        }

        return $content['data'];
    }

    private function isPermitWorkCacheFresh(): bool
    {
        $cacheFile = $this->permitWorkCacheFile();
        if (! file_exists($cacheFile)) {
            return false;
        }
        $content = json_decode((string) file_get_contents($cacheFile), true);
        return is_array($content) && isset($content['expires_at']) && time() <= $content['expires_at'] && ! empty($content['data']);
    }

    private function setPermitWorkCache(array $data): void
    {
        $directory = dirname($this->permitWorkCacheFile());
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->permitWorkCacheFile(), json_encode([
            'expires_at' => time() + self::CACHE_FRESH_TTL,
            'cached_at' => now()->format('Y-m-d H:i:s'),
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES));
    }

    private function getPermitWorkCsvUrl(): string
    {
        $defaultUrl = 'https://docs.google.com/spreadsheets/d/100QGd4V6baMY9ZZGwLYDlTIm3U9RC3MN9GvmHhBl_Dc/export?format=csv';
        return (string) env('PERMIT_WORK_CSV_URL', $defaultUrl);
    }

    private function permitWorkInputCacheFile(): string
    {
        return storage_path('app/permit_work_sheet_cache.json');
    }

    private function getPermitWorkInputCache(bool $allowStale = false): ?array
    {
        $cacheFile = $this->permitWorkInputCacheFile();
        if (! file_exists($cacheFile)) {
            return null;
        }

        $content = json_decode((string) file_get_contents($cacheFile), true);
        if (! is_array($content) || ! isset($content['data']) || ! is_array($content['data'])) {
            return null;
        }

        if (! $allowStale && (! isset($content['expires_at']) || time() > $content['expires_at'])) {
            return null;
        }

        return $content['data'];
    }

    private function isPermitWorkInputCacheFresh(): bool
    {
        $cacheFile = $this->permitWorkInputCacheFile();
        if (! file_exists($cacheFile)) {
            return false;
        }
        $content = json_decode((string) file_get_contents($cacheFile), true);
        return is_array($content) && isset($content['expires_at']) && time() <= $content['expires_at'] && ! empty($content['data']);
    }

    private function setPermitWorkInputCache(array $data): void
    {
        $directory = dirname($this->permitWorkInputCacheFile());
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->permitWorkInputCacheFile(), json_encode([
            'expires_at' => time() + self::CACHE_FRESH_TTL,
            'cached_at' => now()->format('Y-m-d H:i:s'),
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES));
    }

    private function getPermitWorkInputSheetId(): string
    {
        $id = trim((string) env('PERMIT_WORK_INPUT_SHEET_ID', ''));
        return $id !== '' ? $id : '1ct1KLVYjl_LnpnEkZjXvrnsE1u2jwqr-KNlEDewWizE';
    }

    private function getPermitWorkInputCsvUrl(): string
    {
        $defaultUrl = 'https://docs.google.com/spreadsheets/d/1ct1KLVYjl_LnpnEkZjXvrnsE1u2jwqr-KNlEDewWizE/export?format=csv';
        $url = trim((string) env('PERMIT_WORK_INPUT_CSV_URL', ''));
        return $url !== '' ? $url : $defaultUrl;
    }

    private function getPermitWorkAppsScriptUrl(): string
    {
        $defaultUrl = 'https://script.google.com/macros/s/AKfycbwuoCsid7zAbEhgmvCOcTosiLOXhurcsmlNDmX6hYUDqE5Zcu_4iOSOtiMmcxsMwiud/exec';
        $url = trim((string) env('PERMIT_WORK_APPS_SCRIPT_URL', ''));
        return $url !== '' ? $url : $defaultUrl;
    }

    /**
     * Parse raw CSV data into structured Permit to Work records
     */
    private function parsePermitWorkCsvContent(string $csvData, bool $tagAsForm = false): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $csvData);
        rewind($stream);
        $headers = fgetcsv($stream);
        if (! $headers) {
            fclose($stream);
            return [];
        }

        $normHeaders = array_map(function ($h) {
            return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $h), '_'));
        }, $headers);

        $colIdIdx = (isset($normHeaders[8]) && $normHeaders[8] === 'foto_jsa') ? 9 : 8;

        $records = [];
        while (($row = fgetcsv($stream)) !== false) {
            $rawColId = $tagAsForm ? trim((string) ($row[$colIdIdx] ?? '')) : '';
            if (count($row) < count($normHeaders)) {
                $row = array_pad($row, count($normHeaders), '');
            }
            $dataRow = array_combine($normHeaders, array_slice($row, 0, count($normHeaders)));

            // 1. Nama Pemohon
            $nama = trim($dataRow['nama_lengkap_anda'] ?? ($dataRow['nama_pemohon'] ?? ($dataRow['nama'] ?? ($dataRow['pemohon'] ?? ($dataRow['name'] ?? '')))));
            if (empty($nama)) {
                continue;
            }

            // 2. Tanggal Pelaksanaan
            $rawTgl = trim($dataRow['tanggal_pelaksanaan_aktivitas'] ?? ($dataRow['tanggal'] ?? ($dataRow['tanggal_pekerjaan'] ?? ($dataRow['start_time'] ?? ($dataRow['completion_time'] ?? '')))));
            $formattedDate = '';
            if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{2,4})/', $rawTgl, $m)) {
                $p0 = (int) $m[1];
                $p1 = (int) $m[2];
                $year = (int) $m[3];
                if ($year < 100) $year += 2000;
                if ($p0 > 12 || ($tagAsForm && $p1 <= 12)) {
                    $formattedDate = sprintf('%04d-%02d-%02d', $year, $p1, $p0);
                } else {
                    $formattedDate = sprintf('%04d-%02d-%02d', $year, $p0, $p1);
                }
            } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $rawTgl, $m)) {
                $formattedDate = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
            }
            if (empty($formattedDate)) {
                $formattedDate = date('Y-m-d');
            }

            // 3. Instansi / Perusahaan
            $instansi = trim($dataRow['nama_perusahaan'] ?? ($dataRow['nama_instansi'] ?? ($dataRow['instansi'] ?? ($dataRow['perusahaan'] ?? ($dataRow['asal_instansi'] ?? ($dataRow['departemen_yang_melaksanakan_aktivitas_kerja_ini'] ?? '-'))))));
            if (empty($instansi)) {
                $instansi = '-';
            }

            // 4. Sebagai (Karyawan vs Kontraktor)
            $sebagaiRaw = trim($dataRow['saya_membuat_ptw_sebagai'] ?? ($dataRow['membuat_ptw_sebagai'] ?? ($dataRow['sebagai'] ?? ($dataRow['status'] ?? ''))));
            $sebagai = 'Kontraktor';
            if (stripos($sebagaiRaw, 'karyawan') !== false || stripos($sebagaiRaw, 'pci') !== false || stripos($instansi, 'pci') !== false || stripos($instansi, 'prysmian') !== false) {
                $sebagai = 'Karyawan';
            }

            // 5. Jenis Pekerjaan
            $izinRaw = trim($dataRow['izin_yang_dibutuhkan'] ?? ($dataRow['jenis_pekerjaan'] ?? ($dataRow['kategori'] ?? ($dataRow['tipe_pekerjaan'] ?? ''))));
            $pekerjaan = 'General Safety';
            if (stripos($izinRaw, 'height') !== false || stripos($izinRaw, 'ketinggian') !== false || stripos($izinRaw, 'scaffolding') !== false) {
                $pekerjaan = 'Working at Height';
            } elseif (stripos($izinRaw, 'hot') !== false || stripos($izinRaw, 'pengelasan') !== false || stripos($izinRaw, 'gerinda') !== false || stripos($izinRaw, 'kebakaran') !== false) {
                $pekerjaan = 'Hot Work';
            } elseif (stripos($izinRaw, 'confined') !== false || stripos($izinRaw, 'ruang terbatas') !== false) {
                $pekerjaan = 'Confined Space';
            } elseif (stripos($izinRaw, 'chamber') !== false) {
                $pekerjaan = 'Flammable Chamber Test';
            } elseif (stripos($izinRaw, 'alone') !== false) {
                $pekerjaan = 'Working Alone';
            }

            // 6. Deskripsi, Lokasi, Waktu, Jumlah Pekerja
            $deskripsi = trim($dataRow['deskripsi_pekerjaan'] ?? ($dataRow['deskripsi'] ?? ''));
            $area = trim($dataRow['area_lokasi_pekerjaan'] ?? ($dataRow['area'] ?? ($dataRow['lokasi'] ?? '')));
            $areaSpesifik = trim($dataRow['lokasi_area_spesifik_contoh_mesin_ar1_warehouse_faraday_loading_bay_logistik_dsb'] ?? ($dataRow['area_spesifik'] ?? ($dataRow['lokasi_spesifik'] ?? '')));
            $lokasiParts = array_filter([trim($area, '; '), trim($areaSpesifik, '; ')]);
            $lokasi = implode(' - ', $lokasiParts);
            $waktu = trim($dataRow['waktu_pelaksanaan_aktivitas_contoh_08_00'] ?? ($dataRow['waktu'] ?? ''));
            $jumlahPekerja = trim($dataRow['berapa_orang_pekerja_yang_akan_terlibat'] ?? ($dataRow['jumlah_yang_bekerja'] ?? ($dataRow['jumlah_pekerja'] ?? '')));
            $fotoJsa = trim((string) ($dataRow['foto_jsa'] ?? ''));

            $rowId = $tagAsForm
                ? ($rawColId !== '' ? $rawColId : trim((string) ($dataRow['column_1'] ?? ($dataRow['id'] ?? ''))))
                : trim((string) ($dataRow['id'] ?? (string) (count($records) + 1)));

            if ($tagAsForm && $rowId === '') {
                $rowId = 'ptw_sheet_' . md5($formattedDate . '|' . strtolower($nama) . '|' . strtolower($pekerjaan) . '|' . strtolower($deskripsi));
            }

            $item = [
                'id' => $rowId,
                'tanggal' => $formattedDate,
                'nama' => $nama,
                'instansi' => $instansi,
                'sebagai' => $sebagai,
                'jenis_pekerjaan' => $pekerjaan,
                'deskripsi' => $deskripsi,
                'lokasi' => $lokasi,
                'waktu' => $waktu,
                'jumlah_pekerja' => $jumlahPekerja,
                'foto_jsa' => $fotoJsa,
                'status' => 'Aktif',
            ];

            if ($tagAsForm) {
                $item['_source'] = 'form';
                $item['_delete_key'] = $rowId;
            }

            $records[] = $item;
        }
        fclose($stream);

        // Sort descending: data terbaru di posisi teratas
        usort($records, function ($a, $b) {
            if ($a['tanggal'] === $b['tanggal']) {
                return (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0);
            }
            return strcmp($b['tanggal'], $a['tanggal']);
        });

        return $records;
    }

    private function readPermitWorkInputFromGoogle(bool $allowStale = false): array
    {
        $cached = $this->getPermitWorkInputCache($allowStale);
        if ($cached !== null) {
            return $cached;
        }

        $csvUrl = $this->getPermitWorkInputCsvUrl();
        if (empty($csvUrl)) {
            return [];
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(25)->withOptions(['verify' => false])->get($csvUrl);
            if ($response->successful()) {
                $csvData = trim($response->body());
                if ($csvData !== '') {
                    $records = $this->parsePermitWorkCsvContent($csvData, true);
                    $this->setPermitWorkInputCache($records);
                    return $records;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Google CSV Permit Work Input fetch failed: ' . $e->getMessage());
        }

        return $this->getPermitWorkInputCache(true) ?? [];
    }

    private function syncPermitWorkRowToGoogleSheet(array &$row, ?array $photoUpload = null): bool
    {
        $payload = [
            'action' => 'append',
            'id' => $row['id'] ?? '',
            'tanggal' => $row['tanggal'] ?? '',
            'nama' => $row['nama'] ?? '',
            'jumlah_pekerja' => $row['jumlah_pekerja'] ?? '-',
            'instansi' => $row['instansi'] ?? '-',
            'sebagai' => $row['sebagai'] ?? 'Kontraktor',
            'jenis_pekerjaan' => $row['jenis_pekerjaan'] ?? 'General Safety',
            'deskripsi' => $row['deskripsi'] ?? '-',
            'lokasi' => $row['lokasi'] ?? '-',
            'foto_jsa' => $row['foto_jsa'] ?? '',
        ];
        if ($photoUpload !== null) {
            $payload['foto_base64'] = $photoUpload['base64'] ?? '';
            $payload['foto_name'] = $photoUpload['name'] ?? 'foto_jsa.jpg';
            $payload['foto_mime'] = $photoUpload['mime'] ?? 'image/jpeg';
        }

        $json = $this->postToAppsScriptJson(
            $this->getPermitWorkAppsScriptUrl(),
            $payload,
            ['ok'],
            'Apps Script PTW append',
            $photoUpload !== null ? 30 : 12
        );
        if ($json !== null) {
            if (! empty($json['foto_url']) && is_string($json['foto_url'])) {
                $row['foto_jsa'] = trim($json['foto_url']);
            }
            return true;
        }

        $sheetId = $this->getPermitWorkInputSheetId();
        $credFile = (string) config('google.service.file');
        if ($sheetId !== '' && config('google.service.enable') && $credFile !== '' && file_exists($credFile)) {
            try {
                $spreadsheet = \Revolution\Google\Sheets\Facades\Sheets::spreadsheet($sheetId);
                $sheetsList = $spreadsheet->sheetList();
                $sheetName = ! empty($sheetsList) ? reset($sheetsList) : 'Sheet1';
                $existing = $spreadsheet->sheet($sheetName)->get()->toArray();

                $targetRow = max(2, count($existing) + 1);
                for ($i = 1; $i < count($existing); $i++) {
                    if (trim((string) ($existing[$i][0] ?? '')) === '' && trim((string) ($existing[$i][1] ?? '')) === '') {
                        $targetRow = $i + 1;
                        break;
                    }
                }

                $spreadsheet->sheet($sheetName)
                    ->range('A' . $targetRow . ':J' . $targetRow)
                    ->update([[
                        $row['tanggal'] ?? '',
                        $row['nama'] ?? '',
                        $row['jumlah_pekerja'] ?? '-',
                        $row['instansi'] ?? '-',
                        $row['sebagai'] ?? 'Kontraktor',
                        $row['jenis_pekerjaan'] ?? 'General Safety',
                        $row['deskripsi'] ?? '-',
                        $row['lokasi'] ?? '-',
                        $row['foto_jsa'] ?? '',
                        $row['id'] ?? '',
                    ]]);

                return true;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::info('Google Service Account PTW write skipped: ' . $e->getMessage());
            }
        }

        return false;
    }

    private function deletePermitWorkRowFromGoogleSheet(string $id, ?array $rowContext = null): bool
    {
        $sent = $this->postToAppsScript($this->getPermitWorkAppsScriptUrl(), [
            'action' => 'delete',
            'id' => $id,
            'tanggal' => $rowContext['tanggal'] ?? '',
            'nama' => $rowContext['nama'] ?? '',
            'deskripsi' => $rowContext['deskripsi'] ?? '',
            'foto_jsa' => $rowContext['foto_jsa'] ?? '',
        ], ['ok', 'deleted', 'not_found'], 'Apps Script PTW delete');
        if ($sent) {
            return true;
        }

        $sheetId = $this->getPermitWorkInputSheetId();
        $credFile = (string) config('google.service.file');
        if ($sheetId !== '' && config('google.service.enable') && $credFile !== '' && file_exists($credFile)) {
            try {
                $spreadsheet = \Revolution\Google\Sheets\Facades\Sheets::spreadsheet($sheetId);
                $sheetsList = $spreadsheet->sheetList();
                $sheetName = ! empty($sheetsList) ? reset($sheetsList) : 'Sheet1';
                $rows = $spreadsheet->sheet($sheetName)->get()->toArray();

                for ($i = 1; $i < count($rows); $i++) {
                    $rowId = trim((string) ($rows[$i][9] ?? ($rows[$i][8] ?? '')));
                    $matchById = $rowId !== '' && $rowId === $id;
                    $matchByContent = $rowContext !== null
                        && trim((string) ($rows[$i][1] ?? '')) === trim((string) ($rowContext['nama'] ?? ''))
                        && trim((string) ($rows[$i][6] ?? '')) === trim((string) ($rowContext['deskripsi'] ?? ''));

                    if ($matchById || $matchByContent) {
                        $rowNum = $i + 1;
                        $spreadsheet->sheet($sheetName)->range('A' . $rowNum . ':J' . $rowNum)->update([['', '', '', '', '', '', '', '', '', '']]);
                        return true;
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::info('Google Service Account PTW delete skipped: ' . $e->getMessage());
            }
        }

        return false;
    }

    /**
     * Baca data Permit to Work dari Google Spreadsheet CSV atau fallback ke cache/demo.
     */
    public function readPermitWorkData(bool $allowStale = false): array
    {
        // 1. Cek cache
        $cached = $this->getPermitWorkCache($allowStale);
        if ($cached !== null && count($cached) > 0) {
            return $cached;
        }

        // 2. Baca langsung dari Google Spreadsheet CSV
        $csvUrl = $this->getPermitWorkCsvUrl();

        if (!empty($csvUrl)) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(25)->withOptions(['verify' => false])->get($csvUrl);
                if ($response->successful()) {
                    $csvData = trim($response->body());
                    if ($csvData) {
                        $records = $this->parsePermitWorkCsvContent($csvData);
                        if (count($records) > 0) {
                            $this->setPermitWorkCache($records);
                            @file_put_contents(storage_path('app/permit_work.csv'), $csvData);
                            return $records;
                        }
                    }
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Google CSV Permit Work fetch failed: ' . $e->getMessage());
            }
        }

        // 2b. Fallback ke stale cache jika Google gagal
        $staleCached = $this->getPermitWorkCache(true);
        if ($staleCached !== null && count($staleCached) > 0) {
            return $staleCached;
        }

        // 3. Fallback ke file backup lokal jika ada
        $localCsv = storage_path('app/permit_work.csv');
        if (file_exists($localCsv)) {
            $csvData = file_get_contents($localCsv);
            if ($csvData) {
                $records = $this->parsePermitWorkCsvContent($csvData);
                if (count($records) > 0) {
                    return $records;
                }
            }
        }

        // 4. Fallback ke demo data jika spreadsheet belum terisi sama sekali
        return [
            [
                'id' => '1',
                'tanggal' => '2026-10-14',
                'nama' => 'Rudi Hermawan',
                'instansi' => 'PT Maju Bersama Teknik',
                'sebagai' => 'Kontraktor',
                'jenis_pekerjaan' => 'Hot Work',
                'deskripsi' => 'Pengelasan konstruksi tangki',
                'lokasi' => 'Loading Bay Baru',
                'waktu' => '08:00',
                'jumlah_pekerja' => '4 orang',
                'status' => 'Aktif',
            ],
            [
                'id' => '2',
                'tanggal' => '2026-10-14',
                'nama' => 'Bambang Supratman',
                'instansi' => 'PT PCI Elektronik Internasional',
                'sebagai' => 'Karyawan',
                'jenis_pekerjaan' => 'Working Alone',
                'deskripsi' => 'Pemeriksaan panel kelistrikan',
                'lokasi' => 'Substation 1',
                'waktu' => '09:00',
                'jumlah_pekerja' => '1 orang',
                'status' => 'Aktif',
            ],
            [
                'id' => '3',
                'tanggal' => '2026-10-14',
                'nama' => 'Hendra Gunawan',
                'instansi' => 'CV Multi Sarana Cipta',
                'sebagai' => 'Kontraktor',
                'jenis_pekerjaan' => 'Working at Height',
                'deskripsi' => 'Perbaikan atap gudang',
                'lokasi' => 'Warehouse Farady',
                'waktu' => '08:30',
                'jumlah_pekerja' => '3 orang',
                'status' => 'Aktif',
            ],
        ];
    }

    private function permitWorkInputsFile(): string
    {
        return storage_path('app/permit_work_inputs.json');
    }

    private function readPermitWorkInputs(): array
    {
        $file = $this->permitWorkInputsFile();
        if (! file_exists($file)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function getMergedPermitWorkData(bool $allowStale = true): array
    {
        $googleData = $this->readPermitWorkData($allowStale);
        $sheetInputs = $this->readPermitWorkInputFromGoogle($allowStale);

        $formRows = [];
        $seenKeys = [];

        foreach ($sheetInputs as $item) {
            $idKey = (string) ($item['id'] ?? '');
            $fallbackKey = ($item['tanggal'] ?? '') . '|' . strtolower(trim((string) ($item['nama'] ?? ''))) . '|' . strtolower(trim((string) ($item['deskripsi'] ?? '')));
            if ($idKey !== '') {
                $seenKeys[$idKey] = true;
            }
            $seenKeys[$fallbackKey] = true;
            $formRows[] = $item;
        }

        foreach (array_values($this->readPermitWorkInputs()) as $idx => $item) {
            $idKey = (string) ($item['id'] ?? ('idx_' . $idx));
            $fallbackKey = ($item['tanggal'] ?? '') . '|' . strtolower(trim((string) ($item['nama'] ?? ''))) . '|' . strtolower(trim((string) ($item['deskripsi'] ?? '')));
            if (isset($seenKeys[$idKey]) || isset($seenKeys[$fallbackKey])) {
                continue;
            }
            $item['_source'] = 'form';
            $item['_delete_key'] = $idKey;
            $formRows[] = $item;
        }

        $merged = array_merge($formRows, $googleData);

        usort($merged, function ($a, $b) {
            $tglA = $a['tanggal'] ?? '';
            $tglB = $b['tanggal'] ?? '';
            if ($tglA === $tglB) {
                return (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
            }
            return strcmp($tglB, $tglA);
        });

        return $merged;
    }

    public function permitWorkForm()
    {
        return view('permit-work-form');
    }

    public function permitWorkStore(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'waktu' => ['nullable', 'string', 'max:50'],
            'nama' => ['required', 'string', 'max:255'],
            'sebagai' => ['required', 'in:Karyawan,Kontraktor'],
            'instansi' => ['required', 'string', 'max:255'],
            'jumlah_pekerja' => ['nullable', 'string', 'max:50'],
            'lokasi' => ['required_without:area', 'nullable', 'string', 'max:255'],
            'area' => ['required_without:lokasi', 'nullable', 'string', 'max:255'],
            'area_spesifik' => ['nullable', 'string', 'max:255'],
            'deskripsi' => ['required', 'string', 'max:1000'],
            'jenis_pekerjaan' => ['required', 'in:General Safety,Working at Height,Hot Work,Confined Space,Flammable Chamber Test,Working Alone'],
            'foto_jsa' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $lokasi = trim((string) ($validated['lokasi'] ?? ''));
        if ($lokasi === '') {
            $lokasi = implode(' - ', array_filter([
                trim((string) ($validated['area'] ?? '')),
                trim((string) ($validated['area_spesifik'] ?? '')),
            ]));
        }

        $rowId = (string) (int) (microtime(true) * 1000);
        $photoUpload = null;
        $localPhotoPath = null;
        $fotoJsaUrl = '';

        if ($request->hasFile('foto_jsa') && $request->file('foto_jsa')->isValid()) {
            $uploaded = $request->file('foto_jsa');
            $rawBytes = @file_get_contents($uploaded->getRealPath());
            $ext = strtolower($uploaded->getClientOriginalExtension() ?: 'jpg');
            if ($rawBytes !== false && $rawBytes !== '') {
                $photoUpload = [
                    'base64' => base64_encode($rawBytes),
                    'name' => 'JSA_' . $rowId . '.' . $ext,
                    'mime' => $uploaded->getMimeType() ?: 'image/jpeg',
                ];
            }

            $uploadDir = public_path('uploads/jsa');
            if (! is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }
            $localFileName = 'jsa_' . $rowId . '.' . $ext;
            if (@file_put_contents($uploadDir . DIRECTORY_SEPARATOR . $localFileName, $rawBytes !== false ? $rawBytes : '') !== false) {
                $localPhotoPath = $uploadDir . DIRECTORY_SEPARATOR . $localFileName;
                $fotoJsaUrl = '/uploads/jsa/' . $localFileName;
            }
        }

        $row = [
            'id' => $rowId,
            'tanggal' => trim((string) $validated['tanggal']),
            'nama' => trim((string) $validated['nama']),
            'instansi' => trim((string) $validated['instansi']) ?: '-',
            'sebagai' => trim((string) $validated['sebagai']),
            'jenis_pekerjaan' => trim((string) $validated['jenis_pekerjaan']),
            'deskripsi' => trim((string) $validated['deskripsi']),
            'lokasi' => $lokasi !== '' ? $lokasi : '-',
            'waktu' => trim((string) ($validated['waktu'] ?? '')),
            'jumlah_pekerja' => trim((string) ($validated['jumlah_pekerja'] ?? '')) ?: '-',
            'foto_jsa' => $fotoJsaUrl,
            'status' => 'Aktif',
        ];

        $syncedToSheet = $this->syncPermitWorkRowToGoogleSheet($row, $photoUpload);

        // Hapus file lokal sementara jika foto berhasil tersimpan permanen di Google Drive
        if ($localPhotoPath !== null && str_contains((string) ($row['foto_jsa'] ?? ''), 'drive.google.com') && file_exists($localPhotoPath)) {
            @unlink($localPhotoPath);
        }

        $file = $this->permitWorkInputsFile();
        $dir = dirname($file);
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $inputs = $this->readPermitWorkInputs();
        array_unshift($inputs, $row);
        file_put_contents($file, json_encode($inputs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $cachedSheet = $this->getPermitWorkInputCache(true) ?? [];
        $cachedRow = $row;
        $cachedRow['_source'] = 'form';
        $cachedRow['_delete_key'] = $row['id'];
        array_unshift($cachedSheet, $cachedRow);
        $this->setPermitWorkInputCache($cachedSheet);

        $msg = $syncedToSheet
            ? 'Data Permit to Work berhasil disimpan & langsung masuk ke Google Sheet!'
            : 'Data Permit to Work tersimpan di dashboard! (Koneksi tulis ke Google Sheet menunggu Apps Script PTW terpasang).';

        return redirect()->route('permit-work.form')->with('success', $msg);
    }

    public function permitWorkDelete(string $id)
    {
        $rowContext = null;
        foreach ($this->readPermitWorkInputs() as $item) {
            if ((string) ($item['id'] ?? '') === $id) {
                $rowContext = $item;
                break;
            }
        }
        if ($rowContext === null) {
            foreach ($this->getPermitWorkInputCache(true) ?? [] as $item) {
                if ((string) ($item['id'] ?? '') === $id || (string) ($item['_delete_key'] ?? '') === $id) {
                    $rowContext = $item;
                    break;
                }
            }
        }

        $this->deleteManualInputById($this->permitWorkInputsFile(), $id);

        $cachedSheet = $this->getPermitWorkInputCache(true);
        if (is_array($cachedSheet)) {
            $filteredSheet = array_values(array_filter($cachedSheet, fn ($item) => (string) ($item['id'] ?? '') !== $id && (string) ($item['_delete_key'] ?? '') !== $id));
            $this->setPermitWorkInputCache($filteredSheet);
        }

        $localFoto = (string) ($rowContext['foto_jsa'] ?? '');
        if ($localFoto !== '' && str_starts_with($localFoto, '/uploads/jsa/')) {
            $candidate = public_path(ltrim($localFoto, '/'));
            if (file_exists($candidate)) {
                @unlink($candidate);
            }
        }

        $this->deletePermitWorkRowFromGoogleSheet($id, $rowContext);

        return redirect(route('permit-work') . '#h-riwayat-ptw')->with('success', 'Data Permit to Work berhasil dihapus.');
    }

    /**
     * Endpoint API untuk sinkronisasi Real-Time AJAX Permit to Work.
     */
    public function apiPermitWork(Request $request)
    {
        $records = $this->getMergedPermitWorkData(false);
        $collection = collect($records);

        return response()->json([
            'status' => 'ok',
            'count' => count($records),
            'karyawanCount' => $collection->filter(fn ($r) => strtolower($r['sebagai']) === 'karyawan')->count(),
            'kontraktorCount' => $collection->filter(fn ($r) => strtolower($r['sebagai']) === 'kontraktor')->count(),
            'instansiCount' => $collection->pluck('instansi')->filter(fn ($i) => $i && $i !== '-')->unique()->count(),
            'data' => $records,
            'lastSync' => now()->translatedFormat('d M Y, H:i'),
        ]);
    }

    public function permitWork(Request $request)
    {
        if ($request->boolean('refresh')) {
            $this->syncSourcesParallel(['permit_work', 'permit_work_input'], false);
        }
        $this->shareSyncMeta('ptw');

        $data = $this->getMergedPermitWorkData(true);

        return view('pages.permit-work', [
            'dummyData' => $data,
            'isDummy' => false,
        ]);
    }

    // =========================================================
    // PARALLEL SYNC & STALE-WHILE-REVALIDATE HELPERS
    // =========================================================

    private function scopeSources(string $scope): array
    {
        return match ($scope) {
            'kwh' => ['records'],
            'forklift' => ['forklift'],
            'kendaraan' => ['vehicle'],
            'pte' => ['permit_entry', 'permit_entry_input'],
            'ptw' => ['permit_work', 'permit_work_input'],
            default => ['records', 'forklift', 'vehicle', 'permit_entry', 'permit_entry_input', 'permit_work', 'permit_work_input'],
        };
    }

    private function hasCacheData(string $source): bool
    {
        return match ($source) {
            'records' => file_exists($this->storageFile()) && filesize($this->storageFile()) > 5,
            'forklift' => file_exists($this->forkliftCacheFile()) && filesize($this->forkliftCacheFile()) > 5,
            'vehicle' => ! empty($this->getVehicleCache(true)),
            'permit_entry' => ! empty($this->getPermitEntryCache(true)),
            'permit_entry_input' => $this->getPermitEntryInputCache(true) !== null,
            'permit_work' => ! empty($this->getPermitWorkCache(true)),
            'permit_work_input' => $this->getPermitWorkInputCache(true) !== null,
            default => false,
        };
    }

    private function isSourceFresh(string $source): bool
    {
        return match ($source) {
            'records' => $this->isRecordsCacheFresh() && $this->hasCacheData('records'),
            'forklift' => $this->isForkliftCacheFresh(),
            'vehicle' => $this->isVehicleCacheFresh(),
            'permit_entry' => empty($this->getPermitEntryCsvUrl()) || $this->isPermitEntryCacheFresh(),
            'permit_entry_input' => empty($this->getPermitEntryInputCsvUrl()) || $this->isPermitEntryInputCacheFresh(),
            'permit_work' => $this->isPermitWorkCacheFresh(),
            'permit_work_input' => empty($this->getPermitWorkInputCsvUrl()) || $this->isPermitWorkInputCacheFresh(),
            default => true,
        };
    }

    private function isScopeStale(string $scope): bool
    {
        foreach ($this->scopeSources($scope) as $source) {
            if (! $this->isSourceFresh($source)) {
                return true;
            }
        }
        return false;
    }

    private function shareSyncMeta(string $scope): void
    {
        View::share('syncScope', $scope);
        View::share('isSyncStale', $this->isScopeStale($scope));
    }

    private function getSourceDataHash(string $source): string
    {
        return match ($source) {
            'records' => file_exists($this->storageFile()) ? (string) md5_file($this->storageFile()) : '',
            'forklift' => file_exists($this->forkliftCacheFile()) ? (string) md5_file($this->forkliftCacheFile()) : '',
            'vehicle' => md5(json_encode($this->getVehicleCache(true) ?? [])),
            'permit_entry' => md5(json_encode($this->getPermitEntryCache(true) ?? [])),
            'permit_entry_input' => md5(json_encode($this->getPermitEntryInputCache(true) ?? [])),
            'permit_work' => md5(json_encode($this->getPermitWorkCache(true) ?? [])),
            'permit_work_input' => md5(json_encode($this->getPermitWorkInputCache(true) ?? [])),
            default => '',
        };
    }

    /**
     * Sinkronkan sumber data Google Spreadsheet secara paralel menggunakan Http::pool().
     */
    private function syncSourcesParallel(array $sources, bool $onlyStale = true): array
    {
        $targets = [];
        foreach ($sources as $source) {
            if (! $onlyStale || ! $this->isSourceFresh($source)) {
                $targets[] = $source;
            }
        }

        if (empty($targets)) {
            return ['synced' => [], 'changed' => false];
        }

        $beforeHashes = [];
        $poolUrls = [];
        foreach ($targets as $source) {
            $beforeHashes[$source] = $this->getSourceDataHash($source);
            switch ($source) {
                case 'records':
                    foreach ($this->getRecordsSheetUrls() as $k => $u) {
                        $poolUrls[$k] = $u;
                    }
                    break;
                case 'vehicle':
                    $poolUrls['vehicle'] = $this->getVehicleCsvUrl();
                    break;
                case 'forklift':
                    $poolUrls['forklift'] = $this->getForkliftCsvUrl();
                    break;
                case 'permit_entry':
                    $u = $this->getPermitEntryCsvUrl();
                    if ($u !== '') {
                        $poolUrls['permit_entry'] = $u;
                    }
                    break;
                case 'permit_entry_input':
                    $u = $this->getPermitEntryInputCsvUrl();
                    if ($u !== '') {
                        $poolUrls['permit_entry_input'] = $u;
                    }
                    break;
                case 'permit_work':
                    $u = $this->getPermitWorkCsvUrl();
                    if ($u !== '') {
                        $poolUrls['permit_work'] = $u;
                    }
                    break;
                case 'permit_work_input':
                    $u = $this->getPermitWorkInputCsvUrl();
                    if ($u !== '') {
                        $poolUrls['permit_work_input'] = $u;
                    }
                    break;
            }
        }

        if (empty($poolUrls)) {
            return ['synced' => [], 'changed' => false];
        }

        $responses = [];
        try {
            $responses = Http::pool(function (Pool $pool) use ($poolUrls) {
                $calls = [];
                foreach ($poolUrls as $key => $url) {
                    $req = $pool->as($key)
                        ->timeout(25)
                        ->withOptions(['verify' => false, 'allow_redirects' => true]);
                    if (str_starts_with($key, 'records_')) {
                        $req = $req->withHeaders([
                            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                            'Accept' => 'text/csv,text/plain,*/*',
                        ]);
                    }
                    $calls[] = $req->get($url);
                }
                return $calls;
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Parallel sync pool failed: ' . $e->getMessage());
        }

        $synced = [];
        $changed = false;

        foreach ($targets as $source) {
            try {
                if ($source === 'records') {
                    $allRecords = [];
                    foreach (['records_sheet1', 'records_form'] as $k) {
                        $resp = $responses[$k] ?? null;
                        if ($resp instanceof Response && $resp->successful()) {
                            $csv = trim($resp->body());
                            if ($csv !== '') {
                                $allRecords = array_merge($allRecords, $this->parseRecordsCsvContent($csv));
                            }
                        }
                    }
                    if (count($allRecords) > 0) {
                        $this->writeRecords($allRecords);
                        $synced[] = 'records';
                    }
                } elseif ($source === 'vehicle') {
                    $resp = $responses['vehicle'] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $csv = trim($resp->body());
                        if ($csv !== '') {
                            $parsed = $this->parseVehicleCsvContent($csv);
                            if (count($parsed) > 0) {
                                $this->setVehicleCache($parsed);
                                $synced[] = 'vehicle';
                            }
                        }
                    }
                } elseif ($source === 'forklift') {
                    $resp = $responses['forklift'] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $csv = trim($resp->body());
                        if ($csv !== '') {
                            $parsed = $this->parseForkliftCsvContent($csv);
                            if (count($parsed) > 0) {
                                $this->putForkliftCache($parsed);
                                $synced[] = 'forklift';
                            }
                        }
                    }
                } elseif ($source === 'permit_entry') {
                    $resp = $responses['permit_entry'] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $csv = trim($resp->body());
                        if ($csv !== '') {
                            $parsed = $this->parsePermitEntryCsvContent($csv);
                            if (count($parsed) > 0) {
                                $this->setPermitEntryCache($parsed);
                                $synced[] = 'permit_entry';
                            }
                        }
                    }
                } elseif ($source === 'permit_entry_input') {
                    $resp = $responses['permit_entry_input'] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $csv = trim($resp->body());
                        if ($csv !== '') {
                            $parsed = $this->parsePermitEntryCsvContent($csv, true);
                            $this->setPermitEntryInputCache($parsed);
                            $synced[] = 'permit_entry_input';
                        }
                    }
                } elseif ($source === 'permit_work') {
                    $resp = $responses['permit_work'] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $csv = trim($resp->body());
                        if ($csv !== '') {
                            $parsed = $this->parsePermitWorkCsvContent($csv);
                            if (count($parsed) > 0) {
                                $this->setPermitWorkCache($parsed);
                                @file_put_contents(storage_path('app/permit_work.csv'), $csv);
                                $synced[] = 'permit_work';
                            }
                        }
                    }
                } elseif ($source === 'permit_work_input') {
                    $resp = $responses['permit_work_input'] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $csv = trim($resp->body());
                        if ($csv !== '') {
                            $parsed = $this->parsePermitWorkCsvContent($csv, true);
                            $this->setPermitWorkInputCache($parsed);
                            $synced[] = 'permit_work_input';
                        }
                    }
                }

                if ($this->getSourceDataHash($source) !== ($beforeHashes[$source] ?? '')) {
                    $changed = true;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Parallel sync parse failed for {$source}: " . $e->getMessage());
            }
        }

        return [
            'synced' => $synced,
            'changed' => $changed,
        ];
    }

    /**
     * Endpoint background/manual sync cache Google Spreadsheet secara paralel.
     */
    public function apiSync(Request $request)
    {
        $scope = (string) $request->query('scope', 'all');
        $force = $request->boolean('force', false);
        $sources = $this->scopeSources($scope);

        $result = $this->syncSourcesParallel($sources, ! $force);

        return response()->json([
            'status' => 'ok',
            'scope' => $scope,
            'synced' => $result['synced'],
            'changed' => $result['changed'],
            'synced_at' => now()->timezone('Asia/Jakarta')->format('d/m/Y, H:i:s') . ' WIB',
        ]);
    }
}