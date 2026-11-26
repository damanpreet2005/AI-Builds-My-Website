<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // idle | running | done | ai_unavailable | failed
            $table->string('facts_status', 32)->default('idle')->after('finder_notes');
            $table->text('facts_message')->nullable()->after('facts_status');
            $table->json('facts_stats')->nullable()->after('facts_message');
        });

        // Every fact is tied to where it came from. Nothing reaches the website without a source or the owner's word.
        Schema::create('facts', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            // name | category | description | address | phone | email | whatsapp | hours | founded_year | price_range
            // service | menu_item | highlight | payment_method | area_served | social | photo
            $table->string('field', 32)->index();
            $table->text('value');
            $table->json('data')->nullable();       // item name/price/currency, photo category, etc.
            $table->text('quote')->nullable();      // exact words in the source that back this fact
            // ai | rule | business | owner
            $table->string('origin', 16);
            // pending (awaiting an answer) | accepted | rejected
            $table->string('status', 16)->default('pending')->index();
            $table->string('norm', 255)->nullable()->index(); // normalized value for grouping
            $table->timestamps();
        });

        // Things only the owner can settle: disagreements and gaps.
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);           // conflict | missing
            $table->string('field', 32);
            $table->string('item_key')->nullable();
            $table->string('prompt');
            $table->text('help')->nullable();
            $table->json('options')->nullable();  // [{value, fact_ids, sources:[{title, quote}]}]
            $table->boolean('multiple')->default(false);
            $table->string('status', 16)->default('open')->index(); // open | answered | skipped
            $table->json('answer')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
        Schema::dropIfExists('facts');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['facts_status', 'facts_message', 'facts_stats']);
        });
    }
};
