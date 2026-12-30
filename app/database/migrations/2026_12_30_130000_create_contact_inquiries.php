<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_inquiries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('purpose', 16);
            $table->string('contact_name', 150);
            $table->string('email');
            $table->string('phone', 32)->nullable();
            $table->string('company_name', 180)->nullable();
            $table->string('vat_number', 32)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trial_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['notified_at', 'created_at']);
            $table->index(['invited_at', 'approved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_inquiries');
    }
};
