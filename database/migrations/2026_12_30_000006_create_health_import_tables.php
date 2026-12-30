<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('health_customer_imports',function(Blueprint $t){
            $t->id();$t->uuid('token')->unique();$t->string('session_hash',64);
            $t->longText('payload')->nullable();$t->json('summary')->nullable();
            $t->timestamp('expires_at')->index();$t->timestamp('completed_at')->nullable();$t->timestamps();
        });
        Schema::create('health_import_guard',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();});
        DB::table('health_import_guard')->insert(['id'=>1]);
        Schema::table('service_records',fn(Blueprint $t)=>$t->index(['outbound_status','outbound_on'],'health_outbound_status_date'));
    }
    public function down(): void
    {
        Schema::table('service_records',fn(Blueprint $t)=>$t->dropIndex('health_outbound_status_date'));
        Schema::dropIfExists('health_customer_imports');
        Schema::dropIfExists('health_import_guard');
    }
};
