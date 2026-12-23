<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_publications', function (Blueprint $table) {
            $table->id();
            $table->string('network', 20);
            $table->nullableMorphs('publishable');
            $table->string('locale', 5)->default('fr');
            $table->text('body');
            $table->string('link', 500)->nullable();
            $table->string('status', 20)->index();
            $table->string('source', 20);
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('published_at')->nullable();
            $table->string('external_id')->nullable();
            $table->string('external_url', 500)->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_publications');
    }
};
