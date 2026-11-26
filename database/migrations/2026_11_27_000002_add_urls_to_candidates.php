<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The web pages that listed a candidate, so we can read them once the owner picks it. */
    public function up(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->json('urls')->nullable()->after('evidence');
        });
    }

    public function down(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->dropColumn('urls');
        });
    }
};
