<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
    public function up(): void
    {
        Schema::table('customer_projects',function(Blueprint $t){
            $t->string('appointment_target',12)->default('staff');
            $t->time('appointment_send_time')->nullable();
        });
        Schema::create('health_sms_settings',function(Blueprint $t){
            $t->id();$t->boolean('auto_enabled')->default(false);$t->string('auto_mode',12)->nullable();
            $t->time('appointment_time')->default('09:00:00');$t->time('followup_time')->default('09:00:00');
            $t->string('signature_name',80)->nullable();
            foreach(['appointment_customer','appointment_staff','followup_customer','followup_staff'] as $key)$t->string($key.'_template',80)->nullable();
            $t->unsignedTinyInteger('max_attempts')->default(3);$t->unsignedSmallInteger('retry_minutes')->default(15);
            $t->unsignedInteger('revision')->default(1);$t->timestamps();
        });
        DB::table('health_sms_settings')->insert(['id'=>1,'created_at'=>now(),'updated_at'=>now()]);
        Schema::create('health_sms_notices',function(Blueprint $t){
            $t->id();$t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $t->string('business_key',64)->unique();$t->string('mode',12);
            $t->string('kind',20);$t->string('recipient',12);$t->string('phone',16)->nullable();
            $t->date('notice_on');$t->time('send_time');$t->string('status',25)->default('pending');
            $t->json('items');$t->json('extra_items')->nullable();
            $t->boolean('manual_cancel')->default(false);$t->boolean('manual_only')->default(false);
            $t->string('reason',500)->nullable();$t->unsignedTinyInteger('attempt_count')->default(0);
            $t->timestamp('next_attempt_at')->nullable();$t->timestamp('reserved_at')->nullable();
            $t->timestamp('submitted_at')->nullable();$t->timestamp('delivered_at')->nullable();
            $t->string('provider_task_id',100)->nullable()->unique();$t->string('provider_code',80)->nullable();
            $t->timestamp('last_report_at')->nullable();$t->timestamps();
            $t->index(['mode','status','notice_on']);$t->index(['customer_id','mode','notice_on']);
        });
        Schema::create('health_sms_attempts',function(Blueprint $t){
            $t->id();$t->foreignId('notice_id')->constrained('health_sms_notices')->restrictOnDelete();
            $t->unsignedTinyInteger('attempt_no');$t->string('tag',36)->unique();
            $t->string('status',25);$t->string('template_id',80)->nullable();$t->json('params')->nullable();
            $t->string('phone_masked',20)->nullable();$t->string('provider_task_id',100)->nullable();$t->string('provider_code',80)->nullable();
            $t->string('reason',500)->nullable();$t->timestamps();$t->unique(['notice_id','attempt_no']);
        });
        Schema::create('health_sms_events',function(Blueprint $t){
            $t->id();$t->foreignId('notice_id')->constrained('health_sms_notices')->restrictOnDelete();
            $t->string('type',40);$t->string('reason',500)->nullable();$t->json('changes')->nullable();$t->timestamps();
        });
    }
    public function down(): void
    {
        foreach(['health_sms_events','health_sms_attempts','health_sms_notices','health_sms_settings'] as $t)Schema::dropIfExists($t);
        Schema::table('customer_projects',fn(Blueprint $t)=>$t->dropColumn(['appointment_target','appointment_send_time']));
    }
};
