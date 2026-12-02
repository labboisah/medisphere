<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_sync_installations', function (Blueprint $table): void {
            $table->unsignedBigInteger('business_last_sequence')->default(0);
        });

        Schema::create('business_sync_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sync_installation_id')
                ->constrained('operational_sync_installations')->restrictOnDelete();
            $table->unsignedBigInteger('sequence');
            $table->char('envelope_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamp('accepted_at');
            $table->unique(['sync_installation_id', 'sequence'], 'business_sync_installation_sequence_unique');
        });

        Schema::create('pharmacy_financial_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('facility_id');
            $table->foreignUuid('server_installation_id')->constrained('server_installations')->restrictOnDelete();
            $table->foreignUuid('sync_installation_id')
                ->constrained('operational_sync_installations')->restrictOnDelete();
            $table->string('source_type', 40);
            $table->string('source_id', 100);
            $table->string('record_type', 40);
            $table->date('business_date');
            $table->char('currency', 3);
            $table->decimal('amount', 18, 2);
            $table->string('status', 30)->nullable();
            $table->string('category', 120)->nullable();
            $table->string('department', 120)->nullable();
            $table->timestamp('source_updated_at');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->foreign(['facility_id', 'organization_id'])
                ->references(['id', 'organization_id'])->on('facilities')->restrictOnDelete();
            $table->unique(['sync_installation_id', 'source_type', 'source_id'], 'pharmacy_financial_source_unique');
            $table->index(['organization_id', 'facility_id', 'business_date', 'record_type'], 'pharmacy_financial_org_facility_date_idx');
        });

        Schema::create('pharmacy_expiry_alerts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('facility_id');
            $table->foreignUuid('server_installation_id')->constrained('server_installations')->restrictOnDelete();
            $table->foreignUuid('sync_installation_id')
                ->constrained('operational_sync_installations')->restrictOnDelete();
            $table->string('source_batch_id', 100);
            $table->string('medicine_name', 180);
            $table->string('batch_number', 100);
            $table->unsignedInteger('quantity_remaining');
            $table->date('expiry_date');
            $table->boolean('active')->default(true);
            $table->timestamp('source_updated_at');
            $table->timestamps();

            $table->foreign(['facility_id', 'organization_id'])
                ->references(['id', 'organization_id'])->on('facilities')->restrictOnDelete();
            $table->unique(['sync_installation_id', 'source_batch_id'], 'pharmacy_expiry_source_unique');
            $table->index(['organization_id', 'facility_id', 'active', 'expiry_date'], 'pharmacy_expiry_facility_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_expiry_alerts');
        Schema::dropIfExists('pharmacy_financial_records');
        Schema::dropIfExists('business_sync_events');
        Schema::table('operational_sync_installations', function (Blueprint $table): void {
            $table->dropColumn('business_last_sequence');
        });
    }
};
