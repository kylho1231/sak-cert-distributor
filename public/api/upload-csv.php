<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Config;
use App\Database;
use App\Validator;
use League\Csv\Exception as CsvException;
use League\Csv\Reader;

const MAX_CSV_UPLOAD_BYTES = 5_242_880;
const REQUIRED_CSV_COLUMNS = [
    'student_id',
    'full_name',
    'email',
    'award_title',
    'event_date',
];

/**
 * Validates the uploaded CSV file metadata and returns its readable temporary path.
 */
function validateUploadedCsvFile(): string
{
    if (!isset($_FILES['csv_file']) || !is_array($_FILES['csv_file'])) {
        Validator::jsonResponse(false, 'No CSV file was uploaded.', null, 400);
    }

    $file = $_FILES['csv_file'];
    $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($uploadError !== UPLOAD_ERR_OK) {
        $errorMessage = match ($uploadError) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'CSV file exceeds the maximum allowed upload size (5 MB).',
            UPLOAD_ERR_PARTIAL => 'CSV file was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Please choose a CSV file to upload.',
            default => 'File upload failed due to a server error.',
        };
        Validator::jsonResponse(false, $errorMessage, null, 400);
    }

    $fileSize = (int) ($file['size'] ?? 0);
    if ($fileSize <= 0) {
        Validator::jsonResponse(false, 'The uploaded CSV file is empty.', null, 400);
    }

    if ($fileSize > MAX_CSV_UPLOAD_BYTES) {
        Validator::jsonResponse(false, 'CSV file exceeds the 5 MB maximum size limit.', null, 400);
    }

    $originalName = is_string($file['name'] ?? null) ? $file['name'] : '';
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($extension !== 'csv') {
        Validator::jsonResponse(false, 'Only .csv files are accepted.', null, 400);
    }

    $tmpPath = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
    if ($tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
        Validator::jsonResponse(false, 'Uploaded CSV file could not be read.', null, 400);
    }

    $sample = file_get_contents($tmpPath, false, null, 0, 4096);
    if ($sample === false || str_contains($sample, "\0")) {
        Validator::jsonResponse(false, 'Uploaded file is not a valid plain-text CSV document.', null, 400);
    }

    return $tmpPath;
}

/**
 * Normalizes CSV headers, checks required columns, and disambiguates unused duplicates.
 *
 * @param array<int, string> $rawHeaders
 * @return array<int, string>
 */
function normalizeAndValidateHeaders(array $rawHeaders): array
{
    $normalized = [];
    $requiredSeen = [];

    foreach ($rawHeaders as $index => $header) {
        $clean = strtolower(trim(ltrim((string) $header, "\xEF\xBB\xBF")));
        if (in_array($clean, REQUIRED_CSV_COLUMNS, true)) {
            if (isset($requiredSeen[$clean])) {
                Validator::jsonResponse(
                    false,
                    sprintf('Duplicate required CSV column detected: %s', $clean),
                    null,
                    400
                );
            }
            $requiredSeen[$clean] = true;
            $normalized[] = $clean;
            continue;
        }

        if ($clean === '' || in_array($clean, $normalized, true)) {
            $normalized[] = '_extra_col_' . $index;
            continue;
        }

        $normalized[] = $clean;
    }

    $missing = array_values(array_diff(REQUIRED_CSV_COLUMNS, array_keys($requiredSeen)));
    if ($missing !== []) {
        Validator::jsonResponse(
            false,
            'CSV is missing required columns: ' . implode(', ', $missing),
            ['missing_columns' => $missing],
            400
        );
    }

    return $normalized;
}

/**
 * Generates a certificate code guaranteed not to collide with existing rows.
 */
function generateUniqueCertificateCode(\PDOStatement $checkCodeStmt, string $eventDate): string
{
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $candidate = Validator::generateCertificateCode($eventDate);
        $checkCodeStmt->execute([':certificate_code' => $candidate]);
        if ($checkCodeStmt->fetchColumn() === false) {
            return $candidate;
        }
    }

    throw new \RuntimeException('Unable to generate a unique certificate code.');
}

/**
 * Checks whether every cell in a parsed CSV record is blank.
 *
 * @param array<string, mixed> $record
 */
function isBlankCsvRecord(array $record): bool
{
    foreach ($record as $value) {
        if (trim((string) ($value ?? '')) !== '') {
            return false;
        }
    }

    return true;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    Validator::jsonResponse(false, 'Method not allowed. Use POST.', null, 405);
}

