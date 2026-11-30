<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_credentials', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('server_id')->unique()->constrained()->restrictOnDelete();
            $table->text('private_key');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_credentials');
    }
};
