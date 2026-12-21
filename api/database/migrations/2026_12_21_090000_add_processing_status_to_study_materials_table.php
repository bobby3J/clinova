<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            // Null means "nothing to convert, or conversion already finished" —
            // only a Slides upload that isn't already a PDF ever sets this to
            // Pending, via ConvertSlideToPdfJob. See ProcessingStatus's docblock.
            $table->string('processing_status')->nullable()->after('file_path');
            $table->text('processing_error')->nullable()->after('processing_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            $table->dropColumn(['processing_status', 'processing_error']);
        });
    }
};
