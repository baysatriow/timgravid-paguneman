<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('assistant_public_approved')->default(false)->after('status');
            $table->foreignId('assistant_public_approved_by')->nullable()->after('assistant_public_approved')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('assistant_public_approved_at')->nullable()->after('assistant_public_approved_by');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assistant_public_approved_by');
            $table->dropColumn(['assistant_public_approved', 'assistant_public_approved_at']);
        });
    }
};
