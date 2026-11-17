<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * System-wide (global) settings and per-user preferences.
     * A null user_id marks a global setting; the owner's id marks a personal one.
     * Values are stored as JSON so booleans, numbers and strings all fit one column.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            // null = global setting, otherwise the owner of the preference
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->json('value')->nullable();
            $table->timestamps();

            // One value per (owner, key). For global rows (user_id null) the app keeps
            // a single row with updateOrCreate, since most engines treat NULL keys as
            // distinct and do not enforce uniqueness for them.
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
