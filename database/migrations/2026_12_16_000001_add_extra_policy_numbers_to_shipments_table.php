<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('policy_number_2')->nullable()->after('policy_number');
            $table->string('policy_number_3')->nullable()->after('policy_number_2');

            $table->index('policy_number_2');
            $table->index('policy_number_3');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['policy_number_2']);
            $table->dropIndex(['policy_number_3']);
            $table->dropColumn(['policy_number_2', 'policy_number_3']);
        });
    }
};
