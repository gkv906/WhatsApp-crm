<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class QueueService
{
    /**
     * Push a new job into the queue.
     */
    public static function push(string $jobType, array $payload): void
    {
        DB::table('queue_jobs')->insert([
            'job_type' => $jobType,
            'payload' => json_encode($payload),
            'status' => 'pending',
            'created_at' => now(),
            'available_at' => now(),
        ]);
    }

    /**
     * Get the next pending job from the queue.
     */
    public static function next()
    {
        return DB::table('queue_jobs')
            ->where('status', 'pending')
            ->where('available_at', '<=', now())
            ->orderBy('id', 'asc')
            ->first();
    }

    /**
     * Mark a job as processing.
     */
    public static function markProcessing(int $id): void
    {
        DB::table('queue_jobs')->where('id', $id)->update([
            'status' => 'processing',
            'started_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Mark a job as completed.
     */
    public static function markCompleted(int $id): void
    {
        DB::table('queue_jobs')->where('id', $id)->update([
            'status' => 'completed',
            'completed_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Mark a job as failed, handle retries.
     */
    public static function markFailed(int $id, string $errorMessage): void
    {
        $job = DB::table('queue_jobs')->where('id', $id)->first();
        
        if (!$job) {
            return;
        }

        $attempts = $job->attempts + 1;

        if ($attempts >= $job->max_attempts) {
            // Final failure
            DB::table('queue_jobs')->where('id', $id)->update([
                'status' => 'failed',
                'attempts' => $attempts,
                'error_message' => $errorMessage,
                'updated_at' => now(),
            ]);
            Log::error("Queue Job Failed Permanently: [ID: $id] $errorMessage");
        } else {
            // Retry later
            DB::table('queue_jobs')->where('id', $id)->update([
                'status' => 'pending',
                'attempts' => $attempts,
                'error_message' => $errorMessage,
                // Add a small backoff delay before making it available again
                'available_at' => now()->addSeconds(10 * $attempts), 
                'updated_at' => now(),
            ]);
            Log::warning("Queue Job Errored (Attempt $attempts): [ID: $id] $errorMessage. Retrying later.");
        }
    }

    /**
     * Idempotency Check: Returns true if message is already processed.
     */
    public static function isDuplicate(string $metaMessageId): bool
    {
        return DB::table('processed_messages')->where('meta_message_id', $metaMessageId)->exists();
    }

    /**
     * Mark a Meta Message ID as processed.
     */
    public static function markMessageProcessed(string $metaMessageId): void
    {
        DB::table('processed_messages')->insertOrIgnore([
            'meta_message_id' => $metaMessageId,
            'processed_at' => now(),
        ]);
    }
}
