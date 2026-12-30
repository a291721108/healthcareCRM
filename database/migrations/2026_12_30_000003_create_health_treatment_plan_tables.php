<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customer_projects',function(Blueprint $t){
            $t->id();
            $t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $t->foreignId('catalog_id')->constrained('catalogs')->restrictOnDelete();
            $t->foreignId('health_record_id')->nullable()->constrained('health_records')->restrictOnDelete();
            $t->foreignId('staff_id')->nullable()->constrained('staff')->restrictOnDelete();
            $t->string('project_name',150);
            $t->string('business_category',100)->nullable();
            $t->date('confirmed_on');
            $t->date('purchased_on')->nullable();
            $t->date('start_on')->nullable();
            $t->string('confirmed_by',100)->nullable();
            $t->text('scheme');
            $t->decimal('quantity',18,8)->nullable();
            $t->string('unit',50)->nullable();
            $t->unsignedSmallInteger('planned_count');
            $t->string('schedule_mode',20);
            $t->unsignedSmallInteger('interval_days')->nullable();
            $t->string('status',20)->default('pending');
            $t->string('status_reason',500)->nullable();
            $t->timestamp('status_changed_at')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['customer_id','status']);
        });
        Schema::create('service_plans',function(Blueprint $t){
            $t->id();
            $t->foreignId('customer_project_id')->constrained('customer_projects')->restrictOnDelete();
            $t->unsignedSmallInteger('sequence');
            $t->date('original_planned_on')->nullable();
            $t->time('original_planned_time')->nullable();
            $t->date('planned_on')->nullable();
            $t->time('planned_time')->nullable();
            $t->string('status',20)->default('pending');
            $t->unsignedInteger('revision_count')->default(0);
            $t->date('actual_on')->nullable();
            $t->time('actual_time')->nullable();
            $t->text('completion_note')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('canceled_at')->nullable();
            $t->string('cancel_reason',500)->nullable();
            $t->timestamps();
            $t->unique(['customer_project_id','sequence'],'service_plan_project_sequence_unique');
            $t->index(['status','planned_on']);
        });
        Schema::create('health_project_events',function(Blueprint $t){
            $t->id();
            $t->foreignId('customer_project_id')->constrained('customer_projects')->restrictOnDelete();
            $t->foreignId('service_plan_id')->nullable()->constrained('service_plans')->restrictOnDelete();
            $t->string('type',50);
            $t->string('reason',500)->nullable();
            $t->json('changes')->nullable();
            $t->timestamps();
        });
        Schema::create('health_project_attachments',function(Blueprint $t){
            $t->id();
            $t->foreignId('customer_project_id')->constrained('customer_projects')->restrictOnDelete();
            $t->string('original_name',255);
            $t->string('path',255)->unique();
            $t->string('mime',100);
            $t->unsignedBigInteger('size');
            $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach(['health_project_attachments','health_project_events','service_plans','customer_projects'] as $table)
            Schema::dropIfExists($table);
    }
};
