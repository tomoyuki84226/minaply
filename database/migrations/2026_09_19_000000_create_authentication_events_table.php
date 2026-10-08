<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authentication_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('event_type', ['success', 'failed', 'logout']);
            $table->string('login_method', 32);
            $table->string('provider_user_id')->nullable();
            $table->uuid('request_id');
            $table->char('session_id_hash', 64);
            $table->char('browser_id_hash', 64)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['login_method', 'provider_user_id', 'created_at']);
            $table->index('session_id_hash');
            $table->index('browser_id_hash');
            $table->index('request_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authentication_events');
    }
};
