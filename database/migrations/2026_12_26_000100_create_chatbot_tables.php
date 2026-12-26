<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storefront AI chatbot (text + voice call) and its self-learning data:
 * - chatbot_conversations: one row per browser session (text or voice), with the
 *   order it produced and the slot-filling state while an order is being collected.
 * - chatbot_messages: every turn, so the owner can read a chat and the bot can
 *   remember earlier turns. Products shown in a reply are kept with the message.
 * - chatbot_knowledge: owner-written Q&A pairs / shop facts the bot answers from.
 * - chatbot_unanswered_questions: questions the bot could not answer, so the owner
 *   can add the missing answer ("শেখার তালিকা"). No model is ever trained on these.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatbot_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 40)->unique();
            $table->string('channel', 8)->default('text');          // text | voice
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 20)->nullable();
            $table->string('state', 24)->default('idle');           // idle | collecting | awaiting_otp
            $table->json('state_data')->nullable();                 // order slots / pending order
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamps();

            $table->index(['channel', 'created_at']);
            $table->index('customer_phone');
        });

        Schema::create('chatbot_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chatbot_conversations')->cascadeOnDelete();
            $table->string('role', 12);                             // user | assistant
            $table->text('content');
            $table->json('products')->nullable();                   // [{slug, name, price, url}] shown with the reply
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('chatbot_knowledge', function (Blueprint $table) {
            $table->id();
            $table->string('question', 500);
            $table->text('answer');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        Schema::create('chatbot_unanswered_questions', function (Blueprint $table) {
            $table->id();
            $table->string('question', 500); // no index: 500 chars in utf8mb4 (2000 bytes) fails on old MySQL (ERROR 1071)
            $table->string('channel', 8)->default('text');          // text | voice
            $table->unsignedInteger('times_asked')->default(1);
            $table->boolean('resolved')->default(false);
            $table->timestamp('last_asked_at')->nullable();
            $table->timestamps();

            $table->index(['resolved', 'times_asked']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_unanswered_questions');
        Schema::dropIfExists('chatbot_knowledge');
        Schema::dropIfExists('chatbot_messages');
        Schema::dropIfExists('chatbot_conversations');
    }
};
