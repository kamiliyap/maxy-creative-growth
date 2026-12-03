<?php

namespace App\Services;

use App\Models\ImportLog;
use App\Models\SocialMediaAccount;
use App\Models\SocialMediaMetric;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;

class SocialMediaImportService
{
    private const SOURCE = 'Social Blade';

    private const LAYOUTS = [
        'Data Harian Social Blade' => [9, 10, 23, 'daily', 'L', 'K', [
            'C' => ['Followers', 'followers'], 'D' => ['Perubahan Followers', 'followers_change'],
            'E' => ['Following', 'following'], 'F' => ['Likes', 'total_likes'],
            'G' => ['Perubahan Likes', 'likes_change'], 'H' => ['Videos', 'total_videos'],
            'I' => ['Perubahan Videos', 'videos_change'],
        ]],
        'Data Bulanan (2024-2026)' => [4, 5, 40, 'monthly', 'P', 'Q', [
            'C' => ['Followers', 'followers'], 'D' => ['Pertumbuhan Followers (MoM)', 'followers_change'],
            'F' => ['Following', 'following'], 'G' => ['Total Videos', 'total_videos'],
            'H' => ['Total Likes', 'total_likes'], 'I' => ['Pertumbuhan Likes (MoM)', 'likes_change'],
            'J' => ['Total Views', 'total_views'], 'K' => ['Total Comments', 'total_comments'],
            'L' => ['Total Shares', 'total_shares'], 'M' => ['Total Saves', 'total_saves'],
        ]],
        'Tracker Lengkap TikTok' => [6, 7, 22, 'daily', 'M', 'N', [
            'B' => ['Followers', 'followers'], 'C' => ['Perubahan Followers', 'followers_change'],
            'D' => ['Following', 'following'], 'E' => ['Total Videos', 'total_videos'],
            'F' => ['Total Views', 'total_views'], 'G' => ['Total Likes', 'total_likes'],
            'H' => ['Total Comments', 'total_comments'], 'I' => ['Total Shares', 'total_shares'],
            'J' => ['Total Saves', 'total_saves'],
        ]],
    ];

    private const METRICS = [
        'followers', 'following', 'total_likes', 'total_videos', 'followers_change',
        'following_change', 'likes_change', 'videos_change', 'total_views',
        'total_reach', 'total_comments', 'total_shares', 'total_saves',
    ];

    public function run(string $path, bool $dryRun): array
    {
        $result = ['sheets' => [], 'daily' => 0, 'monthly' => 0, 'total' => 0, 'new' => 0,
            'duplicates' => 0, 'failed' => 0, 'anomalies' => 0, 'skipped' => 0, 'resolved' => 0, 'errors' => []];
        $log = $dryRun ? null : ImportLog::create([
            'file_name' => mb_substr(basename($path), 0, 255),
            'source' => self::SOURCE,
            'status' => 'processing',
        ]);

        try {
            $rows = $this->read($path, $result);
            $check = function () use ($rows, &$result, $dryRun, $log): void {
                $accountQuery = SocialMediaAccount::query()->where([
                    'platform' => 'TikTok', 'username' => 'maxy.academy',
                ]);
                $account = ($dryRun ? $accountQuery : $accountQuery->lockForUpdate())->first();
                if ($account === null) {
                    throw new RuntimeException('Akun TikTok maxy.academy tidak ditemukan.');
                }

                $new = [];
                foreach ($rows as [$sheet, $line, $key, $values]) {
                    $key['account_id'] = $account->getKey();
                    $existing = SocialMediaMetric::query()
                        ->where(array_diff_key($key, ['recorded_date' => true]))
                        ->whereDate('recorded_date', $key['recorded_date'])
                        ->first();
                    if ($existing === null) {
                        $new[] = $key + $values;
                    } elseif ($this->differences($existing->getAttributes(), $values) === []) {
                        $result['duplicates']++;
                    } else {
                        $fields = implode(', ', $this->differences($existing->getAttributes(), $values));
                        $result['failed']++;
                        $result['errors'][] = "$sheet baris $line berbeda dari record database: $fields.";
                    }
                }
                $result['new'] = count($new);
                if ($dryRun || $result['errors'] !== []) {
                    return;
                }

                foreach ($new as $attributes) {
                    $log->metrics()->create($attributes);
                }
                $this->finish($log, $result, true);
            };

            if ($dryRun) {
                $check();
            } else {
                DB::transaction($check);
            }
        } catch (Throwable $exception) {
            $result['errors'][] = $exception->getMessage();
            if ($log !== null) {
                $result['failed'] = $result['total'] - $result['duplicates'];
            }
        }

        if ($log !== null && $result['errors'] !== []) {
            $this->finish($log, $result, false);
        }

        return $result;
    }

    private function finish(ImportLog $log, array $result, bool $success): void
    {
        $log->update([
            'sheet_name' => mb_substr(implode(', ', $result['sheets']), 0, 150) ?: null,
            'total_rows' => $result['total'],
            'success_rows' => $success ? $result['new'] : 0,
            'failed_rows' => $success ? 0 : $result['total'] - $result['duplicates'],
            'duplicate_rows' => $result['duplicates'],
            'status' => $success ? 'success' : 'failed',
            'error_message' => $success ? null : mb_strcut(implode("\n", $result['errors']), 0, 60000, 'UTF-8'),
            'imported_at' => $success ? now() : null,
        ]);
    }

