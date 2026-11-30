<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('environments', function (Blueprint $table): void {
            $table->string('image')->nullable();
            $table->unsignedInteger('container_port')->nullable();
            $table->unsignedInteger('host_port')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('environments', function (Blueprint $table): void {
            $table->dropColumn('host_port');
            $table->dropColumn('container_port');
            $table->dropColumn('image');
        });
    }
};
