<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table): void {
            $table->string('connection_check_id')->nullable();
            $table->string('connection_check_status')->nullable();
            $table->string('connection_check_message')->nullable();
            $table->timestamp('connection_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table): void {
            $table->dropColumn(['connection_check_id', 'connection_check_status', 'connection_check_message', 'connection_checked_at']);
        });
    }
};
