<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('health_records', function(Blueprint $t){
            $t->id();
            $t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $t->foreignId('catalog_id')->nullable()->constrained('catalogs')->restrictOnDelete();
            $t->string('title',150);
            $t->date('report_date');
            $t->date('test_date')->nullable();
            $t->string('source',20);
            $t->string('institution',180)->nullable();
            $t->string('result_label',30)->default('pending');
            $t->text('history')->nullable();
            $t->text('physical_condition')->nullable();
            $t->text('abnormal_summary')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['customer_id','report_date']);
        });
        Schema::create('health_indicators',function(Blueprint $t){
            $t->id();
            $t->string('code',64)->unique();
            $t->string('name',150);
            $t->string('category',100)->nullable();
            $t->string('aliases',500)->nullable();
            $t->string('suggested_unit',50)->nullable();
            $t->boolean('enabled')->default(true)->index();
            $t->timestamps();
        });
        Schema::create('health_report_items',function(Blueprint $t){
            $t->id();
            $t->foreignId('health_record_id')->constrained('health_records')->restrictOnDelete();
            $t->foreignId('indicator_id')->constrained('health_indicators')->restrictOnDelete();
            $t->string('raw_name',150)->nullable();
            $t->string('raw_result',255);
            $t->decimal('numeric_value',18,8)->nullable();
            $t->string('unit',50)->default('');
            $t->string('unit_key',64);
            $t->decimal('reference_low',18,8)->nullable();
            $t->decimal('reference_high',18,8)->nullable();
            $t->string('reference_text',255)->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->unique(['health_record_id','indicator_id','unit_key'],'health_item_record_indicator_unit_unique');
        });
        Schema::create('health_report_item_revisions',function(Blueprint $t){
            $t->id();
            $t->foreignId('item_id')->constrained('health_report_items')->restrictOnDelete();
            $t->json('previous_data');
            $t->string('reason',500);
            $t->timestamps();
        });
        Schema::create('health_record_revisions',function(Blueprint $t){
            $t->id();
            $t->foreignId('health_record_id')->constrained('health_records')->restrictOnDelete();
            $t->json('previous_data');
            $t->string('reason',500);
            $t->timestamps();
        });
        Schema::create('health_attachments',function(Blueprint $t){
            $t->id();
            $t->foreignId('health_record_id')->constrained('health_records')->restrictOnDelete();
            $t->string('original_name',255);
            $t->string('path',255)->unique();
            $t->string('mime',100);
            $t->unsignedBigInteger('size');
            $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach(['health_attachments','health_record_revisions','health_report_item_revisions','health_report_items','health_indicators','health_records'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
