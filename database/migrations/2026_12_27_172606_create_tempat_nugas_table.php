<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tempat_nugas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description');
            $table->text('address');
            $table->string('city');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->time('open_time')->nullable();
            $table->time('close_time')->nullable();
            $table->decimal('wifi_speed', 5, 2)->nullable();
            $table->integer('harga_min')->nullable();
            $table->tinyInteger('power_outlets'); // 1: Sedikit, 2: Cukup, 3: Banyak
            $table->tinyInteger('noise_level');   // 1: Tenang, 2: Sedang, 3: Bising
            $table->string('image')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tempat_nugas');
    }
};
