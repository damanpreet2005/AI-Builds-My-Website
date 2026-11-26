<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('theme', 24);            // warm | clean | bold | classic
            $table->string('hero_style', 16);       // photo | split | text
            $table->string('accent', 9)->nullable(); // hex override
            $table->string('status', 16)->default('draft'); // draft | published
            $table->timestamp('published_at')->nullable();
            // idle | running | done | ai_unavailable | failed
            $table->string('generator_status', 24)->default('idle');
            $table->text('generator_message')->nullable();
            $table->timestamps();
        });

        // Each section is stored on its own, so it can be edited or regenerated alone.
        Schema::create('site_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24);  // hero | about | menu | services | highlights | gallery | hours | contact
            $table->unsignedSmallInteger('position');
            $table->boolean('visible')->default(true);
            $table->json('content');      // the words only; facts are pulled live from the facts table
            $table->string('written_by', 16); // ai | fallback | owner
            $table->json('notes')->nullable(); // why AI text was rejected, etc.
            $table->timestamps();
            $table->unique(['site_id', 'type']);
        });

        // Snapshot before every change, for undo.
        Schema::create('site_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 120);
            $table->json('snapshot');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_versions');
        Schema::dropIfExists('site_sections');
        Schema::dropIfExists('sites');
    }
};
