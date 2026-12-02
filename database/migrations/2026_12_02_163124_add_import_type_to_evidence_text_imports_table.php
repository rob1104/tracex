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
        Schema::table('evidence_text_imports', function (Blueprint $table) {
            $table->string('import_type', 16)->default('evidence')->after('profile_id')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('evidence_text_imports', function (Blueprint $table) {
            $table->dropIndex(['import_type']);
            $table->dropColumn('import_type');
        });
    }
};
