<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ShipmentContainer extends Model
{
    use HasFactory;

    protected $fillable = [
        'shipment_id',
        'container_number',
        'weight',
        'container_size',
        'carton_count',
    ];

    protected $casts = [
        'weight' => 'decimal:2',
        'carton_count' => 'integer',
    ];

    /**
     * العلاقة مع الشحنة
     */
    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    /**
     * تنسيق عرض حجم الحاوية
     */
    public function getFormattedSizeAttribute(): string
    {
        return match ($this->container_size) {
            'C' => '20 قدم',
            'B' => '40 قدم',
            'M' => '45 قدم',
            default => $this->container_size ?? 'غير محدد',
        };
    }
}
