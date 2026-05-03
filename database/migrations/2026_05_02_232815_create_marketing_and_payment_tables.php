<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Automation Builder
        Schema::create('automations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('name');
            $table->string('trigger_type'); // keyword, new_customer, order_created, etc.
            $table->json('trigger_conditions')->nullable();
            $table->json('actions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
        });

        // WhatsApp Templates
        Schema::create('templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('name');
            $table->string('language')->default('en');
            $table->string('category')->default('MARKETING'); // MARKETING, UTILITY, AUTHENTICATION
            $table->json('components'); // HEADER, BODY, FOOTER, BUTTONS
            $table->string('status')->default('DRAFT'); // DRAFT, PENDING, APPROVED, REJECTED
            $table->string('meta_template_id')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
        });

        // Broadcast Campaigns
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('template_id');
            $table->string('name');
            $table->json('target_audience_filters')->nullable(); // Labels, segments
            $table->string('status')->default('scheduled'); // scheduled, processing, completed, paused, failed
            $table->timestamp('scheduled_at')->nullable();
            $table->integer('total_recipients')->default(0);
            $table->integer('successful_sends')->default(0);
            $table->integer('failed_sends')->default(0);
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
            $table->foreign('template_id')->references('id')->on('templates');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
        });

        // Payments
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('order_id')->nullable();
            $table->uuid('customer_id');
            $table->string('gateway')->default('razorpay'); // razorpay, cashfree
            $table->string('transaction_id')->nullable()->unique();
            $table->string('payment_link_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->string('currency')->default('INR');
            $table->string('status')->default('pending'); // pending, paid, failed, refunded
            $table->json('gateway_response')->nullable();
            $table->timestamps();

            $table->foreign('business_id')->references('id')->on('businesses')->onDelete('cascade');
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('set null');
            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('broadcasts');
        Schema::dropIfExists('templates');
        Schema::dropIfExists('automations');
    }
};
