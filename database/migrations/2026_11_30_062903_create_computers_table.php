<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('computers', function (Blueprint $table) {
            $table->id();
            $table->string('hostname', 64)->unique();
            $table->string('ip_address', 45)->nullable();
            $table->string('os_caption')->nullable();
            $table->string('status', 20)->index();
            $table->unsignedSmallInteger('problem_count')->default(0);
            $table->unsignedSmallInteger('warning_count')->default(0);
            $table->timestamp('last_scanned_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('computers');
    }
};
