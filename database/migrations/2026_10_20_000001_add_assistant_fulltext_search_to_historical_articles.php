<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('historical_articles', function (Blueprint $table): void {
            $table->fullText(['title', 'summary', 'category', 'content'], 'historical_articles_assistant_fulltext');
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('historical_articles', function (Blueprint $table): void {
            $table->dropFullText('historical_articles_assistant_fulltext');
        });
    }
};
