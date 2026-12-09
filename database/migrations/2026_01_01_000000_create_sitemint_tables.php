<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email')->unique();$t->string('password');$t->rememberToken();$t->timestamps();});
 Schema::create('businesses',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('name')->nullable();$t->string('city')->nullable();$t->text('description')->nullable();$t->json('selected_identity_json')->nullable();$t->json('metadata_json')->nullable();$t->string('workflow_status')->default('DRAFT');$t->string('progress')->nullable();$t->text('error_message')->nullable();$t->timestamps();});
 Schema::create('sources',function(Blueprint $t){$t->id();$t->foreignId('business_id')->constrained()->cascadeOnDelete();$t->string('type');$t->text('url')->nullable();$t->string('file_path')->nullable();$t->longText('extracted_content')->nullable();$t->json('metadata_json')->nullable();$t->string('status')->default('Pending');$t->text('error_message')->nullable();$t->timestamps();});
 Schema::create('business_facts',function(Blueprint $t){$t->id();$t->foreignId('business_id')->constrained()->cascadeOnDelete();$t->string('fact_key');$t->json('value_json');$t->text('normalized_value');$t->json('evidence_json');$t->string('status')->default('EXTRACTED');$t->timestamp('confirmed_at')->nullable();$t->timestamps();$t->index(['business_id','fact_key']);});
 Schema::create('conflicts',function(Blueprint $t){$t->id();$t->foreignId('business_id')->constrained()->cascadeOnDelete();$t->string('fact_key');$t->json('candidate_values_json');$t->text('question');$t->json('resolution_json')->nullable();$t->string('status')->default('OPEN');$t->timestamps();});
 Schema::create('websites',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();$t->string('name');$t->string('slug')->unique();$t->string('publication_status')->default('draft');$t->json('draft_content_json')->nullable();$t->json('published_content_json')->nullable();$t->timestamp('published_at')->nullable();$t->unsignedInteger('revision')->default(1);$t->timestamps();});
 Schema::create('media',function(Blueprint $t){$t->id();$t->foreignId('business_id')->constrained()->cascadeOnDelete();$t->foreignId('website_id')->nullable()->constrained()->nullOnDelete();$t->string('storage_path');$t->string('mime_type');$t->string('alt_text')->default('Business image');$t->string('visibility')->default('private');$t->timestamps();});
 Schema::create('sessions',function(Blueprint $t){$t->string('id')->primary();$t->foreignId('user_id')->nullable()->index();$t->string('ip_address',45)->nullable();$t->text('user_agent')->nullable();$t->longText('payload');$t->integer('last_activity')->index();});
 Schema::create('jobs',function(Blueprint $t){$t->id();$t->string('queue')->index();$t->longText('payload');$t->unsignedTinyInteger('attempts');$t->unsignedInteger('reserved_at')->nullable();$t->unsignedInteger('available_at');$t->unsignedInteger('created_at');});
 Schema::create('failed_jobs',function(Blueprint $t){$t->id();$t->string('uuid')->unique();$t->text('connection');$t->text('queue');$t->longText('payload');$t->longText('exception');$t->timestamp('failed_at')->useCurrent();});
 }
 public function down():void {foreach(['failed_jobs','jobs','sessions','media','websites','conflicts','business_facts','sources','businesses','users'] as $table)Schema::dropIfExists($table);}
};
