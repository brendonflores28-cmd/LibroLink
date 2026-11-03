<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Library roles: user (default), faculty or librarian. Managers keep the is_manager flag.
     * is_active lets a manager deactivate an account; daily_question_limit caps ask-PDF questions.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->after('is_manager');
            $table->boolean('is_active')->default(true)->after('role');
            $table->unsignedSmallInteger('daily_question_limit')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active', 'daily_question_limit']);
        });
    }
};
