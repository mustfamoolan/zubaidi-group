<x-mail::message>
# تنبيه: حالة استلام الشحنة

مرحباً {{ $user->name }},

{{ $notification->message }}

## تفاصيل الشحنة:
- **رقم الحاوية:** {{ $shipment->container_numbers }}
- **رقم البوليصة:** {{ $shipment->policy_numbers_display }}
- **تاريخ الشحن:** {{ $shipment->shipping_date->format('d M Y') }}
- **الحالة الحالية:** {{ $shipment->received_status === 'received' ? 'مستلمة ✅' : 'غير مستلمة ❌' }}

@if($shipment->received_date)
**تاريخ آخر تحديث:** {{ $shipment->received_date->format('d M Y') }}
@endif

<x-mail::button :url="config('app.url')">
عرض تفاصيل الشحنة
</x-mail::button>

شكراً لاستخدامك نظام Al-Zubaidi Group,<br>
{{ config('app.name') }}
</x-mail::message>
