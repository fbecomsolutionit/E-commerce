<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Social channels on the chatbot tables (Facebook comments, Messenger,
 * WhatsApp) + the "needs a human" flags for the inbox.
 *
 * - chatbot_conversations.channel grows 8 → 16 chars: 'messenger' is 9.
 * - needs_human / ai_paused: a customer asked for a human — the thread
 *   sits at the top of the inbox and the AI stays quiet until staff
 *   resumes it.
 * - external_id: the id to reply to — a Facebook comment id, a Messenger
 *   sender id (PSID), or a WhatsApp id.
 * - chatbot_messages.source: 'ai' or 'manual' (a staff member's own reply).
 * - social_hidden_comments: Page comments the spam rule hid, so the owner
 *   can see them and un-hide a mistake.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatbot_conversations', function (Blueprint $table) {
            $table->string('channel', 16)->change();
            $table->boolean('needs_human')->default(false)->after('state');
            $table->boolean('ai_paused')->default(false)->after('needs_human');
            $table->string('external_id', 80)->nullable()->after('session_id');
            $table->index('external_id');
            $table->index('needs_human');
        });

        Schema::table('chatbot_messages', function (Blueprint $table) {
            $table->string('source', 16)->default('ai')->after('role');
        });

        Schema::table('chatbot_unanswered_questions', function (Blueprint $table) {
            $table->string('channel', 16)->change();
        });

        Schema::create('social_hidden_comments', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 16)->default('facebook');
            $table->string('comment_id', 80);
            $table->string('post_id', 80)->nullable();
            $table->string('author_name', 120)->nullable();
            $table->text('text')->nullable();
            $table->string('reason', 40)->default('spam');
            $table->timestamps();
            $table->unique(['platform', 'comment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_hidden_comments');

        Schema::table('chatbot_unanswered_questions', function (Blueprint $table) {
            $table->string('channel', 8)->change();
        });

        Schema::table('chatbot_messages', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::table('chatbot_conversations', function (Blueprint $table) {
            $table->dropIndex(['external_id']);
            $table->dropIndex(['needs_human']);
            $table->dropColumn(['needs_human', 'ai_paused', 'external_id']);
            $table->string('channel', 8)->change();
        });
    }
};
