<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            // When the "this ticket is overdue" reminder was last sent, so the hourly
            // scheduler does not email the same people about the same ticket every hour.
            $table->timestamp('last_reminded_at')->nullable()->after('closed_at');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('last_reminded_at');
        });
    }
};
