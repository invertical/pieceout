<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id(); // imported projects keep their old ProjectId
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description')->nullable(); // plain text, line breaks kept
            $table->unsignedSmallInteger('columns');
            $table->unsignedSmallInteger('rows');
            $table->unsignedSmallInteger('tile_length')->default(400); // px per tile in the full-size render
            $table->boolean('is_listed')->default(true);
            $table->boolean('participants_choose')->default(true); // may pick a tile, not only get a random one
            $table->boolean('color_adjust')->default(false);
            $table->string('join_password')->nullable(); // hashed; null = open to everyone
            $table->unsignedSmallInteger('max_tiles_per_person')->default(20);
            $table->unsignedSmallInteger('max_open_tiles_per_person')->default(5);
            $table->string('source_path')->nullable();
            $table->string('render_path')->nullable();      // full size
            $table->string('render_web_path')->nullable();  // max 2400 px
            $table->timestamp('rendered_at')->nullable();
            $table->unsignedSmallInteger('render_tile_count')->default(0); // tiles in the last render
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tiles', function (Blueprint $table) {
            $table->id(); // imported tiles keep their old ProjectImageId
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('col');
            $table->unsignedSmallInteger('row');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->string('image_path')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('added_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'row', 'col']);
            $table->index(['project_id', 'assigned_to']);
            $table->index(['project_id', 'added_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiles');
        Schema::dropIfExists('projects');
    }
};