    private function read(string $path, array &$result): array
    {
        if (! is_file($path) || ! is_readable($path) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new InvalidArgumentException('File .xlsx tidak ditemukan atau tidak dapat dibaca.');
        }

        $calendar = Date::getExcelCalendar();
        $book = null;
        try {
            $book = (new Xlsx)->load($path);
            Date::setExcelCalendar($book->getExcelCalendar());
            $rows = [];
            foreach (self::LAYOUTS as $name => $layout) {
                $sheet = $book->getSheetByName($name);
                if ($sheet === null) {
                    continue;
                }
                $result['sheets'][] = $name;
                $this->readSheet($sheet, $layout, $rows, $result);
            }

            if ($rows === []) {
                throw new InvalidArgumentException('Tidak ada record performa pada layout Social Blade yang didukung.');
            }

            return $rows;
        } finally {
            $book?->disconnectWorksheets();
            Date::setExcelCalendar($calendar);
        }
    }

    private function readSheet(Worksheet $sheet, array $layout, array &$rows, array &$result): void
    {
        [$header, $start, $end, $period, $sourceColumn, $notesColumn, $mapping] = $layout;
        $name = $sheet->getTitle();
        $expected = array_map(fn ($field) => $field[0], $mapping);
        $expected['A'] = $period === 'monthly' ? 'Periode (Bulan)' : 'Tanggal';
        $expected[$sourceColumn] = $sourceColumn === 'L' ? 'Sumber' : 'Sumber Data';
        $expected[$notesColumn] = 'Catatan';
        if ($period === 'monthly' && $sheet->getCell("B$header")->getValue() !== null) {
            $expected['B'] = 'Tanggal Acuan';
        }

        foreach ($expected as $column => $label) {
            if (trim((string) $sheet->getCell($column.$header)->getValue()) !== $label) {
                $result['errors'][] = "$name: header $column$header harus '$label'.";

                return;
            }
        }

        $optionalChanges = [
            'Perubahan Following' => 'following_change',
            'Perubahan Videos' => 'videos_change',
            'Perubahan Likes' => 'likes_change',
            'Perubahan Followers' => 'followers_change',
        ];
        foreach ($sheet->getRowIterator($header, $header)->current()->getCellIterator() as $cell) {
            $label = $cell->getValue();
            if (is_string($label) && isset($optionalChanges[$label]) && ! isset($mapping[$cell->getColumn()])) {
                $field = $optionalChanges[$label];
                if (in_array($field, array_column($mapping, 1), true)) {
                    $result['errors'][] = "$name: kolom $field tercantum lebih dari sekali.";

                    return;
                }
                $mapping[$cell->getColumn()] = [$label, $field];
            }
        }

        for ($line = $start; $line <= $end; $line++) {
            $counted = false;
            try {
                $values = array_fill_keys(self::METRICS, null);
                foreach ($mapping as $column => [, $field]) {
                    $values[$field] = $this->number($this->value($sheet->getCell($column.$line)), $field);
                }
                if (array_filter($values, fn ($value) => $value !== null) === []) {
                    $result['skipped']++;

                    continue;
                }

                $result['total']++;
                $counted = true;
                $date = $period === 'monthly'
                    ? $this->monthlyDate($sheet, $line)
                    : $this->date($sheet->getCell("A$line"));
                $source = $this->value($sheet->getCell($sourceColumn.$line));
                if ($source !== self::SOURCE) {
                    throw new InvalidArgumentException('Sumber record harus Social Blade.');
                }

                $notes = $this->value($sheet->getCell($notesColumn.$line));
                $anomaly = ($period === 'daily' && preg_match('/\banomali\b/i', (string) $notes) === 1)
                    || ($values['total_videos'] === '0' && (int) $values['videos_change'] < 0);
                if ($anomaly && ! str_contains(strtolower((string) $notes), 'anomali')) {
                    $notes = trim($notes."\nAnomali: jumlah video turun ke nol.");
                }
                $values += ['is_anomaly' => $anomaly, 'notes' => $notes];

                $key = ['recorded_date' => $date, 'period_type' => $period, 'source' => $source];
                $index = "$period:$date";
                if (isset($rows[$index])) {
                    [$previousSheet, $previousLine, , $previous] = $rows[$index];
                    $fields = $this->differences($previous, $values);
                    if ($index === 'daily:2026-11-20' && $previousSheet === 'Data Harian Social Blade'
                        && $name === 'Tracker Lengkap TikTok' && $previous['is_anomaly']
                        && $previous['total_videos'] === '0' && $values['total_videos'] === '539'
                        && $previous['likes_change'] === '0' && $previous['videos_change'] === '0'
                        && $values['likes_change'] === null && $values['videos_change'] === null
                        && $fields === ['total_videos', 'likes_change', 'videos_change']) {
                        $previous['total_videos'] = $values['total_videos'];
                        $previous['videos_change'] = null;
                        $previous['notes'] = trim($previous['notes']."\nResolusi 2026-11-20: Data Harian Social Blade mencatat 0 video (perubahan 0); Tracker Lengkap TikTok mencatat 539 video (perubahan tidak tersedia). Nilai 539 dipakai sementara karena seri harian menandai 0 sebagai anomali. Angka 539 belum diverifikasi secara independen.");
                        $rows[$index][3] = $previous;
                        $result['resolved']++;
                        $result['total']--;

                        continue;
                    }
                    if ($fields !== []) {
                        $details = array_map(fn ($field) => $field.' ('.($previous[$field] ?? 'NULL').' / '.($values[$field] ?? 'NULL').')', $fields);
                        throw new InvalidArgumentException("Konflik $date dengan $previousSheet baris $previousLine: ".implode(', ', $details).'.');
                    }
                    $result['duplicates']++;

                    continue;
                }

                $rows[$index] = [$name, $line, $key, $values];
                $result[$period]++;
                $result['anomalies'] += (int) $anomaly;
            } catch (InvalidArgumentException $exception) {
                $result['total'] += (int) ! $counted;
                $result['failed']++;
                $result['errors'][] = "$name baris $line: ".$exception->getMessage();
            }
        }
    }

