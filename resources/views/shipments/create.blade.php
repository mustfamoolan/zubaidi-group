<x-layout.company :company="$company">
    <script src="{{ asset('assets/js/number-formatter.js') }}"></script>
    <div class="panel">
        <div class="flex items-center justify-between mb-5">
            <h5 class="font-semibold text-lg dark:text-white-light">إضافة شحنة جديدة</h5>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger mb-4">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form x-data="shipmentForm" @submit="handleSubmit($event)" action="{{ route('companies.shipments.store', $company) }}" method="POST" enctype="multipart/form-data">
            @csrf

            @include('shipments._containers_and_policy')

            <div class="mb-5">
                <label for="invoice_file">ملف الفاتورة (PDF, JPG, PNG - حتى 10MB)</label>
                <input id="invoice_file" name="invoice_file" type="file" class="form-input" accept=".pdf,.jpg,.jpeg,.png" />
                <small class="text-white-dark">اختياري - يمكنك رفع ملف الفاتورة أو أي مستند متعلق بالشحنة</small>
            </div>

            <div class="mb-5">
                <label for="invoices">الفواتير المرتبطة (اختياري)</label>
                @if($invoices->isEmpty())
                    <div class="p-3 rounded border border-dashed border-gray-300 dark:border-[#1b2e4b] text-sm text-white-dark">
                        لا توجد فواتير متاحة للربط حالياً (جميع فواتير الشركة مرتبطة بشحنات أخرى بالفعل).
                    </div>
                @else
                    <select id="invoices" name="invoices[]" class="form-select" multiple>
                        @foreach($invoices as $invoice)
                            <option value="{{ $invoice->id }}" {{ in_array($invoice->id, old('invoices', [])) ? 'selected' : '' }}>
                                #{{ $invoice->invoice_number }} - {{ $invoice->beneficiary_company }} ({{ number_format($invoice->amount, 2) }} دينار)
                            </option>
                        @endforeach
                    </select>
                    <small class="text-white-dark">يمكنك اختيار عدة فواتير بالضغط على Ctrl + Click (تظهر فقط الفواتير غير المرتبطة بشحنة أخرى)</small>
                @endif
                @error('invoices')
                    <p class="text-danger text-sm mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex justify-end items-center mt-8 gap-2">
                <a href="{{ route('companies.shipments.index', $company) }}" class="btn btn-outline-danger">
                    إلغاء
                </a>
                <button type="submit" class="btn btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 ltr:mr-2 rtl:ml-2" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                    </svg>
                    حفظ الشحنة
                </button>
            </div>
        </form>
    </div>
</x-layout.company>

