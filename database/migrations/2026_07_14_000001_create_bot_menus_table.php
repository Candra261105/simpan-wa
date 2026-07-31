<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bot_menus')) {
            return;
        }

        Schema::create('bot_menus', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('title', 255);
            $table->string('trigger_key', 100)->nullable();
            $table->enum('reply_type', ['text', 'menu', 'action'])->default('text');
            $table->text('reply_content')->nullable();
            $table->string('action', 100)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('parent_id')->references('id')->on('bot_menus')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_menus');
    }
};
