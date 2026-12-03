<?php

declare(strict_types=1);

require __DIR__ . '/../app/Support/ApiContract.php';

use App\Support\ApiContract;
use App\Support\ApiProblem;
function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$valid = [
    'structure_id' => '11111111-1111-4111-8111-111111111111',
    'from' => $today->modify('-2 days')->format('Y-m-d'),
    'to' => $today->modify('-1 day')->format('Y-m-d'),
    'idempotency_key' => 'synthetic-idempotency-key',
];

check(ApiContract::health() === ['status' => 'ok', 'contract_version' => '0.1.0'], 'health contract changed');
$structure = ApiContract::structure([
    'id' => $valid['structure_id'],
    'display_name' => 'Synthetic structure',
    'apartment_ids' => ['A-1'],
    'vault_reference' => 'vault://synthetic/structure-1',
    'password' => 'must-not-leak',
]);
check(!array_key_exists('password', $structure), 'credential material leaked');
check($structure['vault_reference'] === 'vault://synthetic/structure-1', 'vault reference missing');
$archiveSearch = ApiContract::validateArchive([
    'structure_id' => $valid['structure_id'],
    'from' => $valid['from'],
    'to' => $valid['to'],
    'protocol' => 'SYNTHETIC-0001',
    'limit' => '10',
], $today);
check($archiveSearch['limit'] === 10, 'archive limit was not normalized');
$archive = ApiContract::archive([
    'structure_id' => $valid['structure_id'],
    'receipt_date' => $valid['from'],
    'protocol' => 'SYNTHETIC-0001',
    'sha256' => str_repeat('a', 64),
    'verification_status' => 'verified',
]);
check($archive['sha256'] === str_repeat('a', 64), 'archive hash missing');
check(ApiContract::validateJob($valid, $today) === $valid, 'valid job rejected');
$extra = $valid;
$extra['secret'] = 'must-not-be-accepted';
try {
    ApiContract::validateJob($extra, $today);
    throw new RuntimeException('additional job property accepted');
} catch (InvalidArgumentException $exception) {
    check($exception->getMessage() === 'Request shape is invalid.', 'wrong additional-property error');
}

$outside = $valid;
$outside['from'] = $today->modify('-31 days')->format('Y-m-d');
try {
    ApiContract::validateJob($outside, $today);
    throw new RuntimeException('outside window accepted');
} catch (InvalidArgumentException $exception) {
    check(str_contains($exception->getMessage(), 'outside'), 'wrong outside-window error');
}

$problem = ApiProblem::make('validation_error', 422, 'Request shape is invalid.', 'request-123');
check($problem['type'] === 'urn:alloggiati:error:validation_error', 'problem type changed');
check($problem['request_id'] === 'request-123', 'request id changed');
check(!str_contains(json_encode($problem, JSON_THROW_ON_ERROR), 'password'), 'problem contains secret material');
$queueJob = file_get_contents(__DIR__ . '/../app/Jobs/ProcessReceiptJob.php');
check(str_contains($queueJob, 'ShouldBeUnique'), 'unique dispatch guard missing');
check(str_contains($queueJob, 'WithoutOverlapping'), 'execution overlap guard missing');
check(str_contains($queueJob, 'expireAfter(3600)'), 'overlap lock expiry missing');
check(str_contains($queueJob, 'releaseAfter(30)'), 'overlap retry delay missing');
check(str_contains($queueJob, "internal/v1/receipt-jobs"), 'worker dispatch endpoint missing');
check(str_contains($queueJob, 'X-Worker-Token'), 'worker dispatch authentication missing');
check(str_contains($queueJob, 'validatedWorkerResponse'), 'worker response validation missing');

$search = ApiContract::validateSearch([
    'structure_id' => $valid['structure_id'],
    'query' => 'ospite Rossi',
    'limit' => '5',
]);
check($search === ['structure_id' => $valid['structure_id'], 'query' => 'ospite Rossi', 'limit' => 5], 'search contract changed');
foreach ([
    ['query' => '   ', 'limit' => 5],
    ['query' => str_repeat('x', 301), 'limit' => 5],
    ['query' => 'ok', 'limit' => 0],
    ['query' => 'ok', 'limit' => 51],
    ['query' => 'ok', 'limit' => 5, 'raw_sql' => '1'],
] as $index => $candidate) {
    try {
        ApiContract::validateSearch(['structure_id' => $valid['structure_id']] + $candidate);
        throw new RuntimeException('invalid search payload accepted: ' . $index);
    } catch (InvalidArgumentException $exception) {
        check($exception->getMessage() === 'Request shape is invalid.', 'search rejection message changed');
    }
}
$searchResult = ApiContract::searchResult([
    'receipt_date' => '2026-11-23',
    'sha256' => str_repeat('a', 64),
    'chunk' => '0',
    'score' => '0.5',
    'text' => 'ospite Rossi camera 3',
    'vector' => [1, 2, 3],
]);
check($searchResult['chunk'] === 0 && $searchResult['score'] === 0.5, 'search result types changed');
check(!array_key_exists('vector', $searchResult), 'search result exposes the raw vector');
$controller = file_get_contents(__DIR__ . '/../app/Http/Controllers/ApiController.php');
check(str_contains($controller, 'VECTOR_SEARCH_ENABLED'), 'search deployment flag missing');
check(str_contains($controller, 'vector_search_enabled'), 'search structure opt-in missing');
check(str_contains($controller, 'vector_search_audits'), 'search audit write missing');

echo "PASS: contract core\n";
