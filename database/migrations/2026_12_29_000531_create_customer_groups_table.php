<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer groups (Phase B1) + promo SMS campaigns (feature 30).
 *
 * - customer_groups: owner-defined groups (e.g. VIP, Wholesale). An optional
 *   auto-rule fills the group from customer behaviour; manual assignment
 *   always works alongside it, and the old fixed filters in
 *   CustomerDirectory stay untouched.
 * - customer_group_members: pivot, added_by manual|auto.
 * - sms_campaigns / sms_campaign_recipients: one campaign = one group + one
 *   message, sent in cap-aware batches (see SendSmsCampaign). Recipients are
 *   snapshotted at send time, so the group can change while a campaign runs.
 * - sms_messages.sms_campaign_id: campaign reference on every promo SMS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('color', 7)->default('#065F46');
            $table->string('description', 255)->nullable();
            // none | delivered_min (N+ delivered orders) | spent_min (spent ≥ ৳N)
            // | never_ordered | new_this_month. Null/empty = manual only.
            $table->string('rule_type', 20)->nullable();
            $table->unsignedInteger('rule_value')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('customer_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('added_by', 10)->default('manual'); // manual | auto
            $table->timestamps();

            $table->unique(['customer_group_id', 'customer_id']);
            $table->index('customer_id');
        });

        Schema::create('sms_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_name', 80); // snapshot, so the campaign survives a deleted group
            $table->string('name', 120);
            $table->text('body'); // ≤ 300 chars, same limit as a manual staff SMS
            $table->string('status', 16)->default('draft'); // draft | scheduled | sending | sent | cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('sms_campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sms_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 11);
            $table->string('status', 16)->default('pending'); // pending | sent | skipped | failed
            $table->string('skip_reason', 120)->nullable();
            $table->foreignId('sms_message_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['sms_campaign_id', 'phone']);
            $table->index(['sms_campaign_id', 'status']);
        });

        Schema::table('sms_messages', function (Blueprint $table) {
            $table->foreignId('sms_campaign_id')->nullable()->after('order_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', fn (Blueprint $t) => $t->dropConstrainedForeignId('sms_campaign_id'));
        Schema::dropIfExists('sms_campaign_recipients');
        Schema::dropIfExists('sms_campaigns');
        Schema::dropIfExists('customer_group_members');
        Schema::dropIfExists('customer_groups');
    }
};
