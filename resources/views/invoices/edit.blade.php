@php
    // حساب النسبة المئوية من المبلغ الموجود للعرض
    $commissionPercent = 0;
    if ($invoice->amount_usd && $invoice->exchange_rate && $invoice->bank_commission) {
        $amountIqd = $invoice->amount_usd * $invoice->exchange_rate;
        if ($amountIqd > 0) {
            $commissionPercent = ($invoice->bank_commission / $amountIqd) * 100;
        }
    }
@endphp

<x-layout.company :company="$company" title="تعديل الفاتورة">
    <script src="{{ asset('assets/js/number-formatter.js') }}"></script>
    <link rel='stylesheet' type='text/css' href='{{ Vite::asset('resources/css/nice-select2.css') }}'>
    <style>
        .nice-select .list {
            max-height: 300px !important;
            overflow-y: auto !important;
        }
        .nice-select .list::-webkit-scrollbar {
            width: 8px;
        }
        .nice-select .list::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        .nice-select .list::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 4px;
        }
        .nice-select .list::-webkit-scrollbar-thumb:hover {
            background: #555;
        }
        .nice-select .list .option {
            padding: 8px 12px !important;
            font-size: 14px !important;
        }
        .nice-select .list .option:hover {
            background-color: #f8f9fa !important;
        }
    </style>

    <div class="panel" x-data="{ shippingStatus: '{{ $invoice->shipping_status }}' }">
        <div class="flex items-center justify-between mb-5">
            <h5 class="font-semibold text-lg dark:text-white-light">تعديل الفاتورة #{{ $invoice->invoice_number }}</h5>
        </div>
        <form action="{{ route('companies.invoices.update', [$company, $invoice]) }}" method="POST" onsubmit="prepareInvoiceFormSubmit(this)">
            @csrf
            @method('PUT')

            <div class="mb-5">
                <label for="invoice_number">رقم الفاتورة</label>
                <div class="flex">
                    <div class="bg-[#eee] flex justify-center items-center ltr:rounded-l-md rtl:rounded-r-md px-3 font-semibold border ltr:border-r-0 rtl:border-l-0 border-[#e0e6ed] dark:border-[#17263c] dark:bg-[#1b2e4b]">#</div>
                    <input id="invoice_number" name="invoice_number" type="text" value="{{ old('invoice_number', $invoice->invoice_number) }}" class="form-input ltr:rounded-l-none rtl:rounded-r-none" required />
                </div>
                @error('invoice_number')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <div class="mb-5">
                <label for="amount_usd">المبلغ (بالدولار)</label>
                <div class="flex">
                    <input id="amount_usd" name="amount_usd" type="text" step="0.01" value="{{ old('amount_usd', $invoice->amount_usd) }}" class="form-input rounded-none number-input" required oninput="calculateTotalAmount()" />
                    <div class="bg-[#eee] flex justify-center items-center ltr:rounded-r-md rtl:rounded-l-md px-3 font-semibold border ltr:border-l-0 rtl:border-r-0 border-[#e0e6ed] dark:border-[#17263c] dark:bg-[#1b2e4b]">USD</div>
                </div>
                @error('amount_usd')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <div class="mb-5">
                <label for="exchange_rate">سعر الصرف</label>
                <div class="flex">
                    <input id="exchange_rate" name="exchange_rate" type="text" step="0.01" value="{{ old('exchange_rate', $invoice->exchange_rate) }}" class="form-input rounded-none number-input" required oninput="calculateTotalAmount()" />
                    <div class="bg-[#eee] flex justify-center items-center ltr:rounded-r-md rtl:rounded-l-md px-3 font-semibold border ltr:border-l-0 rtl:border-r-0 border-[#e0e6ed] dark:border-[#17263c] dark:bg-[#1b2e4b]">دينار/دولار</div>
                </div>
                @error('exchange_rate')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <div class="mb-5">
                <label for="bank_commission_percent">عمولة المصرف (نسبة مئوية)</label>
                <div class="flex">
                    <input id="bank_commission_percent" name="bank_commission_percent" type="text" step="0.01" min="0" max="100" placeholder="0.00" class="form-input rounded-none number-input" value="{{ old('bank_commission_percent', $commissionPercent) }}" oninput="calculateTotalAmount()" />
                    <div class="bg-[#eee] flex justify-center items-center ltr:rounded-r-md rtl:rounded-l-md px-3 font-semibold border ltr:border-l-0 rtl:border-r-0 border-[#e0e6ed] dark:border-[#17263c] dark:bg-[#1b2e4b]">%</div>
                </div>
                <!-- حقل مخفي لإرسال المبلغ المحسوب -->
                <input type="hidden" id="bank_commission" name="bank_commission" value="{{ old('bank_commission', $invoice->bank_commission) }}" />
                @error('bank_commission')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <div class="mb-5">
                <label for="bank_commission_display">مبلغ العمولة (دينار عراقي)</label>
                <div class="flex">
                    <input id="bank_commission_display" type="text" value="{{ old('bank_commission_display', number_format($invoice->bank_commission ?? 0, 2)) }}" class="form-input rounded-none bg-gray-100 number-input" readonly />
                    <div class="bg-[#eee] flex justify-center items-center ltr:rounded-r-md rtl:rounded-l-md px-3 font-semibold border ltr:border-l-0 rtl:border-r-0 border-[#e0e6ed] dark:border-[#17263c] dark:bg-[#1b2e4b]">دينار</div>
                </div>
            </div>

            <div class="mb-5">
                <label for="total_amount_iqd">المبلغ الإجمالي (دينار عراقي)</label>
                <div class="flex">
                    <input id="total_amount_iqd" name="total_amount_iqd" type="text" step="0.01" value="{{ old('total_amount_iqd', number_format($invoice->total_amount_iqd, 2)) }}" class="form-input rounded-none bg-gray-100 number-input" readonly />
                    <div class="bg-[#eee] flex justify-center items-center ltr:rounded-r-md rtl:rounded-l-md px-3 font-semibold border ltr:border-l-0 rtl:border-r-0 border-[#e0e6ed] dark:border-[#17263c] dark:bg-[#1b2e4b]">دينار</div>
                </div>
                <small class="text-gray-500">يتم حسابه تلقائياً: (المبلغ بالدولار × سعر الصرف) + عمولة المصرف</small>
                @error('total_amount_iqd')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <div class="mb-5">
                <label for="bank_id">المصرف</label>
                <select id="bank_id" name="bank_id" class="form-select" required>
                    <option value="">اختر مصرف</option>
                    @foreach($banks as $bank)
                        <option value="{{ $bank->id }}" @if(old('bank_id', $invoice->bank_id) == $bank->id) selected @endif>
                            {{ $bank->name }} ({{ number_format($bank->current_balance, 2) }} {{ $bank->currency }})
                        </option>
                    @endforeach
                </select>
                @error('bank_id')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <div class="mb-5">
                <label for="invoice_date">تاريخ الفاتورة</label>
                <input id="invoice_date" name="invoice_date" type="date" value="{{ old('invoice_date', $invoice->invoice_date->format('Y-m-d')) }}" class="form-input" required />
                @error('invoice_date')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <div class="mb-5">
                <label for="beneficiary_id">اسم المستفيد</label>
                <select id="beneficiary_id" name="beneficiary_id" class="form-select" required>
                    <option value="">اختر المستفيد</option>
                    @foreach($beneficiaries as $beneficiary)
                        <option value="{{ $beneficiary->id }}" @if(old('beneficiary_id', $invoice->beneficiary_id) == $beneficiary->id) selected @endif>
                            {{ $beneficiary->name }}
                        </option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-500 mt-1">
                    <a href="{{ route('companies.beneficiaries.create', $company) }}" class="text-primary hover:underline">إضافة مستفيد جديد</a>
                </p>
                @error('beneficiary_id')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <!-- حالة الشحن -->
            <div class="mb-5">
                <label for="shipping_status" class="text-white-dark">حالة الشحن <span class="text-danger">*</span></label>
                <div class="flex gap-4 mt-2">
                    <label class="flex items-center cursor-pointer">
                        <input type="radio" name="shipping_status" value="shipped"
                               x-model="shippingStatus"
                               {{ $invoice->shipping_status === 'shipped' ? 'checked' : '' }}
                               class="form-radio text-success" required />
                        <span class="text-white-dark mr-2">مشحون</span>
                    </label>
                    <label class="flex items-center cursor-pointer">
                        <input type="radio" name="shipping_status" value="not_shipped"
                               x-model="shippingStatus"
                               {{ $invoice->shipping_status === 'not_shipped' ? 'checked' : '' }}
                               class="form-radio text-warning" required />
                        <span class="text-white-dark mr-2">غير مشحون</span>
                    </label>
                </div>
            </div>

            <!-- الشحنات (تظهر فقط إذا كانت الحالة "مشحون") -->
            <div class="mb-5" x-show="shippingStatus === 'shipped'">
                <label for="shipments">الشحنة المرتبطة</label>
                <select id="shipments" name="shipments[]" class="selectize"
                        placeholder="ابحث واختر الشحنة...">
                    <option value="">-- بدون شحنة --</option>
                    @foreach($shipments as $shipment)
                        <option value="{{ $shipment->id }}" @if($invoice->shipments->contains($shipment->id)) selected @endif>
                            بوليصة: {{ $shipment->policy_numbers_display }} | تاريخ: {{ $shipment->shipping_dates_display }} | حاويات: {{ $shipment->container_numbers }} ({{ $shipment->status === 'shipped' ? 'مشحون' : 'غير مشحون' }})
                        </option>
                    @endforeach
                </select>
                <small class="text-white-dark">اكتب للبحث عن الشحنة، يمكن ربط الفاتورة بشحنة واحدة فقط (اختياري)</small>
                @error('shipments')
                    <span class="text-danger text-xs">{{ $message }}</span>
                @enderror
            </div>

            <div class="flex justify-end items-center mt-8 gap-2">
                <a href="{{ route('companies.invoices.index', $company) }}" class="btn btn-outline-danger">
                    إلغاء
                </a>
                <button type="submit" class="btn btn-primary">
                    حفظ التعديلات
                </button>
            </div>
        </form>
    </div>

    <script>
        // دالة حساب المبلغ الإجمالي
        function calculateTotalAmount() {
            const amountUsd = NumberFormatter.getNumericValue(document.getElementById('amount_usd'));
            const exchangeRate = NumberFormatter.getNumericValue(document.getElementById('exchange_rate'));
            const commissionPercent = NumberFormatter.getNumericValue(document.getElementById('bank_commission_percent'));

            // حساب المبلغ بالدينار
            const amountIqd = amountUsd * exchangeRate;

            // حساب عمولة المصرف من النسبة المئوية
            const bankCommission = (amountIqd * commissionPercent) / 100;

            // حساب المبلغ الإجمالي
            const totalAmount = amountIqd + bankCommission;

            // تحديث الحقول
            const commissionInput = document.getElementById('bank_commission');
            if (commissionInput) {
                commissionInput.value = bankCommission.toFixed(2);
            }

            const commissionDisplayInput = document.getElementById('bank_commission_display');
            if (commissionDisplayInput) {
                commissionDisplayInput.value = NumberFormatter.addThousandSeparator(bankCommission.toFixed(2));
            }

            const totalInput = document.getElementById('total_amount_iqd');
            if (totalInput) {
                totalInput.value = NumberFormatter.addThousandSeparator(totalAmount.toFixed(2));
            }
        }

        // تجهيز النموذج قبل الإرسال (إزالة فواصل الآلاف ومزامنة الشحنات)
        function prepareInvoiceFormSubmit(form) {
            if (typeof removeFormattersFromForm === 'function') {
                removeFormattersFromForm(form);
            }
            form.querySelectorAll('input.number-input, input[name="amount_usd"], input[name="exchange_rate"], input[name="bank_commission"]').forEach(input => {
                if (input.value) {
                    input.value = input.value.toString().replace(/,/g, '');
                }
            });

            const select = form.querySelector('#shipments');
            if (select) {
                const niceSelect = select.nextElementSibling;
                if (niceSelect && niceSelect.classList.contains('nice-select')) {
                    const selectedOptions = niceSelect.querySelectorAll('.list .option.selected');
                    const selectedValues = Array.from(selectedOptions).map(opt => opt.getAttribute('data-value'));
                    Array.from(select.options).forEach(opt => {
                        opt.selected = selectedValues.includes(opt.value);
                    });
                }
            }
        }

        // حساب المبلغ عند تحميل الصفحة
        document.addEventListener('DOMContentLoaded', function() {
            calculateTotalAmount();
        });

        // تهيئة NiceSelect للشحنات مع تحسينات
        document.addEventListener("DOMContentLoaded", function(e) {
            // التحقق من وجود NiceSelect
            if (typeof NiceSelect !== 'undefined') {
                var els = document.querySelectorAll(".selectize");
                els.forEach(function(select) {
                    NiceSelect.bind(select, {
                        searchable: true,
                        placeholder: 'ابحث واختر الشحنات...',
                        searchtext: 'ابحث...',
                        selectedtext: 'تم اختيار',
                        maxHeight: '300px',
                        searchable: true,
                        searchtext: 'ابحث في الشحنات...',
                        selectedtext: 'تم اختيار',
                        maxHeight: '300px'
                    });
                });
            } else {
                console.error('NiceSelect library is not loaded');
            }
        });
    </script>
</x-layout.company>