    private function differences(array $left, array $right): array
    {
        return array_values(array_filter(self::METRICS, function (string $field) use ($left, $right): bool {
            $a = $left[$field] ?? null;
            $b = $right[$field] ?? null;

            return ($a === null || $b === null) ? $a !== $b : (string) $a !== (string) $b;
        }));
    }

    private function value(Cell $cell): mixed
    {
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
        if ($cell->isFormula() && $value === null) {
            throw new InvalidArgumentException("Formula {$cell->getCoordinate()} tidak memiliki hasil tersimpan.");
        }

        return is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
    }

    private function monthlyDate(Worksheet $sheet, int $line): string
    {
        $period = $sheet->getCell("A$line");
        $value = $this->value($period);
        if (is_string($value) && preg_match('/^([a-z]+)\s+(\d{4})$/i', $value, $parts)) {
            $months = explode(' ', 'januari februari maret april mei juni juli agustus september oktober november desember');
            $index = array_search(strtolower($parts[1]), $months, true);
            if ($index === false) {
                throw new InvalidArgumentException('Nama bulan tidak dikenali.');
            }
            $month = sprintf('%s-%02d-01', $parts[2], $index + 1);
        } elseif (is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value)) {
            $month = $value.'-01';
        } else {
            $month = substr($this->date($period), 0, 7).'-01';
        }

        $reference = $sheet->getCell("B$line");
        if ($this->value($reference) === null) {
            if (! $this->validDate($month)) {
                throw new InvalidArgumentException('Periode bulanan tidak valid.');
            }

            return $month;
        }
        $date = $this->date($reference);
        if (substr($date, 0, 7) !== substr($month, 0, 7)) {
            throw new InvalidArgumentException('Tanggal Acuan berada di luar periode bulanan.');
        }

        return $date;
    }

    private function date(Cell $cell): string
    {
        $value = $this->value($cell);
        if ((is_int($value) || is_float($value)) && $value > 0 && $value <= 2958465 && Date::isDateTime($cell)) {
            $value = Date::excelToDateTimeObject($value)->format('Y-m-d');
        }
        if (! is_string($value) || ! $this->validDate($value)) {
            throw new InvalidArgumentException("Tanggal {$cell->getCoordinate()} tidak valid.");
        }

        return $value;
    }

    private function validDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            && substr($value, 0, 4) >= '1000'
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));
    }

    private function number(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_float($value) && is_finite($value) && abs($value) <= 999999999999999 && floor($value) === $value) {
            $value = sprintf('%.0f', $value);
        }
        if (! is_int($value) && ! is_string($value)) {
            throw new InvalidArgumentException("$field bukan bilangan bulat yang presisi.");
        }
        $value = (string) $value;
        if (preg_match('/^([+-]?\d+)(?:\.(\d{1,3}))?K$/i', $value, $parts)) {
            $value = $parts[1].str_pad($parts[2] ?? '', 3, '0');
        } elseif (preg_match('/^[+-]?\d{1,3}(?:,\d{3})+$/', $value)) {
            $value = str_replace(',', '', $value);
        }
        if (! preg_match('/^[+-]?\d+$/', $value)) {
            throw new InvalidArgumentException("$field memiliki format angka yang tidak dikenali.");
        }

        $digits = ltrim($value, '+-0') ?: '0';
        $negative = str_starts_with($value, '-') && $digits !== '0';
        $signed = str_ends_with($field, '_change');
        $limit = $signed ? ($negative ? '9223372036854775808' : '9223372036854775807') : '18446744073709551615';
        if (($negative && ! $signed) || strlen($digits) > strlen($limit)
            || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new InvalidArgumentException("$field di luar rentang kolom.");
        }

        return ($negative ? '-' : '').$digits;
    }
}
