<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cf_domains')) {
            return;
        }

        Schema::create('cf_domains', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id')->unique();
            $table->string('zone_id', 64);
            $table->string('zone_name', 253);
            $table->string('hostname', 253)->unique();
            $table->string('node_name', 100);
            $table->json('group_ids');
            $table->string('worker_name', 100)->nullable()->unique();
            $table->string('kv_namespace_id', 64)->nullable();
            $table->text('worker_admin_ciphertext');
            $table->unsignedBigInteger('xboard_server_id')->nullable()->unique();
            $table->string('cron_expression', 50)->default('*/3 * * * *');
            $table->string('template_version', 32)->nullable();
            $table->string('template_sha256', 64)->nullable();
            $table->string('deploy_status', 20)->default('pending');
            $table->string('deploy_step', 50)->nullable();
            $table->text('last_error')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamp('deployed_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->index('account_id');
            $table->index('zone_id');
            $table->index('deploy_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cf_domains');
    }
};
