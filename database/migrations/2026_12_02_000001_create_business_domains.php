<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_domains', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('organization_business_domains', function (Blueprint $table): void {
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('business_domain_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->primary(['organization_id', 'business_domain_id']);
        });

        $now = now();
        DB::table('business_domains')->insert([
            ['slug' => 'pharmacy', 'name' => 'Pharmacy', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'diagnostic-center', 'name' => 'Diagnostic Center', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'maternity-clinic', 'name' => 'Maternity Clinic', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'general-clinic', 'name' => 'General Clinic', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'hospital', 'name' => 'Hospital', 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'enterprise', 'name' => 'Enterprise', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_business_domains');
        Schema::dropIfExists('business_domains');
    }
};
