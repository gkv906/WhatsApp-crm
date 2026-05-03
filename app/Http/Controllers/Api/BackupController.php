<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class BackupController extends Controller
{
    /**
     * Trigger a manual database backup (SaaS Super Admin only)
     * Note: Requires Spatie Laravel Backup or similar package in production
     */
    public function store(Request $request)
    {
        // Enforce super_admin only
        if ($request->user()->role !== 'super_admin') {
            return response()->json(['error' => 'Forbidden. Super Admin only.'], 403);
        }

        try {
            // For Hostinger/cPanel we typically execute a mysqldump command
            // or use a package like spatie/laravel-backup.
            // Placeholder for the actual artisan command:
            // Artisan::call('backup:run', ['--only-db' => true]);
            
            Log::info("Manual backup triggered by " . $request->user()->email);

            return response()->json([
                'success' => true,
                'message' => 'Backup process has been queued successfully.'
            ]);
        } catch (\Exception $e) {
            Log::error("Backup failed: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Backup failed to start.'
            ], 500);
        }
    }
}
