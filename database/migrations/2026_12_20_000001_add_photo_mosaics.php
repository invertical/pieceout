<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Second project type: a photo mosaic. The creator uploads a reference photo plus a set of photos
 * (images or a zip); each tile gets the photo whose colour best matches that spot, tinted toward it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('type', 10)->default('paint')->after('slug'); // paint | photo
            $table->unsignedInteger('processing_total')->default(0);     // files waiting to be processed
            $table->unsignedInteger('processing_done')->default(0);
            $table->string('processing_note')->nullable();
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedTinyInteger('r');
            $table->unsignedTinyInteger('g');
            $table->unsignedTinyInteger('b');
            $table->string('original_name')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('tiles', function (Blueprint $table) {
            $table->foreignId('photo_id')->nullable()->after('image_path')->constrained('photos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tiles', fn (Blueprint $t) => $t->dropConstrainedForeignId('photo_id'));
        Schema::dropIfExists('photos');
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['type', 'processing_total', 'processing_done', 'processing_note']));
    }
};
