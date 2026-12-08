<?php

namespace App\Services;

use App\Models\SchoolClass;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

class StudentImportService
{
    /**
     * Normalize birth date from YYYY-MM-DD, DD/MM/YYYY, DD-MM-YYYY, YYYY/MM/DD, or Excel serial number.
     *
     * @throws InvalidArgumentException when a non-empty input cannot be parsed as a valid date
     */
    public static function normalizeBirthDate(mixed $rawValue): ?string
    {
        if ($rawValue === null) {
            return null;
        }

        if (is_string($rawValue)) {
            $trimmed = trim($rawValue);
            if ($trimmed === '' || $trimmed === '-') {
                return null;
            }
        } else {
            $trimmed = trim((string) $rawValue);
            if ($trimmed === '') {
                return null;
            }
        }

        // Handle numeric Excel 1900 serial date (1000..100000 covers 1902..2173 and avoids DDMMYY/YYYYMMDD collisions).
        if (is_numeric($trimmed) && ! str_starts_with($trimmed, '0')) {
            $serial = (float) $trimmed;
            if ($serial >= 1000 && $serial <= 100000) {
                return Carbon::create(1899, 12, 30, 0, 0, 0)
                    ->addDays((int) floor($serial))
                    ->format('Y-m-d');
            }
        }

        $formats = ['Y-m-d', 'Y/m/d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y'];
        foreach ($formats as $format) {
            try {
                $parsed = Carbon::createFromFormat('!'.$format, $trimmed);
            } catch (Throwable) {
                continue;
            }

            $errors = Carbon::getLastErrors();
            if (
                $parsed !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $parsed->format($format) === $trimmed
            ) {
                return $parsed->format('Y-m-d');
            }
        }

        throw new InvalidArgumentException("Format tanggal lahir '{$trimmed}' tidak valid. Gunakan YYYY-MM-DD, DD/MM/YYYY, atau tanggal Excel.");
    }

