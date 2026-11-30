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
        Schema::create('shipment_containers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->onDelete('cascade');
            $table->string('container_number');
            $table->decimal('weight', 10, 2)->nullable();
            $table->string('container_size', 100)->nullable();
            $table->integer('carton_count')->nullable();
            $table->timestamps();

            $table->index('shipment_id');
            $table->index('container_number');
        });

        // إضافة فهرس لرقم البوليصة لتسريع التحقق من عدم التكرار والبحث
        Schema::table('shipments', function (Blueprint $table) {
            $table->index('policy_number');
        });

        // نقل بيانات الحاويات الموجودة مسبقاً من جدول الشحنات إلى جدول الحاويات الجديد
        DB::table('shipments')->orderBy('id')->chunk(200, function ($shipments) {
            $now = now();
            $rows = [];

            foreach ($shipments as $shipment) {
                if (!empty($shipment->container_number)) {
                    $rows[] = [
                        'shipment_id' => $shipment->id,
                        'container_number' => $shipment->container_number,
                        'weight' => $shipment->weight,
                        'container_size' => $shipment->container_size,
                        'carton_count' => $shipment->carton_count,
                        'created_at' => $shipment->created_at ?? $now,
                        'updated_at' => $shipment->updated_at ?? $now,
                    ];
                }
            }

            if (!empty($rows)) {
                DB::table('shipment_containers')->insert($rows);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shipment_containers');

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['policy_number']);
        });
    }
};
