<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Labels System
        Schema::create('labels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('name');
            $table->string('color')->default('#25D366');
            $table->timestamps();
            
            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
        });

        // Pivot table for Customers <-> Labels
        Schema::create('customer_label', function (Blueprint $table) {
            $table->uuid('customer_id');
            $table->uuid('label_id');
            
            $table->primary(['customer_id', 'label_id']);
            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('cascade');
            $table->foreign('label_id')->references('id')->on('labels')->onDelete('cascade');
        });

        // 2. Notes
        Schema::create('notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('customer_id');
            $table->uuid('created_by');
            $table->text('content');
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('cascade');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('cascade');
        });

        // 3. Tickets
        Schema::create('tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('ticket_number')->unique();
            $table->uuid('customer_id');
            $table->uuid('conversation_id')->nullable();
            $table->string('subject');
            $table->string('category')->nullable();
            $table->string('priority')->default('medium'); // low, medium, high, urgent
            $table->string('status')->default('open'); // open, pending, resolved, closed
            $table->uuid('assigned_agent_id')->nullable();
            $table->timestamp('due_date')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('cascade');
            $table->foreign('conversation_id')->references('id')->on('conversations')->onDelete('set null');
            $table->foreign('assigned_agent_id')->references('id')->on('users')->onDelete('set null');
        });

        // 4. Tasks
        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('ticket_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->uuid('assigned_to')->nullable();
            $table->string('status')->default('pending'); // pending, in_progress, completed
            $table->timestamp('due_date')->nullable();
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
            $table->foreign('ticket_id')->references('id')->on('tickets')->onDelete('cascade');
            $table->foreign('assigned_to')->references('id')->on('users')->onDelete('set null');
        });

        // 5. Media Files Library
        Schema::create('media_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('uploaded_by')->nullable();
            $table->string('whatsapp_media_id')->nullable(); // From Meta API
            $table->string('file_name');
            $table->string('file_path');
            $table->string('mime_type');
            $table->integer('size_bytes');
            $table->string('checksum')->nullable();
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
            $table->foreign('uploaded_by')->references('id')->on('users')->onDelete('set null');
        });

        // 6. Audit Logs
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('user_id')->nullable();
            $table->string('action'); // login, export_data, delete_customer, update_role
            $table->string('resource_type')->nullable();
            $table->uuid('resource_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
        });

        // 7. SaaS Billing & Subscriptions
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name'); // Starter, Growth, Pro, Enterprise
            $table->decimal('price_monthly', 10, 2);
            $table->decimal('price_yearly', 10, 2);
            // Limits
            $table->integer('limit_agents')->default(1);
            $table->integer('limit_messages_per_month')->default(1000);
            $table->integer('limit_ai_replies')->default(100);
            $table->boolean('has_api_access')->default(false);
            $table->boolean('has_android_access')->default(false);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('plan_id');
            $table->string('status'); // active, past_due, canceled
            $table->timestamp('current_period_start');
            $table->timestamp('current_period_end');
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
            $table->foreign('plan_id')->references('id')->on('plans')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('media_files');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('customer_label');
        Schema::dropIfExists('labels');
    }
};
