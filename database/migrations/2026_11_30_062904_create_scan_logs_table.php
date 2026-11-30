<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('computer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('scan_session_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('hostname', 64);
            $table->string('ip_address', 45)->nullable();
            $table->string('os_caption')->nullable();
            $table->string('status', 20)->index();
            $table->decimal('uptime_hours', 8, 1)->nullable();
            $table->decimal('cpu_load_pct', 5, 1)->nullable();
            $table->decimal('used_ram_pct', 5, 1)->nullable();
            $table->decimal('free_ram_gb', 8, 2)->nullable();
            $table->decimal('total_ram_gb', 8, 2)->nullable();
            $table->decimal('c_drive_free_pct', 5, 1)->nullable();
            $table->decimal('c_drive_free_gb', 10, 2)->nullable();
            $table->json('problems');
            $table->json('warnings');
            $table->json('recommendations');
            $table->json('payload');
            $table->timestamp('scanned_at');
            $table->timestamps();

            $table->index(['computer_id', 'scanned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_logs');
    }
};
