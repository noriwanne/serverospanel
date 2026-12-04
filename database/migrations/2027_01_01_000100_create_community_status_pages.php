<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_status_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('slug', 60)->unique();
            $table->string('title', 80);
            $table->string('description', 280)->nullable();
            $table->boolean('enabled');
            $table->json('status_page_ids');
            $table->timestamps();
        });

        Schema::table('workspace_domains', function (Blueprint $table) {
            $table->foreignId('community_status_page_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('ownership_token', 48)->nullable();
        });
    }

    public function down(): void
    {
        DB::table('workspace_domains')->where('purpose', 'status-host')->delete();

        Schema::table('workspace_domains', function (Blueprint $table) {
            $table->dropConstrainedForeignId('community_status_page_id');
            $table->dropColumn('ownership_token');
        });

        Schema::dropIfExists('community_status_pages');
    }
};
