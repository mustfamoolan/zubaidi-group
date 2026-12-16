<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'status',
        'container_number',
        'policy_number',
        'policy_number_2',
        'policy_number_3',
        'invoice_file',
        'weight',
        'container_size',
        'carton_count',
        'shipping_date',
        'shipping_date_2',
        'shipping_date_3',
        'received_status',
        'received_date',
        'entry_status',
        'entry_date',
        'entry_permit_status',
        'entry_permit_date',
    ];

    protected $casts = [
        'weight' => 'decimal:2',
        'shipping_date' => 'date',
        'shipping_date_2' => 'date',
        'shipping_date_3' => 'date',
        'received_date' => 'date',
        'entry_date' => 'date',
        'entry_permit_date' => 'date',
    ];

    /**
     * العلاقة مع الحاويات
     */
    public function containers()
    {
        return $this->hasMany(ShipmentContainer::class);
    }

    /**
     * إرجاع قائمة الحاويات (مع التوافق مع البيانات القديمة في حال عدم وجود سجلات في جدول الحاويات)
     */
    public function resolvedContainers()
    {
        $this->loadMissing('containers');

        if ($this->containers->isNotEmpty()) {
            return $this->containers;
        }

        if (empty($this->container_number)) {
            return collect();
        }

        return collect([
            new ShipmentContainer([
                'shipment_id' => $this->id,
                'container_number' => $this->container_number,
                'weight' => $this->weight,
                'container_size' => $this->container_size,
                'carton_count' => $this->carton_count,
            ]),
        ]);
    }

    /**
     * قائمة أرقام البوليصات غير الفارغة للشحنة (حتى 3 بوليصات)
     */
    public function getPolicyNumbersAttribute(): array
    {
        return array_values(array_filter([
            trim((string) $this->policy_number),
            trim((string) $this->policy_number_2),
            trim((string) $this->policy_number_3),
        ], fn ($val) => $val !== ''));
    }

    /**
     * عرض جميع أرقام البوليصات كنص واحد
     */
    public function getPolicyNumbersDisplayAttribute(): string
    {
        $list = $this->policy_numbers;
        return !empty($list) ? implode(' / ', $list) : ($this->policy_number ?? '-');
    }

    /**
     * قائمة البوليصات مع تاريخ شحن كل بوليصة
     */
    public function getPoliciesWithDatesAttribute(): array
    {
        $items = [
            [
                'policy_number' => $this->policy_number,
                'shipping_date' => $this->shipping_date,
            ],
        ];

        if (!empty($this->policy_number_2) || $this->shipping_date_2 !== null) {
            $items[] = [
                'policy_number' => $this->policy_number_2 ?: '-',
                'shipping_date' => $this->shipping_date_2,
            ];
        }

        if (!empty($this->policy_number_3) || $this->shipping_date_3 !== null) {
            $items[] = [
                'policy_number' => $this->policy_number_3 ?: '-',
                'shipping_date' => $this->shipping_date_3,
            ];
        }

        return $items;
    }

    /**
     * عرض تواريخ الشحن للبوليصات كنص واحد
     */
    public function getShippingDatesDisplayAttribute(): string
    {
        $dates = array_filter([
            $this->shipping_date ? $this->shipping_date->format('Y-m-d') : null,
            $this->shipping_date_2 ? $this->shipping_date_2->format('Y-m-d') : null,
            $this->shipping_date_3 ? $this->shipping_date_3->format('Y-m-d') : null,
        ]);

        return !empty($dates) ? implode(' / ', $dates) : '-';
    }

    /**
     * أرقام الحاويات كنص واحد للعرض في الإشعارات والبحث
     */
    public function getContainerNumbersAttribute(): string
    {
        $numbers = $this->resolvedContainers()
            ->pluck('container_number')
            ->filter()
            ->values();

        return $numbers->isNotEmpty() ? $numbers->implode('، ') : ($this->container_number ?? '-');
    }

    /**
     * إجمالي الوزن لجميع حاويات الشحنة
     */
    public function getTotalWeightAttribute(): ?float
    {
        $containers = $this->resolvedContainers();
        $weights = $containers->pluck('weight')->filter(fn($w) => $w !== null && $w !== '');

        if ($weights->isEmpty()) {
            return $this->weight !== null ? (float) $this->weight : null;
        }

        return (float) $weights->sum();
    }

    /**
     * إجمالي عدد الكراتين لجميع حاويات الشحنة
     */
    public function getTotalCartonCountAttribute(): ?int
    {
        $containers = $this->resolvedContainers();
        $counts = $containers->pluck('carton_count')->filter(fn($c) => $c !== null && $c !== '');

        if ($counts->isEmpty()) {
            return $this->carton_count !== null ? (int) $this->carton_count : null;
        }

        return (int) $counts->sum();
    }

    /**
     * العلاقة مع الشركة
     */
    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * العلاقة مع الفواتير
     */
    public function invoices()
    {
        return $this->belongsToMany(Invoice::class, 'invoice_shipment');
    }

    /**
     * العلاقة متعددة الأنواع للإشعارات
     */
    public function notifications()
    {
        return $this->morphMany(Notification::class, 'notifiable');
    }

    /**
     * تحديث حالة الاستلام وإنشاء إشعار
     */
    public function updateReceivedStatus($status, $userId = null)
    {
        $this->received_status = $status;
        $this->received_date = now();
        $this->save();

        // إنشاء إشعار للمستخدم
        if ($userId) {
            $containerText = $this->container_numbers;
            $message = $status === 'received'
                ? "تم استلام الشحنة رقم {$containerText}"
                : "لم يتم استلام الشحنة رقم {$containerText}";

            Notification::create([
                'user_id' => $userId,
                'notifiable_id' => $this->id,
                'notifiable_type' => Shipment::class,
                'type' => 'received_reminder',
                'message' => $message,
            ]);
        }

        return true;
    }

    /**
     * تحديث حالة الدخول وإنشاء إشعار
     */
    public function updateEntryStatus($status, $userId = null)
    {
        $this->entry_status = $status;
        $this->entry_date = now();
        $this->save();

        // إنشاء إشعار للمستخدم
        if ($userId) {
            $containerText = $this->container_numbers;
            $message = $status === 'entered'
                ? "تم إدخال الشحنة رقم {$containerText}"
                : "لم يتم إدخال الشحنة رقم {$containerText}";

            Notification::create([
                'user_id' => $userId,
                'notifiable_id' => $this->id,
                'notifiable_type' => Shipment::class,
                'type' => 'entry_reminder',
                'message' => $message,
            ]);
        }

        return true;
    }

    /**
     * تحديث حالة تصريح الدخول وإنشاء إشعار
     */
    public function updateEntryPermitStatus($status, $userId = null)
    {
        $this->entry_permit_status = $status;
        $this->entry_permit_date = now();
        $this->save();

        // إنشاء إشعار للمستخدم
        if ($userId) {
            $containerText = $this->container_numbers;
            $message = $status === 'received'
                ? "تم استلام تصريح الدخول للشحنة رقم {$containerText}"
                : "لم يتم استلام تصريح الدخول للشحنة رقم {$containerText}";

            Notification::create([
                'user_id' => $userId,
                'notifiable_id' => $this->id,
                'notifiable_type' => Shipment::class,
                'type' => 'entry_permit_reminder',
                'message' => $message,
            ]);
        }

        return true;
    }
}

