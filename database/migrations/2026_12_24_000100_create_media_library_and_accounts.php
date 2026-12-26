<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Media library, expenses and profit (D-064):
 * - media_files: one row per uploaded photo or video (all its sizes), filled from the storage folder
 * - expenses: what the shop spends besides buying products
 * - order_items.unit_cost: the buying price at the time of the order, so later price changes keep old profits right
 * - new permissions media.manage, reports.profit and expenses.manage
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_files', function (Blueprint $table) {
            $table->id();
            $table->char('code', 20)->unique();                     // the random part of the file name
            $table->string('disk', 30);
            $table->string('folder', 40)->index();                  // products, banners, library…
            $table->string('kind', 8)->default('image');            // image | video
            $table->string('name', 200);
            $table->string('alt', 200)->nullable();
            $table->string('path');                                 // the largest file
            $table->json('files');                                  // {"large": "…", "thumb": "…"}
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedBigInteger('bytes')->default(0);        // all sizes together
            $table->unsignedInteger('used_count')->default(0);      // refreshed with every scan
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['used_count', 'created_at']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('spent_on')->index();
            $table->string('category', 24)->index();
            $table->unsignedBigInteger('amount');                   // poisha
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_cost')->nullable()->after('unit_price');
        });

        // Orders from before this update: the best guess is the buying price saved on the product today.
        DB::statement('UPDATE order_items i LEFT JOIN products p ON p.id = i.product_id LEFT JOIN product_variants v ON v.id = i.product_variant_id
            SET i.unit_cost = COALESCE(v.cost_price, p.cost_price) WHERE i.unit_cost IS NULL');

        app(AccessManager::class)->syncCatalogue();
        $give = fn (string $having, array $permissions) => Role::query()->whereHas('permissions', fn ($q) => $q->where('name', $having))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permissions));
        $give('products.edit', ['media.manage']);
        $give('content.manage', ['media.manage']);
        $give('settings.manage', ['reports.profit', 'expenses.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('unit_cost'));
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('media_files');
    }
};