    /**
     * Import or update students from a CSV/TXT or XLSX file path.
     *
     * @return array{created: int, updated: int, skipped: int, errors: list<string>}
     */
    public function importFile(string $filePath, string $extension): array
    {
        $ext = strtolower(trim($extension));
        $rows = match ($ext) {
            'csv', 'txt' => $this->readCsvRows($filePath),
            'xlsx' => $this->readXlsxRows($filePath),
            default => throw new RuntimeException('Format file tidak didukung. Gunakan file .csv atau .xlsx.'),
        };

        if (count($rows) < 2) {
            return [
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => ['File kosong atau tidak memiliki baris data setelah header.'],
            ];
        }

        $headerMap = $this->resolveHeaderMap($rows[0]);
        if (! isset($headerMap['nis']) || ! isset($headerMap['full_name']) || ! isset($headerMap['class'])) {
            return [
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => ['Header wajib memuat kolom nis, nama_lengkap (atau full_name), dan kelas (atau class_name).'],
            ];
        }

        $classesByName = [];
        foreach (SchoolClass::query()->get(['id', 'name']) as $schoolClass) {
            $classesByName[strtolower(trim($schoolClass->name))] = $schoolClass->id;
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        DB::transaction(function () use (
            $rows,
            $headerMap,
            $classesByName,
            &$created,
            &$updated,
            &$skipped,
            &$errors
        ): void {
            for ($i = 1; $i < count($rows); $i++) {
                $rowNumber = $i + 1;
                $row = $rows[$i];

                if ($this->isBlankRow($row)) {
                    continue;
                }

                $nis = trim((string) ($row[$headerMap['nis']] ?? ''));
                $fullName = trim((string) ($row[$headerMap['full_name']] ?? ''));
                $className = trim((string) ($row[$headerMap['class']] ?? ''));

                if ($nis === '' || $fullName === '' || $className === '') {
                    $skipped++;
                    $errors[] = "Baris {$rowNumber}: NIS, nama lengkap, dan kelas wajib diisi.";
                    continue;
                }

                if (strlen($nis) > 30) {
                    $skipped++;
                    $errors[] = "Baris {$rowNumber}: NIS '{$nis}' melebihi batas 30 karakter.";
                    continue;
                }

                $classId = $classesByName[strtolower($className)] ?? null;
                if ($classId === null) {
                    $skipped++;
                    $errors[] = "Baris {$rowNumber}: Kelas '{$className}' belum terdaftar di data master kelas.";
                    continue;
                }

                $rawType = isset($headerMap['student_type'])
                    ? strtolower(trim((string) ($row[$headerMap['student_type']] ?? 'reguler')))
                    : 'reguler';
                $studentType = in_array($rawType, ['pondok', 'santri', 'santri pondok'], true)
                    ? 'pondok'
                    : 'reguler';

                try {
                    $birthDate = isset($headerMap['birth_date'])
                        ? self::normalizeBirthDate($row[$headerMap['birth_date']] ?? null)
                        : null;
                } catch (InvalidArgumentException $e) {
                    $skipped++;
                    $errors[] = "Baris {$rowNumber} (NIS {$nis}): {$e->getMessage()}";
                    continue;
                }

                $parentPin = null;
                if (isset($headerMap['parent_pin'])) {
                    $rawPin = trim((string) ($row[$headerMap['parent_pin']] ?? ''));
                    if ($rawPin !== '') {
                        $digitsOnly = preg_replace('/\D+/', '', $rawPin) ?? '';
                        if (strlen($digitsOnly) !== 6) {
                            $skipped++;
                            $errors[] = "Baris {$rowNumber} (NIS {$nis}): PIN override '{$rawPin}' harus tepat 6 digit angka atau kosongkan.";
                            continue;
                        }
                        $parentPin = $digitsOnly;
                    }
                }

                $isActive = true;
                if (isset($headerMap['is_active'])) {
                    $rawActive = strtolower(trim((string) ($row[$headerMap['is_active']] ?? '')));
                    if ($rawActive !== '') {
                        $isActive = ! in_array($rawActive, ['0', 'false', 'tidak', 'nonaktif', 'no'], true);
                    }
                }

                $existing = Student::query()->where('nis', $nis)->first();
                if ($existing !== null) {
                    $payload = [
                        'class_id' => $classId,
                        'full_name' => $fullName,
                        'student_type' => $studentType,
                        'is_active' => $isActive,
                    ];

                    if (isset($headerMap['birth_date']) && $birthDate !== null) {
                        $payload['birth_date'] = $birthDate;
                    }
                    if (isset($headerMap['parent_pin']) && $parentPin !== null) {
                        $payload['parent_pin'] = $parentPin;
                    }

                    $existing->update($payload);
                    if ($existing->wasChanged(['birth_date', 'parent_pin'])) {
                        $existing->tokens()->delete();
                    }
                    $updated++;
                } else {
                    Student::query()->create([
                        'class_id' => $classId,
                        'nis' => $nis,
                        'full_name' => $fullName,
                        'birth_date' => $birthDate,
                        'parent_pin' => $parentPin,
                        'student_type' => $studentType,
                        'is_active' => $isActive,
                    ]);
                    $created++;
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * @param  list<mixed>  $headerRow
     * @return array<string, int>
     */
    private function resolveHeaderMap(array $headerRow): array
    {
        $aliases = [
            'nis' => ['nis', 'nisn', 'nomor_induk'],
            'full_name' => ['full_name', 'nama_lengkap', 'nama', 'nama_siswa'],
            'class' => ['kelas', 'class', 'class_name', 'nama_kelas'],
            'student_type' => ['student_type', 'tipe', 'tipe_siswa', 'jenis', 'status_tinggal'],
            'birth_date' => ['birth_date', 'tanggal_lahir', 'tgl_lahir', 'dob'],
            'parent_pin' => ['parent_pin', 'pin_override', 'pin'],
            'is_active' => ['is_active', 'aktif', 'status_aktif'],
        ];

        $map = [];
        foreach ($headerRow as $idx => $cell) {
            $normalized = strtolower(trim((string) $cell));
            $normalized = preg_replace('/[\s\-]+/', '_', $normalized) ?? $normalized;
            $normalized = trim($normalized, "\xEF\xBB\xBF\"'");

            foreach ($aliases as $canonical => $candidates) {
                if (in_array($normalized, $candidates, true) && ! isset($map[$canonical])) {
                    $map[$canonical] = $idx;
                }
            }
        }

        return $map;
    }

    /**
     * @return list<list<string>>
     */
    private function readCsvRows(string $filePath): array
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            throw new RuntimeException('Gagal membaca file CSV.');
        }

        // Strip UTF-8 BOM if present.
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $rows = [];
        $handle = fopen('php://memory', 'r+');
        if ($handle === false) {
            throw new RuntimeException('Gagal membuka buffer memori CSV.');
        }

        fwrite($handle, $content);
        rewind($handle);

        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = array_map(static fn ($v): string => (string) ($v ?? ''), $data);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Read the first worksheet from a `.xlsx` ZIP package in pure PHP without requiring `ext-zip`.
     *
     * @return list<list<string>>
     */
    private function readXlsxRows(string $filePath): array
    {
        $entries = $this->extractZipEntries($filePath);

        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $sstXml = @simplexml_load_string($entries['xl/sharedStrings.xml']);
            if ($sstXml instanceof SimpleXMLElement) {
                foreach ($sstXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $combined = '';
                        foreach ($si->r as $run) {
                            $combined .= (string) ($run->t ?? '');
                        }
                        $sharedStrings[] = $combined;
                    }
                }
            }
        }

        $sheetXmlString = $entries['xl/worksheets/sheet1.xml'] ?? null;
        if ($sheetXmlString === null) {
            foreach ($entries as $name => $data) {
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name) === 1) {
                    $sheetXmlString = $data;
                    break;
                }
            }
        }

        if ($sheetXmlString === null) {
            throw new RuntimeException('Worksheet sheet1.xml tidak ditemukan di dalam file .xlsx.');
        }

        $sheetXml = @simplexml_load_string($sheetXmlString);
        if (! $sheetXml instanceof SimpleXMLElement) {
            throw new RuntimeException('Format XML di dalam file .xlsx tidak valid.');
        }

        $rows = [];
        if (! isset($sheetXml->sheetData->row)) {
            return $rows;
        }

        foreach ($sheetXml->sheetData->row as $rowNode) {
            $rowValues = [];
            $nextColIdx = 0;

            foreach ($rowNode->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colIdx = $ref !== '' ? $this->columnLettersToIndex($ref) : $nextColIdx;
                while (count($rowValues) < $colIdx) {
                    $rowValues[] = '';
                }

                $type = (string) ($cell['t'] ?? '');
                $value = '';
                if ($type === 's') {
                    $idx = (int) ((string) ($cell->v ?? 0));
                    $value = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) ($cell->is->t ?? '');
                } else {
                    $value = (string) ($cell->v ?? '');
                }

                $rowValues[$colIdx] = $value;
                $nextColIdx = $colIdx + 1;
            }

            $rows[] = $rowValues;
        }

        return $rows;
    }

