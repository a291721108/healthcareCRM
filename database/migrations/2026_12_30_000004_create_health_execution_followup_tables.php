<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
    public function up(): void
    {
        Schema::table('customers',function(Blueprint $t){$t->boolean('followup_hold')->default(false);});
        DB::table('customers')->where('service_status','!=','active')->update(['followup_hold'=>true]);
        Schema::table('health_records',function(Blueprint $t){$t->string('result_tag',100)->nullable();});
        Schema::create('service_records',function(Blueprint $t){
            $t->id();
            $t->foreignId('service_plan_id')->unique()->constrained('service_plans')->restrictOnDelete();
            $t->foreignId('customer_project_id')->constrained('customer_projects')->restrictOnDelete();
            $t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $t->foreignId('center_id')->nullable()->constrained('centers')->restrictOnDelete();
            $t->string('outbound_status',20)->default('none');
            $t->date('outbound_on')->nullable()->index();$t->time('pickup_time')->nullable();
            $t->string('cell_type',150)->nullable();$t->decimal('outbound_quantity',18,8)->nullable();$t->string('outbound_unit',50)->nullable();
            $t->string('sample_source',200)->nullable();$t->text('cell_scheme')->nullable();$t->text('outbound_note')->nullable();$t->timestamp('issued_at')->nullable();
            $t->string('actual_service_name',150)->nullable();$t->string('infusion_method',100)->nullable();$t->string('location',200)->nullable();
            $t->decimal('actual_quantity',18,8)->nullable();$t->string('actual_unit',50)->nullable();$t->text('actual_note')->nullable();
            $t->timestamp('execution_confirmed_at')->nullable();$t->timestamps();
        });
        // Existing confirmed plans are traceable without inventing actual quantities or issue dates.
        DB::table('service_plans as s')->join('customer_projects as p','p.id','=','s.customer_project_id')
            ->where('s.status','completed')->select('s.id','s.customer_project_id','p.customer_id','s.completed_at')
            ->orderBy('s.id')->chunk(200,function($rows){
                $records=[];foreach($rows as $row)$records[]=['service_plan_id'=>$row->id,'customer_project_id'=>$row->customer_project_id,
                    'customer_id'=>$row->customer_id,'outbound_status'=>'none','execution_confirmed_at'=>$row->completed_at,
                    'created_at'=>now(),'updated_at'=>now()];
                if($records)DB::table('service_records')->insert($records);
            });
        Schema::create('service_record_events',function(Blueprint $t){
            $t->id();$t->foreignId('service_record_id')->constrained('service_records')->restrictOnDelete();
            $t->string('type',40);$t->string('reason',500)->nullable();$t->json('changes')->nullable();$t->timestamps();
        });
        Schema::create('followup_rules',function(Blueprint $t){
            $t->id();$t->string('code',64)->unique();$t->string('name',150);$t->string('trigger',40);
            $t->string('category',100)->nullable();$t->foreignId('catalog_id')->nullable()->constrained('catalogs')->restrictOnDelete();
            $t->string('customer_source',20)->nullable();$t->string('deal_condition',20)->default('converted');
            $t->string('result_label',30)->nullable();$t->string('result_tag',100)->nullable();
            $t->string('pattern',20);$t->json('offsets')->nullable();$t->unsignedSmallInteger('delay_days')->default(0);
            $t->unsignedSmallInteger('interval_value')->nullable();$t->string('interval_unit',10)->nullable();$t->boolean('after_interval')->default(false);$t->unsignedTinyInteger('weekday')->nullable();
            $t->unsignedInteger('max_occurrences')->nullable();$t->date('stop_on')->nullable();$t->boolean('stop_on_project_end')->default(false);
            $t->string('target',20)->default('staff');$t->time('send_time')->nullable();
            $t->string('exclusive_group',50)->nullable();$t->text('note')->nullable();
            $t->boolean('enabled')->default(false);$t->boolean('pending_rebuild')->default(false);$t->unsignedInteger('revision')->default(1);$t->timestamps();
        });
        Schema::create('followups',function(Blueprint $t){
            $t->id();$t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $t->foreignId('customer_project_id')->nullable()->constrained('customer_projects')->restrictOnDelete();
            $t->foreignId('service_plan_id')->nullable()->constrained('service_plans')->restrictOnDelete();
            $t->foreignId('health_record_id')->nullable()->constrained('health_records')->restrictOnDelete();
            $t->foreignId('rule_id')->nullable()->constrained('followup_rules')->restrictOnDelete();
            $t->foreignId('staff_id')->nullable()->constrained('staff')->restrictOnDelete();
            $t->string('title',150);$t->string('source_type',20)->default('manual');$t->unsignedBigInteger('source_id')->nullable();
            $t->unsignedInteger('occurrence')->nullable();$t->string('business_key',64)->nullable()->index();$t->string('active_key',64)->nullable()->unique();
            $t->unsignedInteger('rule_revision')->nullable();$t->date('anchor_on')->nullable();
            $t->date('due_on');$t->string('target',20);$t->time('send_time')->nullable();$t->string('status',20)->default('pending');
            $t->boolean('manual_override')->default(false);$t->text('note')->nullable();$t->timestamp('completed_at')->nullable();
            $t->timestamp('canceled_at')->nullable();$t->string('cancel_reason',500)->nullable();$t->timestamps();
            $t->index(['status','due_on']);$t->index(['rule_id','customer_id']);
        });
        Schema::create('followup_records',function(Blueprint $t){
            $t->id();$t->foreignId('followup_id')->constrained('followups')->restrictOnDelete();$t->foreignId('staff_id')->nullable()->constrained('staff')->restrictOnDelete();
            $t->string('request_key',36)->unique();$t->date('communicated_on');$t->time('communicated_time')->nullable();$t->string('method',30);
            $t->text('feelings')->nullable();$t->text('body_response')->nullable();$t->text('outcome');$t->date('next_on')->nullable();$t->text('note')->nullable();$t->boolean('completed')->default(false);$t->timestamps();
        });
        Schema::create('followup_events',function(Blueprint $t){
            $t->id();$t->foreignId('followup_id')->constrained('followups')->restrictOnDelete();$t->string('type',40);$t->string('reason',500)->nullable();$t->json('changes')->nullable();$t->timestamps();
        });
    }
    public function down(): void
    {
        foreach(['followup_events','followup_records','followups','followup_rules','service_record_events','service_records'] as $table)Schema::dropIfExists($table);
        Schema::table('health_records',fn(Blueprint $t)=>$t->dropColumn('result_tag'));
        Schema::table('customers',fn(Blueprint $t)=>$t->dropColumn('followup_hold'));
    }
};
