<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\Api\InboxController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\TemplateController;
use App\Http\Controllers\Api\BroadcastController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\KnowledgeBaseController;
use App\Http\Controllers\Api\AutomationController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\BackupController;

// Installer API
Route::get('/install', [InstallerController::class, 'index']);
Route::post('/install', [InstallerController::class, 'install']);

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Authenticated Routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    
    // Overview Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Reporting
    Route::get('/reports', [ReportController::class, 'index']);

    // System Backups (Super Admin)
    Route::post('/backup', [BackupController::class, 'store']);
    
    // Inbox & Chat
    Route::get('/inbox', [InboxController::class, 'index']);
    Route::get('/inbox/{id}', [InboxController::class, 'show']);
    Route::post('/inbox/{id}/reply', [InboxController::class, 'reply']);
    
    // Customers
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::get('/customers/{id}', [CustomerController::class, 'show']);
    Route::put('/customers/{id}', [CustomerController::class, 'update']);
    
    // Catalog
    Route::get('/products', [CatalogController::class, 'index']);
    Route::post('/products', [CatalogController::class, 'store']);
    
    // Orders
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{id}', [OrderController::class, 'show']);

    // Templates
    Route::get('/templates', [TemplateController::class, 'index']);
    Route::post('/templates', [TemplateController::class, 'store']);

    // Broadcasts
    Route::get('/broadcasts', [BroadcastController::class, 'index']);
    Route::post('/broadcasts', [BroadcastController::class, 'store']);

    // Payments
    Route::get('/payments', [PaymentController::class, 'index']);
    Route::post('/payments', [PaymentController::class, 'store']);

    // Knowledge Base
    Route::get('/knowledge-base', [KnowledgeBaseController::class, 'index']);
    Route::post('/knowledge-base', [KnowledgeBaseController::class, 'store']);

    // Automations
    Route::get('/automations', [AutomationController::class, 'index']);
    Route::post('/automations', [AutomationController::class, 'store']);

    // Tickets
    Route::get('/tickets', [TicketController::class, 'index']);
    Route::post('/tickets', [TicketController::class, 'store']);
    Route::get('/tickets/{id}', [TicketController::class, 'show']);
    Route::put('/tickets/{id}', [TicketController::class, 'update']);
});

// Meta Webhook routes
Route::get('/webhook', [WebhookController::class, 'verify']);
Route::post('/webhook', [WebhookController::class, 'handle']);

// Payment Gateway Webhooks (Razorpay / Cashfree)
Route::post('/webhooks/payment', [PaymentWebhookController::class, 'handle']);
