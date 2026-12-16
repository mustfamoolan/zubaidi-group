<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->date('shipping_date_2')->nullable()->after('policy_number_2');
            $table->date('shipping_date_3')->nullable()->after('policy_number_3');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn(['shipping_date_2', 'shipping_date_3']);
        });
    }
};
