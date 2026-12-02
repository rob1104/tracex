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
        Schema::create('facebook_friend_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evidence_text_import_id')->nullable()->constrained()->nullOnDelete();
            $table->string('friend_name', 191);
            $table->string('activity_type', 40);
            $table->dateTime('occurred_at');
            $table->char('source_fingerprint', 64)->unique();
            $table->unsignedInteger('source_line')->nullable();
            $table->text('activity_text');
            $table->index(['profile_id', 'occurred_at']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('facebook_friend_activities');
    }
};
