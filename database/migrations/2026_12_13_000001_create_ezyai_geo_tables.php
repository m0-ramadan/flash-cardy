<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ezyai_frontend_domains')) {
            Schema::create('ezyai_frontend_domains', function (Blueprint $table) {
                $table->id();
                $table->string('project_key', 64)->unique(); // Enforces MAX 1 active frontend domain per project
                $table->string('installation_id', 64)->nullable();
                $table->string('frontend_url', 255);
                $table->string('normalized_origin', 255);
                $table->string('connection_status', 32)->default('NOT_TESTED');
                $table->string('verification_status', 32)->default('VERIFICATION_REQUIRED');
                $table->string('detected_framework', 48)->default('UNKNOWN');
                $table->string('final_resolved_url', 255)->nullable();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->boolean('ssl_status')->default(false);
                $table->unsignedInteger('response_time_ms')->nullable();
                $table->timestamp('last_test_at')->nullable();
                $table->timestamp('last_success_at')->nullable();
                $table->text('last_error')->nullable();
                $table->unsignedInteger('configuration_version')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ezyai_geo_audits')) {
            Schema::create('ezyai_geo_audits', function (Blueprint $table) {
                $table->id();
                $table->string('project_key', 64)->index();
                $table->string('frontend_domain', 255)->index();
                $table->string('status', 32)->default('AUDIT_QUEUED');
                $table->unsignedInteger('pages_discovered')->default(0);
                $table->unsignedInteger('pages_analyzed')->default(0);
                $table->unsignedTinyInteger('seo_readiness_score')->default(0);
                $table->unsignedTinyInteger('geo_readiness_score')->default(0);
                $table->json('findings_json')->nullable();
                $table->json('recommendations_json')->nullable();
                $table->unsignedInteger('ai_tokens_used')->default(0);
                $table->boolean('is_archived')->default(false);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ezyai_installed_modules')) {
            Schema::create('ezyai_installed_modules', function (Blueprint $table) {
                $table->id();
                $table->string('module_key', 64)->unique();
                $table->string('version', 32)->default('1.0.0-rc.34');
                $table->boolean('is_enabled')->default(true);
                $table->json('settings_json')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ezyai_installed_modules');
        Schema::dropIfExists('ezyai_geo_audits');
        Schema::dropIfExists('ezyai_frontend_domains');
    }
};
