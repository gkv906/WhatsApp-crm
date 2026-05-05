<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WhatsApp CRM Ultra - Setup</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { background-color: #F8FAFC; color: #111827; }
        .btn-green { background-color: #25D366; color: white; }
        .btn-green:hover { background-color: #0B5D4A; }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md w-full space-y-8 bg-white p-8 rounded-xl shadow-lg" id="installer-app">
        
        <div class="text-center">
            <h2 class="mt-6 text-3xl font-extrabold text-gray-900">
                WhatsApp CRM Ultra
            </h2>
            <p class="mt-2 text-sm text-gray-600">
                Production SaaS Installation
            </p>
        </div>

        <div id="step-1" class="space-y-6">
            <div class="bg-gray-50 p-4 rounded-md">
                <h3 class="text-lg font-medium text-gray-900">System Requirements</h3>
                <ul class="mt-4 space-y-2 text-sm text-gray-600" id="req-list">
                    <li>Checking requirements...</li>
                </ul>
            </div>
            <button onclick="nextStep(2)" class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md btn-green focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                Continue to Database Setup
            </button>
        </div>

        <form id="install-form" class="space-y-6 hidden" onsubmit="submitInstall(event)">
            <div class="rounded-md shadow-sm -space-y-px space-y-4">
                
                <h3 class="text-lg font-medium text-gray-900 border-b pb-2">Database Configuration</h3>
                <div>
                    <label class="block text-xs font-medium text-gray-700">DB Host</label>
                    <input type="text" id="db_host" value="127.0.0.1" required class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700">DB Port</label>
                    <input type="text" id="db_port" value="3306" required class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700">DB Name</label>
                    <input type="text" id="db_database" placeholder="whatsapp_crm" required class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700">DB Username</label>
                    <input type="text" id="db_username" placeholder="root" required class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700">DB Password</label>
                    <input type="password" id="db_password" class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>

                <h3 class="text-lg font-medium text-gray-900 border-b pb-2 pt-4">App & Admin Setup</h3>
                <div>
                    <label class="block text-xs font-medium text-gray-700">App URL</label>
                    <input type="url" id="app_url" value="http://localhost:8000" required class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700">Business Name</label>
                    <input type="text" id="business_name" placeholder="My SaaS Platform" required class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700">Admin Name</label>
                    <input type="text" id="admin_name" placeholder="Super Admin" required class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700">Admin Email</label>
                    <input type="email" id="admin_email" placeholder="admin@example.com" required class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700">Admin Password</label>
                    <input type="password" id="admin_password" required minlength="8" class="appearance-none rounded-md relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 focus:outline-none focus:ring-green-500 focus:border-green-500 sm:text-sm">
                </div>

            </div>

            <div id="error-box" class="text-red-500 text-sm hidden font-medium text-center"></div>

            <button type="submit" id="submit-btn" class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md btn-green focus:outline-none">
                Install Database & Setup CRM
            </button>
        </form>

        <div id="success-box" class="hidden text-center space-y-4">
            <svg class="mx-auto h-12 w-12 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            </svg>
            <h3 class="text-xl font-bold text-gray-900">Installation Complete!</h3>
            <p class="text-gray-600 text-sm">Your CRM is ready. Database migrated, and admin created.</p>
            <a href="/login" class="inline-block mt-4 text-white bg-blue-600 hover:bg-blue-700 px-4 py-2 rounded-md font-medium text-sm">Go to Login</a>
        </div>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            fetch('/api/install')
                .then(res => res.json())
                .then(data => {
                    if (data.requirements) {
                        const list = document.getElementById('req-list');
                        list.innerHTML = '';
                        let allPassed = true;
                        
                        for (const [req, passed] of Object.entries(data.requirements)) {
                            const icon = passed ? '✅' : '❌';
                            if (!passed) allPassed = false;
                            list.innerHTML += `<li>${icon} ${req.toUpperCase()}</li>`;
                        }
                        
                        if (!allPassed) {
                            alert("Warning: Server is missing some PHP requirements.");
                        }
                    }
                })
                .catch(err => {
                    console.error("Install endpoint locked or unreachable", err);
                });
        });

        function nextStep(step) {
            document.getElementById('step-1').classList.add('hidden');
            document.getElementById('install-form').classList.remove('hidden');
        }

        async function submitInstall(e) {
            e.preventDefault();
            const btn = document.getElementById('submit-btn');
            const errorBox = document.getElementById('error-box');
            
            btn.disabled = true;
            btn.innerText = 'Installing... Please wait...';
            errorBox.classList.add('hidden');

            const payload = {
                db_host: document.getElementById('db_host').value,
                db_port: document.getElementById('db_port').value,
                db_database: document.getElementById('db_database').value,
                db_username: document.getElementById('db_username').value,
                db_password: document.getElementById('db_password').value,
                app_url: document.getElementById('app_url').value,
                business_name: document.getElementById('business_name').value,
                admin_name: document.getElementById('admin_name').value,
                admin_email: document.getElementById('admin_email').value,
                admin_password: document.getElementById('admin_password').value,
            };

            try {
                const response = await fetch('/api/install', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    document.getElementById('install-form').classList.add('hidden');
                    document.getElementById('success-box').classList.remove('hidden');
                } else {
                    errorBox.innerText = data.error || data.message || 'Validation failed. Check your DB credentials.';
                    errorBox.classList.remove('hidden');
                }
            } catch (err) {
                errorBox.innerText = 'Server error during installation. See console.';
                errorBox.classList.remove('hidden');
            } finally {
                btn.disabled = false;
                btn.innerText = 'Install Database & Setup CRM';
            }
        }
    </script>
</body>
</html>
