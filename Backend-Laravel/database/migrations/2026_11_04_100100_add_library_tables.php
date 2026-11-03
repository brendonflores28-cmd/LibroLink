<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Full-copy PDF, NLP keywords, access holds, ask-PDF chats, audit trail and login sessions.
     */
    public function up(): void
    {
        Schema::table('records', function (Blueprint $table) {
            $table->text('summary')->nullable()->after('abstract');
            $table->string('file_path')->nullable()->after('summary');
            $table->string('index_status', 20)->default('none')->after('file_path');
        });

        Schema::create('keywords', function (Blueprint $table) {
            $table->id();
            $table->string('word', 100)->unique();
            $table->timestamps();
        });

        Schema::create('record_keywords', function (Blueprint $table) {
            $table->foreignId('record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('keyword_id')->constrained()->cascadeOnDelete();
            $table->decimal('weight', 6, 4)->default(0);
            $table->primary(['record_id', 'keyword_id']);
        });

        Schema::create('access_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->date('ends_on');
            $table->string('status', 20)->default('pending'); // pending, approved, rejected, released
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('record_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_session_id')->constrained()->cascadeOnDelete();
            $table->text('question');
            $table->longText('answer');
            $table->json('sources')->nullable();
            $table->boolean('answered_by_llm')->default(false);
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 50)->index();
            $table->nullableMorphs('subject');
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('user_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_id', 64)->unique(); // the JWT "jti" claim
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable(); // logout, revoked
            $table->timestamps();
            $table->index(['user_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        foreach (['user_sessions', 'activity_logs', 'chat_messages', 'chat_sessions', 'access_holds', 'record_keywords', 'keywords'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('records', fn (Blueprint $table) => $table->dropColumn(['summary', 'file_path', 'index_status']));
    }
};
