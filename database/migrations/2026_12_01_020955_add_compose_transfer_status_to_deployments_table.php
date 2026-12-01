<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            $table->string('compose_transfer_status')->nullable();
            $table->uuid('compose_transfer_id')->nullable();
            $table->string('compose_transfer_message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            $table->dropColumn(['compose_transfer_status', 'compose_transfer_id', 'compose_transfer_message']);
        });
    }
};
