<?php
// public/api/services/QueueService.php

require_once __DIR__ . '/../../vendor/autoload.php';

use Illuminate\Support\Facades\DB;

class QueueService
{
    /**
     * Push a new job onto the queue.
     */
    public static function push($jobType, array $payload)
    {
        return DB::table('queue_jobs')->insertGetId([
            'job_type' => $jobType,
            'payload' => json_encode($payload),
            'status' => 'pending',
            'created_at' => now(),
            'available_at' => now()
        ]);
    }

    /**
     * Get the next available pending job.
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
    public static function markProcessing($jobId)
    {
        DB::table('queue_jobs')->where('id', $jobId)->update([
            'status' => 'processing',
            'started_at' => now(),
            'updated_at' => now()
        ]);
    }

    /**
     * Mark a job as completed.
     */
    public static function markCompleted($jobId)
    {
        DB::table('queue_jobs')->where('id', $jobId)->update([
            'status' => 'completed',
            'completed_at' => now(),
            'updated_at' => now()
        ]);
    }

    /**
     * Mark a job as failed and increment attempts.
     */
    public static function markFailed($jobId, $errorMessage)
    {
        $job = DB::table('queue_jobs')->where('id', $jobId)->first();
        if (!$job) return;

        $newAttempts = $job->attempts + 1;
        $status = ($newAttempts >= $job->max_attempts) ? 'failed' : 'pending';

        DB::table('queue_jobs')->where('id', $jobId)->update([
            'status' => $status,
            'attempts' => $newAttempts,
            'error_message' => $errorMessage,
            'updated_at' => now()
        ]);
    }

    /**
     * Check if a message has already been processed (Idempotency).
     */
    public static function isDuplicateMessage($metaMessageId)
    {
        if (!$metaMessageId) return false;

        $exists = DB::table('processed_messages')
            ->where('meta_message_id', $metaMessageId)
            ->exists();

        if ($exists) return true;

        DB::table('processed_messages')->insert([
            'meta_message_id' => $metaMessageId,
            'processed_at' => now()
        ]);

        return false;
    }
}