<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per website being built. ULID keys keep URLs unguessable.
        Schema::create('projects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('business_name', 160);
            $table->string('city', 100);
            // draft -> ingesting -> choosing_business -> business_confirmed -> (facts, site …)
            $table->string('status', 32)->default('draft')->index();
            // idle | running | done | ai_unavailable | failed
            $table->string('finder_status', 32)->default('idle');
            $table->text('finder_message')->nullable();
            $table->text('finder_notes')->nullable();
            $table->unsignedBigInteger('selected_candidate_id')->nullable();
            $table->timestamps();
        });

        // Everything the owner gave us, plus what we found ourselves (web search).
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('project_id')->constrained()->cascadeOnDelete();
            // link | file | owner | search
            $table->string('origin', 16);
            // website | instagram | facebook | google_business | social | pdf | spreadsheet | image | text | owner_note | web_search
            $table->string('kind', 32);
            $table->string('url', 2048)->nullable();
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            // pending | processing | done | limited | blocked | failed
            $table->string('status', 16)->default('pending')->index();
            $table->text('status_message')->nullable();
            $table->longText('content')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->json('meta')->nullable();
            // Suspicious content found while reading (e.g. hidden instructions to an AI).
            $table->json('flags')->nullable();
            $table->timestamps();
        });

        // Possible real-world businesses that match the name + city.
        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('project_id')->constrained()->cascadeOnDelete();
            // search | owner_sources | manual
            $table->string('origin', 16);
            $table->string('name');
            $table->string('address', 500)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('website', 500)->nullable();
            $table->string('category', 160)->nullable();
            $table->text('evidence')->nullable();
            $table->json('signals')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Audit log of every AI request, so failures are visible and debuggable.
        Schema::create('ai_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 64);
            $table->string('model', 64);
            $table->string('status', 16); // ok | error
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->unsignedInteger('prompt_chars')->default(0);
            $table->mediumText('response')->nullable();
            $table->json('usage')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_calls');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('sources');
        Schema::dropIfExists('projects');
    }
};
