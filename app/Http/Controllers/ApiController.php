<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessReceiptJob;
use App\Models\ArchiveEntry;
use App\Models\ReceiptJob;
use App\Models\StructureProfile;
use App\Support\ApiContract;
use App\Support\ApiProblem;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

final class ApiController
{
    public function health(Request $request): JsonResponse
    {
        return response()->json(ApiContract::health());
    }

    public function structures(Request $request): JsonResponse
    {
        $requestId = ApiContract::requestId($request->header('X-Request-Id'));
        try {
            $data = StructureProfile::query()
                ->orderBy('display_name')
                ->get(['id', 'display_name', 'apartment_ids', 'vault_reference'])
                ->map(static fn (StructureProfile $structure): array => ApiContract::structure($structure->toArray()))
                ->values()
                ->all();
        } catch (Throwable) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }

        return response()->json([
            'data' => $data,
            'meta' => ['contract_version' => ApiContract::VERSION, 'count' => count($data)],
        ]);
    }

    public function createJob(Request $request): JsonResponse
    {
        $requestId = ApiContract::requestId($request->header('X-Request-Id'));
        try {
            $input = ApiContract::validateJob($request->all(), new DateTimeImmutable('today', new DateTimeZone('UTC')));
        } catch (InvalidArgumentException $exception) {
            $code = str_contains($exception->getMessage(), 'outside')
                ? 'outside_receipt_window'
                : 'validation_error';
            return $this->problem($code, 422, $exception->getMessage(), $requestId);
        }

        try {
            if (!StructureProfile::query()->whereKey($input['structure_id'])->exists()) {
                return $this->problem('structure_not_found', 404, 'The requested structure does not exist.', $requestId);
            }

            $existing = $this->findByIdempotency($input['structure_id'], $input['idempotency_key']);
            if ($existing !== null) {
                return $this->jobResponse($existing, 202);
            }
        } catch (Throwable) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }

        try {
            $job = DB::transaction(static function () use ($input): ReceiptJob {
                return ReceiptJob::query()->create([
                    'id' => (string) Str::uuid(),
                    'structure_id' => $input['structure_id'],
                    'state' => 'pending',
                    'from' => $input['from'],
                    'to' => $input['to'],
                    'idempotency_key' => $input['idempotency_key'],
                    'resume_cursor' => null,
                    'last_error_code' => null,
                ]);
            });
        } catch (Throwable) {
            // A concurrent request may have won the unique dispatch key race.
            try {
                $existing = $this->findByIdempotency($input['structure_id'], $input['idempotency_key']);
            } catch (Throwable) {
                $existing = null;
            }
            if ($existing !== null) {
                return $this->jobResponse($existing, 202);
            }
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }

        try {
            ProcessReceiptJob::dispatch($job->id);
        } catch (Throwable) {
            // The job row already exists; returning 503 would hide its id from the caller.
            $job->refresh();
        }
        return $this->jobResponse($job, 202);
    }

    public function archive(Request $request): JsonResponse
    {
        $requestId = ApiContract::requestId($request->header('X-Request-Id'));
        try {
            $input = ApiContract::validateArchive($request->query(), new DateTimeImmutable('today', new DateTimeZone('UTC')));
        } catch (InvalidArgumentException $exception) {
            $code = str_contains($exception->getMessage(), 'outside')
                ? 'outside_receipt_window'
                : 'validation_error';
            return $this->problem($code, 422, $exception->getMessage(), $requestId);
        }

        try {
            if (!StructureProfile::query()->whereKey($input['structure_id'])->exists()) {
                return $this->problem('structure_not_found', 404, 'The requested structure does not exist.', $requestId);
            }
            $query = ArchiveEntry::query()
                ->where('structure_id', $input['structure_id'])
                ->whereBetween('receipt_date', [$input['from'], $input['to']])
                ->orderBy('receipt_date')
                ->limit($input['limit']);
            if ($input['protocol'] !== null) {
                $query->where('protocol', $input['protocol']);
            }
            $data = $query->get(['structure_id', 'receipt_date', 'protocol', 'sha256', 'verification_status'])
                ->map(static fn (ArchiveEntry $entry): array => ApiContract::archive($entry->toArray()))
                ->values()
                ->all();
        } catch (Throwable) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }

        return response()->json([
            'data' => $data,
            'meta' => ['contract_version' => ApiContract::VERSION, 'count' => count($data)],
        ]);
    }

    /** Optional vector search: off unless the deployment flag and the structure opt-in agree. */
    public function search(Request $request): JsonResponse
    {
        $requestId = ApiContract::requestId($request->header('X-Request-Id'));
        if (!filter_var(env('VECTOR_SEARCH_ENABLED', false), FILTER_VALIDATE_BOOL)) {
            return $this->problem('search_disabled', 404, 'Vector search is not enabled.', $requestId);
        }
        try {
            $input = ApiContract::validateSearch($request->query());
        } catch (InvalidArgumentException $exception) {
            return $this->problem('validation_error', 422, $exception->getMessage(), $requestId);
        }

        try {
            $structure = StructureProfile::query()->find($input['structure_id']);
        } catch (Throwable) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }
        if ($structure === null) {
            return $this->problem('structure_not_found', 404, 'The requested structure does not exist.', $requestId);
        }
        if ($structure->vector_search_enabled !== true) {
            return $this->problem('search_disabled', 403, 'Vector search is not enabled for this structure.', $requestId);
        }

        $workerUrl = rtrim((string) env('WORKER_URL', 'http://worker:8080'), '/');
        $workerToken = (string) env('WORKER_SHARED_TOKEN', '');
        if ($workerUrl === '' || $workerToken === '') {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }

        $started = hrtime(true);
        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-Worker-Token' => $workerToken])
                ->timeout((int) env('WORKER_SEARCH_TIMEOUT_SECONDS', 30))
                ->post($workerUrl . '/internal/v1/search', [
                    'structure_id' => $input['structure_id'],
                    'query' => $input['query'],
                    'limit' => $input['limit'],
                ]);
        } catch (Throwable) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }
        $durationMs = (int) round((hrtime(true) - $started) / 1000000);
        if ($response->status() === 400 && ($response->json('code') ?? null) === 'index_unavailable') {
            return $this->problem('index_unavailable', 404, 'The structure index is not built.', $requestId);
        }
        if ($response->failed()) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }

        $payload = $response->json();
        $rawResults = is_array($payload) ? ($payload['results'] ?? null) : null;
        if (!is_array($rawResults)) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }
        $data = array_map(static fn (array $row): array => ApiContract::searchResult($row), $rawResults);

        try {
            DB::table('vector_search_audits')->insert([
                'id' => (string) Str::uuid(),
                'structure_id' => $input['structure_id'],
                'result_count' => count($data),
                'duration_ms' => max(0, $durationMs),
            ]);
        } catch (Throwable) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }

        return response()->json([
            'data' => $data,
            'meta' => ['contract_version' => ApiContract::VERSION, 'count' => count($data)],
        ]);
    }

    public function getJob(Request $request, string $jobId): JsonResponse
    {
        $requestId = ApiContract::requestId($request->header('X-Request-Id'));
        if (Str::isUuid($jobId) === false) {
            return $this->problem('job_not_found', 404, 'The requested job does not exist.', $requestId);
        }

        try {
            $job = ReceiptJob::query()->find($jobId);
        } catch (Throwable) {
            return $this->problem('dependency_unavailable', 503, 'A required local dependency is unavailable.', $requestId);
        }
        if ($job === null) {
            return $this->problem('job_not_found', 404, 'The requested job does not exist.', $requestId);
        }

        return $this->jobResponse($job, 200);
    }

    private function findByIdempotency(string $structureId, string $key): ?ReceiptJob
    {
        return ReceiptJob::query()
            ->where('structure_id', $structureId)
            ->where('idempotency_key', $key)
            ->first();
    }

    private function jobResponse(ReceiptJob $job, int $status): JsonResponse
    {
        return response()->json(ApiContract::job([
            'id' => $job->id,
            'structure_id' => $job->structure_id,
            'state' => $job->state,
            'from' => $job->from?->format('Y-m-d') ?? (string) $job->getRawOriginal('from'),
            'to' => $job->to?->format('Y-m-d') ?? (string) $job->getRawOriginal('to'),
            'resume_cursor' => $job->resume_cursor,
            'last_error_code' => $job->last_error_code,
        ]), $status);
    }

    private function problem(string $code, int $status, string $detail, string $requestId): JsonResponse
    {
        return response()->json(
            ApiProblem::make($code, $status, $detail, $requestId),
            $status,
            ['Content-Type' => 'application/problem+json']
        );
    }
}
