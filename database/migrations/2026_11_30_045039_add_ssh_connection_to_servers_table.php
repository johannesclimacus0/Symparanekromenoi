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
            $table->unsignedInteger('ssh_port')->default(22);
            $table->string('ssh_user')->nullable();
            $table->string('ssh_host_key_fingerprint')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table): void {
            $table->dropColumn(['ssh_port', 'ssh_user', 'ssh_host_key_fingerprint']);
        });
    }
};
