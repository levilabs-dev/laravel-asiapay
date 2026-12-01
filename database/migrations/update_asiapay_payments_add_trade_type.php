<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remember which payment method (Checkout / Cross-App / PWA) each order was
 * created with — the merch_order_id is bound to it on AsiaPay's side.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('asiapay_payments', 'trade_type')) {
            return;
        }

        Schema::table('asiapay_payments', function (Blueprint $table) {
            $table->string('trade_type')->nullable()->after('prepay_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('asiapay_payments', 'trade_type')) {
            Schema::table('asiapay_payments', function (Blueprint $table) {
                $table->dropColumn('trade_type');
            });
        }
    }
};
