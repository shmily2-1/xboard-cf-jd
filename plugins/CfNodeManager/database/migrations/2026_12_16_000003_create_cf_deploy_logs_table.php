<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cf_deploy_logs')) {
            return;
        }

        Schema::create('cf_deploy_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cf_domain_id')->nullable()->index();
            $table->unsignedBigInteger('cf_account_id')->nullable()->index();
            $table->string('action', 30);
            $table->string('step', 50);
            $table->string('status', 20);
            $table->integer('http_status')->nullable();
            $table->text('message');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cf_deploy_logs');
    }
};
