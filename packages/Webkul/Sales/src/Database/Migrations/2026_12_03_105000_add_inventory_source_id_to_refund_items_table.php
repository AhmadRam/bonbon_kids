<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('refund_items')) {
            return;
        }

        if (! Schema::hasColumn('refund_items', 'inventory_source_id')) {
            Schema::table('refund_items', function (Blueprint $table) {
                $table->integer('inventory_source_id')->unsigned()->nullable()->after('order_item_id');

                $table->foreign('inventory_source_id')
                    ->references('id')
                    ->on('inventory_sources')
                    ->onDelete('set null');
            });
        }

        if (Schema::hasTable('refunds') && Schema::hasColumn('refunds', 'inventory_source_id')) {
            $refundSources = DB::table('refunds')
                ->whereNotNull('inventory_source_id')
                ->pluck('inventory_source_id', 'id');

            foreach ($refundSources as $refundId => $sourceId) {
                DB::table('refund_items')
                    ->where('refund_id', $refundId)
                    ->whereNull('inventory_source_id')
                    ->update(['inventory_source_id' => $sourceId]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('refund_items') && Schema::hasColumn('refund_items', 'inventory_source_id')) {
            Schema::table('refund_items', function (Blueprint $table) {
                $table->dropForeign(['inventory_source_id']);
                $table->dropColumn('inventory_source_id');
            });
        }
    }
};