    /**
     * Extract entries from PKZIP central directory using zlib `gzinflate()`.
     *
     * @return array<string, string>
     */
    private function extractZipEntries(string $filePath): array
    {
        $binary = file_get_contents($filePath);
        if ($binary === false || strlen($binary) < 22) {
            throw new RuntimeException('Gagal membaca file Excel (.xlsx).');
        }

        $eocdPos = strrpos($binary, "\x50\x4b\x05\x06");
        if ($eocdPos === false) {
            throw new RuntimeException('File .xlsx tidak valid (header ZIP tidak ditemukan).');
        }

        $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($binary, $eocdPos + 10, 10));
        if ($eocd === false) {
            throw new RuntimeException('Struktur direktori file .xlsx rusak.');
        }

        $entries = [];
        $offset = $eocd['cdOffset'];
        $cdEnd = $offset + $eocd['cdSize'];

        while ($offset < $cdEnd && substr($binary, $offset, 4) === "\x50\x4b\x01\x02") {
            $cdHeader = unpack(
                'vmethod/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen',
                substr($binary, $offset + 10, 22)
            );
            $localOffsetData = unpack('VlocalOffset', substr($binary, $offset + 42, 4));
            if ($cdHeader === false || $localOffsetData === false) {
                break;
            }

            $nameLen = $cdHeader['nameLen'];
            $entryName = substr($binary, $offset + 46, $nameLen);
            $offset += 46 + $nameLen + $cdHeader['extraLen'] + $cdHeader['commentLen'];

            $localOffset = $localOffsetData['localOffset'];
            if (substr($binary, $localOffset, 4) !== "\x50\x4b\x03\x04") {
                continue;
            }

            $localLengths = unpack('vnameLen/vextraLen', substr($binary, $localOffset + 26, 4));
            if ($localLengths === false) {
                continue;
            }

            $dataStart = $localOffset + 30 + $localLengths['nameLen'] + $localLengths['extraLen'];
            $rawData = substr($binary, $dataStart, $cdHeader['compSize']);

            if ($cdHeader['method'] === 0) {
                $entries[$entryName] = $rawData;
            } elseif ($cdHeader['method'] === 8) {
                $inflated = @gzinflate($rawData);
                if ($inflated !== false) {
                    $entries[$entryName] = $inflated;
                }
            }
        }

        return $entries;
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        if (preg_match('/^([A-Z]+)/i', $cellRef, $matches) !== 1) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    /**
     * @param  list<string>  $row
     */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
