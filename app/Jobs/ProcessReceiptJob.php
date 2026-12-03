<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ArchiveEntry;
use App\Models\ReceiptJob as ReceiptJobModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Queue boundary only: portal retrieval is intentionally owned by the worker. */
final class ProcessReceiptJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, Queueable, SerializesModels;

    public int $tries = 3;
    public int $uniqueFor = 3600;

    public function __construct(public readonly string $jobId)
    {
    }

    public function uniqueId(): string
    {
        return 'receipt-dispatch:' . $this->jobId;
    }

    /** Unique dispatch and execution overlap are separate controls. */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('receipt-execution:' . $this->jobId))
                ->expireAfter(3600)
                ->releaseAfter(30),
        ];
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(): void
    {
        $job = ReceiptJobModel::query()->with('structure')->findOrFail($this->jobId);
        $structure = $job->structure;
        if ($structure === null) {
            throw new RuntimeException('receipt structure is missing');
        }

        $workerUrl = rtrim((string) env('WORKER_URL', 'http://worker:8080'), '/');
        $workerToken = (string) env('WORKER_SHARED_TOKEN', '');
        if ($workerUrl === '' || $workerToken === '') {
            throw new RuntimeException('worker dispatch is not configured');
        }

        $job->update(['state' => 'running', 'last_error_code' => null]);
        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-Worker-Token' => $workerToken])
                ->timeout((int) env('WORKER_TIMEOUT_SECONDS', 3600))
                ->post($workerUrl . '/internal/v1/receipt-jobs', array_filter([
                    'contract_version' => '0.1.0',
                    'job_id' => (string) $job->id,
                    'structure_id' => (string) $job->structure_id,
                    'from' => $job->from->format('Y-m-d'),
                    'to' => $job->to->format('Y-m-d'),
                    'vault_reference' => (string) $structure->vault_reference,
                    'resume_cursor' => $job->resume_cursor,
                ], static fn (mixed $value): bool => $value !== null));
        } catch (Throwable $exception) {
            $job->update(['last_error_code' => 'worker_unavailable']);
            throw new RuntimeException('worker dispatch failed', 0, $exception);
        }

        if ($response->status() >= 400 && $response->status() < 500) {
            $job->update(['state' => 'permanent_failure', 'last_error_code' => 'worker_rejected']);
            return;
        }
        if ($response->failed()) {
            $job->update(['last_error_code' => 'worker_unavailable']);
            throw new RuntimeException('worker dispatch failed');
        }

        $payload = $response->json();
        if (!is_array($payload)) {
            $job->update(['last_error_code' => 'invalid_worker_response']);
            throw new RuntimeException('worker response is invalid');
        }
        $result = $this->validatedWorkerResponse($payload, (string) $job->id);
        foreach ($result['archive_entries'] as $entry) {
            ArchiveEntry::query()->firstOrCreate(
                [
                    'structure_id' => $job->structure_id,
                    'receipt_date' => $entry['receipt_date'],
                    'protocol' => $entry['protocol'],
                    'sha256' => $entry['sha256'],
                ],
                [
                    'id' => (string) Str::uuid(),
                    'verification_status' => 'verified',
                ]
            );
        }
        $job->update([
            'state' => $result['state'],
            'resume_cursor' => $result['resume_cursor'],
            'last_error_code' => $result['last_error_code'],
        ]);
    }

    public function failed(Throwable $exception): void
    {
        ReceiptJobModel::query()->whereKey($this->jobId)->update([
            'state' => 'permanent_failure',
            'last_error_code' => 'worker_unavailable',
        ]);
    }

    /** @return array{state:string,resume_cursor:?string,last_error_code:?string,archive_entries:array<int,array{receipt_date:string,protocol:?string,sha256:string}>} */
    private function validatedWorkerResponse(array $payload, string $jobId): array
    {
        $states = ['succeeded', 'skipped', 'permanent_failure'];
        if (($payload['contract_version'] ?? null) !== '0.1.0' || ($payload['job_id'] ?? null) !== $jobId) {
            throw new RuntimeException('worker response is invalid');
        }
        if (!is_string($payload['state'] ?? null) || !in_array($payload['state'], $states, true)) {
            throw new RuntimeException('worker response is invalid');
        }
        foreach (['downloaded_count', 'empty_count', 'rejected_count'] as $count) {
            if (!is_int($payload[$count] ?? null) || $payload[$count] < 0) {
                throw new RuntimeException('worker response is invalid');
            }
        }
        $entries = $payload['archive_entries'] ?? null;
        if (!is_array($entries)) {
            throw new RuntimeException('worker response is invalid');
        }
        $validated = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)
                || !is_string($entry['receipt_date'] ?? null)
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $entry['receipt_date'])
                || ($entry['protocol'] ?? null) !== null && !is_string($entry['protocol'])
                || !is_string($entry['sha256'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/', $entry['sha256']) !== 1
            ) {
                throw new RuntimeException('worker response is invalid');
            }
            $validated[] = [
                'receipt_date' => $entry['receipt_date'],
                'protocol' => $entry['protocol'] ?? null,
                'sha256' => $entry['sha256'],
            ];
        }
        return [
            'state' => $payload['state'],
            'resume_cursor' => is_string($payload['resume_cursor'] ?? null) ? $payload['resume_cursor'] : null,
            'last_error_code' => is_string($payload['last_error_code'] ?? null) ? $payload['last_error_code'] : null,
            'archive_entries' => $validated,
        ];
    }
}
