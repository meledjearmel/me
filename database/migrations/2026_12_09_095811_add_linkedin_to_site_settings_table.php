<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->text('linkedin_access_token')->nullable();
            $table->timestamp('linkedin_token_expires_at')->nullable();
            $table->string('linkedin_author_urn')->nullable();
            $table->string('linkedin_name')->nullable();
            $table->boolean('linkedin_auto')->default(false);
            $table->timestamp('linkedin_auto_since')->nullable();
            $table->string('linkedin_locale', 5)->default('fr');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn([
                'linkedin_access_token',
                'linkedin_token_expires_at',
                'linkedin_author_urn',
                'linkedin_name',
                'linkedin_auto',
                'linkedin_auto_since',
                'linkedin_locale',
            ]);
        });
    }
};
