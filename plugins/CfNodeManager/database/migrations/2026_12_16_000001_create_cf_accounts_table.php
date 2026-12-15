<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('cf_accounts')) {
            return;
        }

        Schema::create('cf_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('cf_account_id', 64)->nullable()->unique();
            $table->text('token_ciphertext');
            $table->string('token_last4', 4)->default('');
            $table->timestamp('token_expires_at')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('last_error')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cf_accounts');
    }
};
