<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crowd_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tempat_nugas_id')->constrained('tempat_nugas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('crowd_level'); // 1 = Sepi, 2 = Sedang, 3 = Ramai
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['tempat_nugas_id', 'expires_at']);
            $table->index(['user_id', 'tempat_nugas_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crowd_reports');
    }
};
