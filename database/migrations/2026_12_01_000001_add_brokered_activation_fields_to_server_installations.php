<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('server_installations', function (Blueprint $table): void {
            $table->string('activation_code_hash', 64)->nullable()->unique();
            $table->text('encrypted_kernelbridge_activation_code')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('server_installations', function (Blueprint $table): void {
            $table->dropUnique(['activation_code_hash']);
            $table->dropColumn(['activation_code_hash', 'encrypted_kernelbridge_activation_code']);
        });
    }
};
