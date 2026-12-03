<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class ApiContract
{
    public const VERSION = '0.1.0';
    public const RECEIPT_WINDOW_DAYS = 30;

    /** @return array<string, mixed> */
    public static function health(): array
    {
        return ['status' => 'ok', 'contract_version' => self::VERSION];
    }

    /** @return array<string, mixed> */
    public static function structure(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'display_name' => (string) $row['display_name'],
            'apartment_ids' => array_values(array_map('strval', $row['apartment_ids'] ?? [])),
            'vault_reference' => (string) $row['vault_reference'],
        ];
    }

    /** @return array<string, mixed> */
    public static function archive(array $row): array
    {
        return [
            'structure_id' => (string) $row['structure_id'],
            'receipt_date' => (string) $row['receipt_date'],
            'protocol' => $row['protocol'] ?? null,
            'sha256' => (string) $row['sha256'],
            'verification_status' => (string) $row['verification_status'],
        ];
    }

    /** @return array<string, mixed> */
    public static function job(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'structure_id' => (string) $row['structure_id'],
            'state' => (string) $row['state'],
            'from' => (string) $row['from'],
            'to' => (string) $row['to'],
            'contract_version' => self::VERSION,
            'resume_cursor' => $row['resume_cursor'] ?? null,
            'last_error_code' => $row['last_error_code'] ?? null,
        ];
    }

    /** @return array{from:string,to:string,structure_id:string,protocol:?string,limit:int} */
    public static function validateArchive(array $input, DateTimeImmutable $today): array
    {
        $allowed = ['structure_id', 'from', 'to', 'protocol', 'limit'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }
        foreach (['structure_id', 'from', 'to'] as $field) {
            if (!isset($input[$field]) || !is_string($input[$field]) || $input[$field] === '') {
                throw new InvalidArgumentException('Request shape is invalid.');
            }
        }

        $range = self::validateJob([
            'structure_id' => $input['structure_id'],
            'from' => $input['from'],
            'to' => $input['to'],
            'idempotency_key' => 'archive-search-contract-key',
        ], $today);

        $protocol = $input['protocol'] ?? null;
        if ($protocol !== null && (!is_string($protocol) || strlen($protocol) > 64)) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }

        $limit = $input['limit'] ?? 50;
        if (is_string($limit) && ctype_digit($limit)) {
            $limit = (int) $limit;
        }
        if (!is_int($limit) || $limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }

        return [
            'structure_id' => $range['structure_id'],
            'from' => $range['from'],
            'to' => $range['to'],
            'protocol' => $protocol,
            'limit' => $limit,
        ];
    }

    /** @return array{structure_id:string,query:string,limit:int} */
    public static function validateSearch(array $input): array
    {
        $allowed = ['structure_id', 'query', 'limit'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }
        $structureId = $input['structure_id'] ?? null;
        if (!is_string($structureId) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $structureId) !== 1) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }
        $query = $input['query'] ?? null;
        if (!is_string($query) || trim($query) === '' || mb_strlen($query) > 300) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }

        $limit = $input['limit'] ?? 10;
        if (is_string($limit) && ctype_digit($limit)) {
            $limit = (int) $limit;
        }
        if (!is_int($limit) || $limit < 1 || $limit > 50) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }

        return ['structure_id' => $structureId, 'query' => $query, 'limit' => $limit];
    }

    /** @return array<string, mixed> */
    public static function searchResult(array $row): array
    {
        return [
            'receipt_date' => (string) $row['receipt_date'],
            'sha256' => (string) $row['sha256'],
            'chunk' => (int) $row['chunk'],
            'score' => (float) $row['score'],
            'text' => (string) $row['text'],
        ];
    }

    public static function requestId(?string $candidate): string
    {
        if ($candidate !== null && preg_match('/^[A-Za-z0-9._:-]{1,100}$/', $candidate) === 1) {
            return $candidate;
        }

        return bin2hex(random_bytes(16));
    }

    /** @return array{from:string,to:string,structure_id:string,idempotency_key:string} */
    public static function validateJob(array $input, DateTimeImmutable $today): array
    {
        $required = ['structure_id', 'from', 'to', 'idempotency_key'];
        if (array_diff(array_keys($input), $required) !== []) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }
        foreach ($required as $field) {
            if (!isset($input[$field]) || !is_string($input[$field]) || $input[$field] === '') {
                throw new InvalidArgumentException('Request shape is invalid.');
            }
        }

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $input['structure_id']) !== 1) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }

        if (strlen($input['idempotency_key']) < 16 || strlen($input['idempotency_key']) > 200) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }

        foreach (['from', 'to'] as $field) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$field]) !== 1) {
                throw new InvalidArgumentException('Request shape is invalid.');
            }
        }

        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $input['from'], new DateTimeZone('UTC'));
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $input['to'], new DateTimeZone('UTC'));
        if (!$from || !$to || $from->format('Y-m-d') !== $input['from'] || $to->format('Y-m-d') !== $input['to']) {
            throw new InvalidArgumentException('Request shape is invalid.');
        }

        $oldest = $today->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0)->modify('-' . self::RECEIPT_WINDOW_DAYS . ' days');
        $current = $today->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0);
        if ($from < $oldest || $to < $oldest || $from >= $current || $to >= $current) {
            throw new InvalidArgumentException('The requested date is outside the documented 30-day window.');
        }
        if ($to < $from) {
            throw new InvalidArgumentException('The requested date range is invalid.');
        }

        return [
            'structure_id' => strtolower($input['structure_id']),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'idempotency_key' => $input['idempotency_key'],
        ];
    }
}

final class ApiProblem
{
    /** @var array<string, string> */
    private const TITLES = [
        'validation_error' => 'Validation failed',
        'outside_receipt_window' => 'Date is outside the receipt window',
        'duplicate_job' => 'Duplicate job',
        'structure_not_found' => 'Structure not found',
        'job_not_found' => 'Job not found',
        'dependency_unavailable' => 'Dependency unavailable',
    ];

    /** @return array<string, mixed> */
    public static function make(string $code, int $status, string $detail, string $requestId): array
    {
        return [
            'type' => 'urn:alloggiati:error:' . $code,
            'title' => self::TITLES[$code] ?? 'Request failed',
            'status' => $status,
            'code' => $code,
            'detail' => substr($detail, 0, 1000),
            'request_id' => ApiContract::requestId($requestId),
        ];
    }
}
