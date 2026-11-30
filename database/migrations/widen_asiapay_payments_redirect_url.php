<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cross-App redirect URLs carry a base64 "params" blob (~1,100 chars), which
 * overflowed the original string(255) column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asiapay_payments', function (Blueprint $table) {
            $table->text('redirect_url')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('asiapay_payments', function (Blueprint $table) {
            $table->string('redirect_url')->nullable()->change();
        });
    }
};
