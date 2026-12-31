<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tempat_nugas', function (Blueprint $table) {
            $table->text('review_summary')->nullable()->after('image');
            $table->string('review_summary_hash', 64)->nullable()->after('review_summary');
            $table->timestamp('review_summary_updated_at')->nullable()->after('review_summary_hash');
        });
    }

    public function down(): void
    {
        Schema::table('tempat_nugas', function (Blueprint $table) {
            $table->dropColumn([
                'review_summary',
                'review_summary_hash',
                'review_summary_updated_at',
            ]);
        });
    }
};
