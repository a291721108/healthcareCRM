<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('centers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('contact', 100)->nullable();
            $table->string('phone', 32)->nullable();
            $table->text('note')->nullable();
            $table->boolean('enabled')->default(true)->index();
            $table->timestamps();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->foreignId('center_id')->nullable()->constrained('centers')->restrictOnDelete();
            $table->string('phone', 32)->nullable();
            $table->text('note')->nullable();
            $table->boolean('enabled')->default(true)->index();
            $table->timestamps();
        });
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 100)->index();
            $table->string('sex', 16)->nullable();
            $table->unsignedTinyInteger('age')->nullable();
            $table->date('birthday')->nullable();
            $table->string('phone', 32)->nullable()->index();
            $table->string('source', 20)->default('unknown')->index();
            $table->foreignId('center_id')->nullable()->constrained('centers')->restrictOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->restrictOnDelete();
            $table->string('deal_status', 20)->default('lead')->index();
            $table->string('service_status', 20)->default('active')->index();
            $table->boolean('sms_opt_in')->default(false);
            $table->timestamp('sms_consent_at')->nullable();
            $table->date('status_on')->nullable();
            $table->date('deceased_on')->nullable();
            $table->text('status_reason')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['center_id','service_status']);
        });
        Schema::create('catalogs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->index();
            $table->string('name', 150);
            $table->string('category', 100)->nullable();
            $table->string('sub_category', 100)->nullable();
            $table->string('sample', 150)->nullable();
            $table->string('period_label', 100)->nullable();
            $table->string('unit', 32)->nullable();
            // Reserved for the configurable rule engine in batch 4.
            $table->string('followup_key', 40)->nullable();
            $table->boolean('enabled')->default(true);
            $table->unique(['kind','name']);
            $table->timestamps();
        });
        Schema::create('operation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->string('action', 80)->index();
            $table->json('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['operation_logs','catalogs','customers','staff','centers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
