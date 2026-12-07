<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Certificates are now rendered from a Blade template, so each module keeps
     * an optional background image instead of a Google Slides template ID.
     */
    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table) {
            $table->string('certificate_background_path')->nullable()->after('is_published');
        });

        Schema::table('modules', function (Blueprint $table) {
            $table->dropColumn('google_slides_template_id');
        });
    }

    public function down(): void
    {
        Schema::table('modules', function (Blueprint $table) {
            $table->string('google_slides_template_id')->nullable()->after('is_published');
        });

        Schema::table('modules', function (Blueprint $table) {
            $table->dropColumn('certificate_background_path');
        });
    }
};
