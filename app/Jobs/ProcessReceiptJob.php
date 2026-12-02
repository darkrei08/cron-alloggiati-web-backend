<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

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

    public function handle(): void
    {
        // The worker performs SOAP retrieval; this API job only defines the queue boundary.
    }
}