try {
    $config = Config::load(dirname(__DIR__, 2));
} catch (\Throwable $e) {
    error_log(sprintf('[SAK API upload-csv] Config load failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Service configuration error. Please contact the administrator.', null, 500);
}

Validator::requireAdminAuth(true);

$csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
if (!Validator::verifyCsrfToken($csrfToken)) {
    Validator::jsonResponse(false, 'Invalid or missing CSRF token. Please refresh and try again.', null, 403);
}

$tmpPath = validateUploadedCsvFile();

try {
    $csv = Reader::from($tmpPath, 'r');
    $csv->skipInputBOM();
    $csv->setHeaderOffset(0);
    $rawHeaders = $csv->getHeader();
} catch (CsvException $e) {
    Validator::jsonResponse(
        false,
        'Unable to parse CSV file. Ensure it is a valid UTF-8 comma-separated file with a header row.',
        null,
        400
    );
} catch (\Throwable $e) {
    error_log(sprintf('[SAK API upload-csv] CSV open failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Unable to read the uploaded CSV file.', null, 400);
}

$normalizedHeaders = normalizeAndValidateHeaders($rawHeaders);
$allowedDomain = $config->allowedDomain();

try {
    $pdo = Database::getConnection($config);
    $findByEmailStmt = $pdo->prepare('SELECT id FROM recipients WHERE email = :email LIMIT 1');
    $checkCodeStmt = $pdo->prepare('SELECT 1 FROM recipients WHERE certificate_code = :certificate_code LIMIT 1');
    $updateStmt = $pdo->prepare(
        'UPDATE recipients
         SET student_id = :student_id,
             full_name = :full_name,
             award_title = :award_title,
             event_date = :event_date
         WHERE id = :id'
    );
    $insertStmt = $pdo->prepare(
        'INSERT INTO recipients (student_id, full_name, email, award_title, event_date, certificate_code, status)
         VALUES (:student_id, :full_name, :email, :award_title, :event_date, :certificate_code, :status)'
    );

    $totalRows = 0;
    $inserted = 0;
    $updated = 0;
    $skipped = 0;
    $errors = [];

    foreach ($csv->getRecords($normalizedHeaders) as $offset => $record) {
        if (!is_array($record) || isBlankCsvRecord($record)) {
            continue;
        }

        $totalRows++;
        $csvRowNumber = (int) $offset + 1;

        $normalizedRow = [];
        foreach (REQUIRED_CSV_COLUMNS as $column) {
            $normalizedRow[$column] = trim((string) ($record[$column] ?? ''));
        }

        try {
            $valid = Validator::validateCsvRow($normalizedRow, $allowedDomain);
        } catch (\InvalidArgumentException $e) {
            $skipped++;
            $errors[] = [
                'row' => $csvRowNumber,
                'email' => $normalizedRow['email'],
                'reason' => $e->getMessage(),
            ];
            continue;
        }

        $findByEmailStmt->execute([':email' => $valid['email']]);
        $existingId = $findByEmailStmt->fetchColumn();

        if ($existingId !== false) {
            $updateStmt->execute([
                ':student_id' => $valid['student_id'],
                ':full_name' => $valid['full_name'],
                ':award_title' => $valid['award_title'],
                ':event_date' => $valid['event_date'],
                ':id' => (int) $existingId,
            ]);
            $updated++;
            continue;
        }

        $certificateCode = generateUniqueCertificateCode($checkCodeStmt, $valid['event_date']);
        $insertStmt->execute([
            ':student_id' => $valid['student_id'],
            ':full_name' => $valid['full_name'],
            ':email' => $valid['email'],
            ':award_title' => $valid['award_title'],
            ':event_date' => $valid['event_date'],
            ':certificate_code' => $certificateCode,
            ':status' => 'pending',
        ]);
        $inserted++;
    }

    Database::logAudit(
        $pdo,
        null,
        'csv_imported',
        sprintf(
            'Imported CSV roster: %d total, %d inserted, %d updated, %d skipped',
            $totalRows,
            $inserted,
            $updated,
            $skipped
        ),
        Validator::getClientIp()
    );

    Validator::jsonResponse(
        true,
        sprintf('CSV import complete: %d inserted, %d updated, %d skipped.', $inserted, $updated, $skipped),
        [
            'total_rows' => $totalRows,
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ],
        200
    );
} catch (CsvException $e) {
    Validator::jsonResponse(false, 'Malformed CSV content encountered while reading rows.', null, 400);
} catch (\Throwable $e) {
    error_log(sprintf('[SAK API upload-csv] Import failed: %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
    Validator::jsonResponse(false, 'An error occurred while importing the CSV roster.', null, 500);
}
