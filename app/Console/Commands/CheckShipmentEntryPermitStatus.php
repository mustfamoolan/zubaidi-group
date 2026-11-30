<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Console\Command;
use Carbon\Carbon;

class CheckShipmentEntryPermitStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'shipments:check-entry-permit';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'التحقق من الشحنات التي مر عليها 30 يوم وإنشاء تنبيه لحالة تصريح الدخول';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('بدء التحقق من حالة تصريح الدخول للشحنات...');

        // الحصول على الشحنات التي مر عليها 30 يوم بالضبط وحالة تصريح الدخول غير محدثة
        $thirtyDaysAgo = Carbon::now()->subDays(30)->startOfDay();

        $shipments = Shipment::with('containers')
            ->whereDate('shipping_date', $thirtyDaysAgo)
            ->where('entry_permit_status', 'not_received')
            ->whereNull('entry_permit_date')
            ->get();

        $count = 0;

        foreach ($shipments as $shipment) {
            // الحصول على جميع مستخدمي الشركة
            $users = User::where('company_id', $shipment->company_id)->get();

            foreach ($users as $user) {
                // إنشاء إشعار
                $notification = Notification::create([
                    'user_id' => $user->id,
                    'notifiable_id' => $shipment->id,
                    'notifiable_type' => Shipment::class,
                    'type' => 'entry_permit_reminder',
                    'message' => "تنبيه: مر 30 يوم على شحن الحاوية {$shipment->container_numbers}. يرجى تحديث حالة تصريح الدخول.",
                ]);

                // إرسال بريد إلكتروني
                try {
                    $notification->sendEmail();
                    $this->info("✅ تم إرسال إشعار للمستخدم {$user->name} بخصوص الشحنة {$shipment->container_numbers}");
                } catch (\Exception $e) {
                    $this->error("❌ فشل إرسال البريد للمستخدم {$user->name}: " . $e->getMessage());
                }

                $count++;
            }
        }

        $this->info("✅ تم إنشاء {$count} إشعار لـ " . $shipments->count() . " شحنة");

        return Command::SUCCESS;
    }
}
