<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Artisan;
use App\Models\User;
use App\Models\Business;
use Illuminate\Support\Facades\File;

class InstallerController extends Controller
{
    /**
     * Show the installer welcome page.
     */
    public function index()
    {
        // Check if installed
        if (File::exists(storage_path('installed.lock'))) {
            return redirect('/login'); // Replace with frontend redirect
        }

        return response()->json([
            'status' => 'ready',
            'message' => 'Welcome to WhatsApp CRM Ultra Installer. Please submit the setup form to proceed.',
            'requirements' => [
                'php' => version_compare(PHP_VERSION, '8.2.0', '>='),
                'pdo' => defined('PDO::ATTR_DRIVER_NAME'),
                'bcmath' => extension_loaded('bcmath'),
                'ctype' => extension_loaded('ctype'),
                'json' => extension_loaded('json'),
                'mbstring' => extension_loaded('mbstring'),
                'openssl' => extension_loaded('openssl'),
                'tokenizer' => extension_loaded('tokenizer'),
                'xml' => extension_loaded('xml'),
            ]
        ]);
    }

    /**
     * Process installation
     */
    public function install(Request $request)
    {
        // 1. Check if already installed
        if (File::exists(storage_path('installed.lock'))) {
            return response()->json(['error' => 'System is already installed.'], 403);
        }

        // 2. Validate input
        $validated = $request->validate([
            // DB Settings
            'db_host' => 'required|string',
            'db_port' => 'required|string',
            'db_database' => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
            
            // App Settings
            'app_url' => 'required|url',
            
            // Admin Settings
            'admin_name' => 'required|string',
            'admin_email' => 'required|email',
            'admin_password' => 'required|string|min:8',
            
            // Business Profile
            'business_name' => 'required|string',
        ]);

        try {
            // 3. Test DB Connection
            $this->testDbConnection(
                $validated['db_host'],
                $validated['db_port'],
                $validated['db_database'],
                $validated['db_username'],
                $validated['db_password']
            );

            // 4. Update .env File
            $this->updateEnvFile([
                'DB_CONNECTION' => 'mysql', // Assuming MySQL for production based on spec
                'DB_HOST' => $validated['db_host'],
                'DB_PORT' => $validated['db_port'],
                'DB_DATABASE' => $validated['db_database'],
                'DB_USERNAME' => $validated['db_username'],
                'DB_PASSWORD' => $validated['db_password'] ?? '',
                'APP_URL' => $validated['app_url'],
            ]);

            // Clear config cache to load new env
            Artisan::call('config:clear');

            // 5. Run Migrations
            Artisan::call('migrate', ['--force' => true]);

            // 6. Create Base Business and Admin User
            $business = Business::create([
                'name' => $validated['business_name'],
            ]);

            User::create([
                'business_id' => $business->id,
                'name' => $validated['admin_name'],
                'email' => $validated['admin_email'],
                'password' => Hash::make($validated['admin_password']),
                'role' => 'super_admin',
            ]);

            // 7. Lock Installer
            File::put(storage_path('installed.lock'), 'Installed on ' . now()->toDateTimeString());

            return response()->json([
                'success' => true,
                'message' => 'Installation successful. You can now login.'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Installation failed: ' . $e->getMessage()
            ], 500);
        }
    }

    private function testDbConnection($host, $port, $database, $username, $password)
    {
        $dsn = "mysql:host={$host};port={$port};dbname={$database}";
        new \PDO($dsn, $username, $password, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    }

    private function updateEnvFile($data)
    {
        $envPath = base_path('.env');
        
        if (File::exists($envPath)) {
            $envContent = File::get($envPath);
            
            foreach ($data as $key => $value) {
                // Check if key exists
                if (strpos($envContent, "{$key}=") !== false) {
                    $envContent = preg_replace("/^{$key}=.*/m", "{$key}={$value}", $envContent);
                } else {
                    $envContent .= "\n{$key}={$value}";
                }
            }
            
            File::put($envPath, $envContent);
        }
    }
}
