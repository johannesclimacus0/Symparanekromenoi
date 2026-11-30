<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_services', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->timestamps();
            $table->unique(['project_id', 'name']);
        });
        Schema::create('environment_service_configurations', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('environment_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_service_id')->constrained()->restrictOnDelete();
            $table->string('image')->nullable();
            $table->unsignedInteger('container_port')->nullable();
            $table->unsignedInteger('host_port')->nullable();
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['environment_id', 'project_service_id']);
        });

        DB::table('environments')->orderBy('id')->chunkById(100, function ($environments): void {
            foreach ($environments as $environment) {
                $containers = $environment->containers === null
                    ? (($environment->image !== null || $environment->container_port !== null || $environment->host_port !== null)
                        ? [['name' => 'app', 'image' => $environment->image, 'container_port' => $environment->container_port, 'host_port' => $environment->host_port]] : [])
                    : json_decode($environment->containers, true, 512, JSON_THROW_ON_ERROR);
                foreach ($containers as $position => $container) {
                    $name = $container['name'];
                    $serviceId = DB::table('project_services')->where('project_id', $environment->project_id)->where('name', $name)->value('id');
                    if ($serviceId === null) {
                        $serviceId = DB::table('project_services')->insertGetId(['uuid' => (string) Str::uuid7(), 'project_id' => $environment->project_id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                    }
                    DB::table('environment_service_configurations')->insert([
                        'uuid' => (string) Str::uuid7(), 'environment_id' => $environment->id,
                        'project_service_id' => $serviceId, 'image' => $container['image'] ?? null,
                        'container_port' => $container['container_port'] ?? null, 'host_port' => $container['host_port'] ?? null,
                        'position' => $position, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('environment_service_configurations');
        Schema::dropIfExists('project_services');
    }
};
