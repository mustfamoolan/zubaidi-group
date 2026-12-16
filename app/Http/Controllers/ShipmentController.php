<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Models\Company;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class ShipmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Company $company)
    {
        $shipments = $company->shipments()
            ->with(['invoices', 'containers'])
            ->orderBy('shipping_date', 'desc')
            ->get();
        return view('shipments.index', compact('company', 'shipments'));
    }

    /**
     * التحقق الفوري من عدم تكرار رقم البوليصة على مستوى النظام
     */
    public function checkPolicyNumber(Request $request)
    {
        $policyNumber = trim((string) $request->query('policy_number', ''));
        $ignoreId = $request->query('ignore_id');

        if ($policyNumber === '') {
            return $this->duplicateShipmentResponse(null);
        }

        return $this->duplicateShipmentResponse(
            $this->findExistingByPolicyNumber($policyNumber, $ignoreId)
        );
    }

    /**
     * التحقق الفوري من عدم تكرار رقم الحاوية على مستوى النظام
     */
    public function checkContainerNumber(Request $request)
    {
        $containerNumber = trim((string) $request->query('container_number', ''));
        $ignoreId = $request->query('ignore_id');

        if ($containerNumber === '') {
            return $this->duplicateShipmentResponse(null);
        }

        return $this->duplicateShipmentResponse(
            $this->findExistingByContainerNumber($containerNumber, $ignoreId)
        );
    }

    /**
     * تنسيق استجابة JSON لنتيجة فحص التكرار (بوليصة أو حاوية)
     */
    private function duplicateShipmentResponse(?Shipment $existing)
    {
        if (!$existing) {
            return response()->json([
                'exists' => false,
                'shipment' => null,
            ]);
        }

        return response()->json([
            'exists' => true,
            'shipment' => [
                'id' => $existing->id,
                'policy_number' => $existing->policy_numbers_display,
                'company_name' => $existing->company->name ?? 'غير محدد',
                'shipping_date' => $existing->shipping_dates_display,
                'container_numbers' => $existing->container_numbers,
                'url' => $existing->company_id
                    ? route('companies.shipments.show', [$existing->company_id, $existing->id])
                    : null,
            ],
        ]);
    }

    /**
     * البحث عن شحنة تحتوي على رقم بوليصة مطابق في أي من حقول البوليصات الثلاثة
     */
    private function findExistingByPolicyNumber(string $policyNumber, mixed $ignoreId = null): ?Shipment
    {
        return Shipment::with(['company', 'containers'])
            ->where(function ($query) use ($policyNumber) {
                $query->where('policy_number', $policyNumber)
                    ->orWhere('policy_number_2', $policyNumber)
                    ->orWhere('policy_number_3', $policyNumber);
            })
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->first();
    }

    /**
     * البحث عن شحنة تحتوي على رقم حاوية مطابق في النظام
     */
    private function findExistingByContainerNumber(string $containerNumber, mixed $ignoreId = null): ?Shipment
    {
        return Shipment::with(['company', 'containers'])
            ->where(function ($query) use ($containerNumber) {
                $query->whereHas('containers', fn ($sub) => $sub->where('container_number', $containerNumber))
                    ->orWhere(function ($legacy) use ($containerNumber) {
                        $legacy->whereDoesntHave('containers')
                            ->where('container_number', $containerNumber);
                    });
            })
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->first();
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Company $company)
    {
        $invoices = $company->invoices()
            ->whereDoesntHave('shipments')
            ->get();
        return view('shipments.create', compact('company', 'invoices'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, Company $company)
    {
        $this->normalizeShipmentRequest($request);
        $validated = $this->validateShipmentRequest($request);

        $containers = $validated['containers'];
        $summary = $this->buildSummaryFields($containers);

        $data = array_merge([
            'status' => $validated['status'],
            'policy_number' => $validated['policy_number'],
            'policy_number_2' => $validated['policy_number_2'] ?? null,
            'policy_number_3' => $validated['policy_number_3'] ?? null,
            'shipping_date' => $validated['shipping_date'],
            'shipping_date_2' => $validated['shipping_date_2'] ?? null,
            'shipping_date_3' => $validated['shipping_date_3'] ?? null,
        ], $summary);

        // رفع ملف الفاتورة
        if ($request->hasFile('invoice_file')) {
            $data['invoice_file'] = $request->file('invoice_file')->store('shipments', 'public');
        }

        DB::transaction(function () use ($company, $data, $containers, $validated) {
            $shipment = $company->shipments()->create($data);
            $shipment->containers()->createMany($containers);

            // ربط الشحنة بالفواتير
            $invoiceIds = array_values(array_unique(array_filter($validated['invoices'] ?? [])));
            if (!empty($invoiceIds)) {
                $shipment->invoices()->attach($invoiceIds);

                // تحديث حالة الفواتير المرتبطة
                $newInvoiceStatus = $validated['status'] === 'shipped' ? 'shipped' : 'not_shipped';

                foreach ($shipment->invoices as $invoice) {
                    $invoice->update([
                        'shipping_status' => $newInvoiceStatus,
                    ]);
                }
            }
        });

        return redirect()->route('companies.shipments.index', $company)
            ->with('success', 'تم إنشاء الشحنة بنجاح');
    }

    /**
     * Display the specified resource.
     */
    public function show(Company $company, Shipment $shipment)
    {
        $shipment->load(['invoices', 'containers']);

        // جلب الفواتير التي ليست مرتبطة بأي شحنة
        $company->load(['invoices' => function ($query) {
            $query->whereDoesntHave('shipments');
        }]);

        return view('shipments.show', compact('company', 'shipment'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Company $company, Shipment $shipment)
    {
        $shipment->load(['invoices', 'containers']);
        $invoices = $company->invoices()
            ->whereDoesntHave('shipments', function ($query) use ($shipment) {
                $query->where('shipments.id', '!=', $shipment->id);
            })
            ->get();
        return view('shipments.edit', compact('company', 'shipment', 'invoices'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Company $company, Shipment $shipment)
    {
        $this->normalizeShipmentRequest($request);
        $validated = $this->validateShipmentRequest($request, $shipment);

        $containers = $validated['containers'];
        $summary = $this->buildSummaryFields($containers);

        $data = array_merge([
            'status' => $validated['status'],
            'policy_number' => $validated['policy_number'],
            'policy_number_2' => $validated['policy_number_2'] ?? null,
            'policy_number_3' => $validated['policy_number_3'] ?? null,
            'shipping_date' => $validated['shipping_date'],
            'shipping_date_2' => $validated['shipping_date_2'] ?? null,
            'shipping_date_3' => $validated['shipping_date_3'] ?? null,
        ], $summary);

        if ($request->filled('received_status')) {
            $data['received_status'] = $validated['received_status'];
        }
        if ($request->filled('entry_status')) {
            $data['entry_status'] = $validated['entry_status'];
        }
        if ($request->filled('entry_permit_status')) {
            $data['entry_permit_status'] = $validated['entry_permit_status'];
        }

        // حذف الملف إذا تم طلب ذلك
        if ($request->delete_invoice_file && $shipment->invoice_file) {
            Storage::disk('public')->delete($shipment->invoice_file);
            $data['invoice_file'] = null;
        }

        // رفع ملف الفاتورة الجديد
        if ($request->hasFile('invoice_file')) {
            // حذف الملف القديم
            if ($shipment->invoice_file) {
                Storage::disk('public')->delete($shipment->invoice_file);
            }
            $data['invoice_file'] = $request->file('invoice_file')->store('shipments', 'public');
        }

        // تحديث الحالات مع الإشعارات
        $oldStatus = $shipment->status;
        $oldReceivedStatus = $shipment->received_status;
        $oldEntryStatus = $shipment->entry_status;
        $oldEntryPermitStatus = $shipment->entry_permit_status;

        DB::transaction(function () use ($shipment, $data, $containers, $request, $validated, $oldStatus, $oldReceivedStatus, $oldEntryStatus, $oldEntryPermitStatus) {
            $shipment->update($data);

            $shipment->containers()->delete();
            $shipment->containers()->createMany($containers);

            // تحديث ربط الشحنة بالفواتير
            $invoiceIds = array_values(array_unique(array_filter($validated['invoices'] ?? [])));
            if (!empty($invoiceIds)) {
                $shipment->invoices()->sync($invoiceIds);
            } else {
                $shipment->invoices()->detach();
            }

            // تحديث حالة الفواتير المرتبطة إذا تغيرت حالة الشحن
            if ($request->has('status') && $request->status !== $oldStatus) {
                $newInvoiceStatus = $request->status === 'shipped' ? 'shipped' : 'not_shipped';

                foreach ($shipment->invoices()->get() as $invoice) {
                    $invoice->update([
                        'shipping_status' => $newInvoiceStatus,
                    ]);
                }
            }

            // إنشاء إشعارات إذا تم تغيير الحالات
            if ($request->has('received_status') && $request->received_status !== $oldReceivedStatus) {
                $shipment->updateReceivedStatus($request->received_status, Auth::id());
            }

            if ($request->has('entry_status') && $request->entry_status !== $oldEntryStatus) {
                $shipment->updateEntryStatus($request->entry_status, Auth::id());
            }

            if ($request->has('entry_permit_status') && $request->entry_permit_status !== $oldEntryPermitStatus) {
                $shipment->updateEntryPermitStatus($request->entry_permit_status, Auth::id());
            }
        });

        return redirect()->route('companies.shipments.index', $company)
            ->with('success', 'تم تحديث الشحنة بنجاح');
    }

    /**
     * تنظيف مدخلات الشحنة والحاويات قبل التحقق
     */
    private function normalizeShipmentRequest(Request $request): void
    {
        $policy1 = trim((string) $request->input('policy_number', ''));
        $policy2 = trim((string) $request->input('policy_number_2', ''));
        $policy3 = trim((string) $request->input('policy_number_3', ''));

        $date2 = trim((string) $request->input('shipping_date_2', ''));
        $date3 = trim((string) $request->input('shipping_date_3', ''));

        $request->merge([
            'policy_number' => $policy1,
            'policy_number_2' => $policy2 === '' ? null : $policy2,
            'policy_number_3' => $policy3 === '' ? null : $policy3,
            'shipping_date_2' => $policy2 === '' || $date2 === '' ? null : $date2,
            'shipping_date_3' => $policy3 === '' || $date3 === '' ? null : $date3,
        ]);

        if (is_array($request->input('containers'))) {
            $cleaned = [];
            foreach ($request->input('containers') as $container) {
                $weight = isset($container['weight']) ? str_replace(',', '', trim((string) $container['weight'])) : null;
                $cartonCount = isset($container['carton_count']) ? str_replace(',', '', trim((string) $container['carton_count'])) : null;
                $containerSize = isset($container['container_size']) ? trim((string) $container['container_size']) : null;
                $containerNumber = isset($container['container_number']) ? trim((string) $container['container_number']) : '';

                $cleaned[] = [
                    'container_number' => $containerNumber,
                    'weight' => $weight === '' ? null : $weight,
                    'container_size' => $containerSize === '' ? null : $containerSize,
                    'carton_count' => $cartonCount === '' ? null : $cartonCount,
                ];
            }
            $request->merge(['containers' => array_values($cleaned)]);
        }
    }

    /**
     * التحقق من صحة بيانات الشحنة والحاويات
     */
    private function validateShipmentRequest(Request $request, ?Shipment $shipment = null): array
    {
        $rules = [
            'status' => 'required|in:shipped,not_shipped',
            'policy_number' => ['required', 'string', 'max:255'],
            'policy_number_2' => ['nullable', 'string', 'max:255'],
            'policy_number_3' => ['nullable', 'string', 'max:255'],
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'shipping_date' => 'required|date',
            'shipping_date_2' => 'nullable|date',
            'shipping_date_3' => 'nullable|date',
            'invoices' => 'nullable|array',
            'invoices.*' => 'exists:invoices,id',
            'containers' => 'required|array|min:1',
            'containers.*.container_number' => 'required|string|max:255',
            'containers.*.weight' => 'nullable|numeric|min:0',
            'containers.*.container_size' => 'nullable|string|max:100',
            'containers.*.carton_count' => 'nullable|integer|min:0',
        ];

        if ($shipment !== null) {
            $rules['received_status'] = 'nullable|in:received,not_received';
            $rules['entry_status'] = 'nullable|in:entered,not_entered';
            $rules['entry_permit_status'] = 'nullable|in:received,not_received';
            $rules['delete_invoice_file'] = 'nullable|boolean';
        }

        $messages = [
            'policy_number.required' => 'يرجى إدخال رقم البوليصة الأولى.',
            'containers.required' => 'يجب إضافة حاوية واحدة على الأقل.',
            'containers.min' => 'يجب إضافة حاوية واحدة على الأقل.',
            'containers.*.container_number.required' => 'يرجى إدخال رقم الحاوية لكل حاوية.',
            'containers.*.weight.numeric' => 'الوزن يجب أن يكون رقماً صحيحاً.',
            'containers.*.weight.min' => 'الوزن لا يمكن أن يكون أقل من صفر.',
            'containers.*.carton_count.integer' => 'عدد الكراتين يجب أن يكون عدداً صحيحاً.',
            'containers.*.carton_count.min' => 'عدد الكراتين لا يمكن أن يكون أقل من صفر.',
        ];

        $validator = Validator::make($request->all(), $rules, $messages);

        $validator->after(function ($validator) use ($request, $shipment) {
            $fields = [
                'policy_number' => trim((string) $request->input('policy_number', '')),
                'policy_number_2' => trim((string) $request->input('policy_number_2', '')),
                'policy_number_3' => trim((string) $request->input('policy_number_3', '')),
            ];

            $seenInForm = [];
            foreach ($fields as $field => $value) {
                if ($value === '') {
                    continue;
                }

                if (isset($seenInForm[$value])) {
                    $validator->errors()->add($field, "رقم البوليصة ({$value}) مكرر في نفس الشحنة.");
                    continue;
                }
                $seenInForm[$value] = true;

                if ($this->findExistingByPolicyNumber($value, $shipment?->id)) {
                    $validator->errors()->add($field, "رقم البوليصة ({$value}) مسجل مسبقاً في شحنة أخرى، لا يمكن تكرار رقم البوليصة.");
                }
            }

            $seenContainers = [];
            foreach ((array) $request->input('containers', []) as $index => $container) {
                $containerNumber = trim((string) ($container['container_number'] ?? ''));
                if ($containerNumber === '') {
                    continue;
                }

                $fieldKey = "containers.{$index}.container_number";
                if (isset($seenContainers[$containerNumber])) {
                    $validator->errors()->add($fieldKey, "رقم الحاوية ({$containerNumber}) مكرر في نفس الشحنة.");
                    continue;
                }
                $seenContainers[$containerNumber] = true;

                if ($this->findExistingByContainerNumber($containerNumber, $shipment?->id)) {
                    $validator->errors()->add($fieldKey, "رقم الحاوية ({$containerNumber}) مسجل مسبقاً في شحنة أخرى، لا يمكن تكرار رقم الحاوية.");
                }
            }

            $selectedInvoiceIds = collect($request->input('invoices', []))
                ->filter(fn ($id) => $id !== null && $id !== '')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if ($selectedInvoiceIds->isNotEmpty()) {
                $alreadyLinked = Invoice::whereIn('id', $selectedInvoiceIds)
                    ->whereHas('shipments', function ($query) use ($shipment) {
                        if ($shipment !== null) {
                            $query->where('shipments.id', '!=', $shipment->id);
                        }
                    })
                    ->pluck('invoice_number');

                if ($alreadyLinked->isNotEmpty()) {
                    $list = $alreadyLinked->map(fn ($num) => "#{$num}")->implode('، ');
                    $validator->errors()->add(
                        'invoices',
                        "لا يمكن ربط شحنتين بنفس الفاتورة. الفواتير التالية مرتبطة بشحنة أخرى بالفعل: {$list}"
                    );
                }
            }
        });

        return $validator->validate();
    }

    /**
     * تجهيز الحقول الملخصة في جدول الشحنات للتوافق العكسي
     */
    private function buildSummaryFields(array $containers): array
    {
        $numbers = collect($containers)->pluck('container_number')->filter()->values();
        $weights = collect($containers)->pluck('weight')->filter(fn ($w) => $w !== null && $w !== '');
        $sizes = collect($containers)->pluck('container_size')->filter()->values();
        $cartons = collect($containers)->pluck('carton_count')->filter(fn ($c) => $c !== null && $c !== '');

        return [
            'container_number' => Str::limit($numbers->implode(', '), 250, '...'),
            'weight' => $weights->isNotEmpty() ? $weights->sum() : null,
            'container_size' => $sizes->count() === 1 ? $sizes->first() : ($sizes->isNotEmpty() ? Str::limit($sizes->implode(' / '), 100, '...') : null),
            'carton_count' => $cartons->isNotEmpty() ? (int) $cartons->sum() : null,
        ];
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Company $company, Shipment $shipment)
    {
        // حذف ملف الفاتورة
        if ($shipment->invoice_file) {
            Storage::disk('public')->delete($shipment->invoice_file);
        }

        $shipment->delete();

        return redirect()->route('companies.shipments.index', $company)
            ->with('success', 'تم حذف الشحنة بنجاح');
    }

    /**
     * تحديث حالة الاستلام
     */
    public function updateReceivedStatus(Request $request, Company $company, Shipment $shipment)
    {
        $request->validate([
            'received_status' => 'required|in:received,not_received',
        ]);

        $shipment->updateReceivedStatus($request->received_status, Auth::id());

        return redirect()->route('companies.shipments.show', [$company, $shipment])
            ->with('success', 'تم تحديث حالة الاستلام بنجاح');
    }

    /**
     * تحديث حالة الدخول
     */
    public function updateEntryStatus(Request $request, Company $company, Shipment $shipment)
    {
        $request->validate([
            'entry_status' => 'required|in:entered,not_entered',
        ]);

        $shipment->updateEntryStatus($request->entry_status, Auth::id());

        return redirect()->route('companies.shipments.show', [$company, $shipment])
            ->with('success', 'تم تحديث حالة الدخول بنجاح');
    }

    /**
     * تحديث حالة تصريح الدخول
     */
    public function updateEntryPermitStatus(Request $request, Company $company, Shipment $shipment)
    {
        $request->validate([
            'entry_permit_status' => 'required|in:received,not_received',
        ]);

        $shipment->updateEntryPermitStatus($request->entry_permit_status, Auth::id());

        return redirect()->route('companies.shipments.show', [$company, $shipment])
            ->with('success', 'تم تحديث حالة تصريح الدخول بنجاح');
    }

    /**
     * ربط الشحنة بفاتورة
     */
    public function attachInvoice(Request $request, Company $company, Shipment $shipment)
    {
        $request->validate([
            'invoice_id' => 'required|exists:invoices,id',
        ]);

        $invoice = $company->invoices()->findOrFail($request->invoice_id);

        $linkedElsewhere = $invoice->shipments()
            ->where('shipments.id', '!=', $shipment->id)
            ->exists();

        if ($linkedElsewhere) {
            return redirect()->back()->withErrors([
                'invoice_id' => "الفاتورة (#{$invoice->invoice_number}) مرتبطة بشحنة أخرى بالفعل، لا يمكن ربط شحنتين بنفس الفاتورة.",
            ]);
        }

        $shipment->invoices()->syncWithoutDetaching([$invoice->id]);

        // تحديث حالة الفاتورة المرتبطة لتتطابق مع حالة الشحنة
        $newInvoiceStatus = $shipment->status === 'shipped' ? 'shipped' : 'not_shipped';
        $invoice->update([
            'shipping_status' => $newInvoiceStatus,
        ]);

        return redirect()->route('companies.shipments.show', [$company, $shipment])
            ->with('success', 'تم ربط الفاتورة بالشحنة بنجاح');
    }

    /**
     * طباعة جميع الشحنات
     */
    public function printAll(Company $company)
    {
        $shipments = $company->shipments()
            ->with('containers')
            ->orderBy('shipping_date', 'desc')
            ->get();

        $shippedCount = $shipments->where('status', 'shipped')->count();
        $notShippedCount = $shipments->where('status', 'not_shipped')->count();

        return view('shipments.print-all', compact('company', 'shipments', 'shippedCount', 'notShippedCount'));
    }
}

