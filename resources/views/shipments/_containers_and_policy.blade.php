@php
    $initialPolicyNumber = old('policy_number', isset($shipment) ? $shipment->policy_number : '');
    $initialContainers = old('containers');

    if (!$initialContainers && isset($shipment)) {
        $resolved = $shipment->resolvedContainers();
        $initialContainers = $resolved->map(fn ($c) => [
            'container_number' => $c->container_number,
            'weight' => $c->weight !== null ? (string) $c->weight : '',
            'container_size' => $c->container_size ?? '',
            'carton_count' => $c->carton_count !== null ? (string) $c->carton_count : '',
        ])->values()->toArray();
    }

    if (empty($initialContainers)) {
        $initialContainers = [[
            'container_number' => '',
            'weight' => '',
            'container_size' => '',
            'carton_count' => '',
        ]];
    }

    $ignoreShipmentId = isset($shipment) ? $shipment->id : null;
@endphp

<div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-5">
    <div>
        <label for="policy_number">رقم البوليصة <span class="text-danger">*</span></label>
        <input id="policy_number"
               name="policy_number"
               type="text"
               class="form-input"
               :class="{ 'border-danger text-danger focus:border-danger': policyExists }"
               x-model="policyNumber"
               @input.debounce.400ms="checkPolicyNumber()"
               @blur="checkPolicyNumber()"
               required />

        <div x-show="policyChecking" class="text-xs text-info mt-1" style="display: none;">
            جاري التحقق من رقم البوليصة...
        </div>

        <div x-show="policyExists"
             class="mt-2 p-2.5 rounded border border-danger bg-danger-light text-danger text-xs"
             style="display: none;">
            <div class="font-bold mb-1">تنبيه: رقم البوليصة موجود مسبقاً في شحنة أخرى!</div>
            <div x-if="duplicateShipment">
                <span>الشركة: <strong x-text="duplicateShipment?.company_name"></strong></span>
                <span class="mx-1">|</span>
                <span>التاريخ: <strong x-text="duplicateShipment?.shipping_date || '-'"></strong></span>
                <div class="mt-0.5">الحاويات: <strong x-text="duplicateShipment?.container_numbers || '-'"></strong></div>
                <template x-if="duplicateShipment?.url">
                    <a :href="duplicateShipment.url" target="_blank" class="underline font-semibold inline-block mt-1">
                        عرض الشحنة المسجلة
                    </a>
                </template>
            </div>
        </div>
    </div>

    <div>
        <label for="status">حالة الشحن <span class="text-danger">*</span></label>
        <select id="status" name="status" class="form-select" required>
            <option value="not_shipped" {{ old('status', $shipment->status ?? 'not_shipped') === 'not_shipped' ? 'selected' : '' }}>غير مشحون</option>
            <option value="shipped" {{ old('status', $shipment->status ?? 'not_shipped') === 'shipped' ? 'selected' : '' }}>مشحون</option>
        </select>
    </div>

    <div>
        <label for="shipping_date">تاريخ الشحن <span class="text-danger">*</span></label>
        <input id="shipping_date"
               name="shipping_date"
               type="date"
               class="form-input"
               value="{{ old('shipping_date', isset($shipment) ? $shipment->shipping_date->format('Y-m-d') : date('Y-m-d')) }}"
               required />
    </div>
</div>

<!-- قسم الحاويات -->
<div class="panel border border-primary/30 mb-5">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <div>
            <h6 class="font-semibold text-base">الحاويات التابعة للشحنة (<span x-text="containers.length"></span>)</h6>
            <small class="text-white-dark">يمكنك إضافة حاوية واحدة أو أكثر تحت نفس رقم البوليصة ولكل حاوية وزنها وحجمها وعدد كراتينها</small>
        </div>
        <button type="button" class="btn btn-sm btn-primary gap-1" @click="addContainer()">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd" />
            </svg>
            إضافة حاوية أخرى
        </button>
    </div>

    <div class="space-y-4">
        <template x-for="(container, index) in containers" :key="index">
            <div class="border border-[#e0e6ed] dark:border-[#1b2e4b] rounded-lg p-4 bg-[#fafafa] dark:bg-[#121c2c]">
                <div class="flex items-center justify-between mb-3">
                    <span class="font-semibold text-sm text-primary">
                        حاوية #<span x-text="index + 1"></span>
                    </span>
                    <button type="button"
                            x-show="containers.length > 1"
                            @click="removeContainer(index)"
                            class="btn btn-sm btn-outline-danger py-1 px-2 text-xs">
                        حذف الحاوية
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label :for="'container_number_' + index">رقم الحاوية <span class="text-danger">*</span></label>
                        <input :id="'container_number_' + index"
                               :name="'containers[' + index + '][container_number]'"
                               type="text"
                               class="form-input"
                               x-model="container.container_number"
                               placeholder="رقم الحاوية"
                               required />
                    </div>

                    <div>
                        <label :for="'weight_' + index">الوزن (كغ)</label>
                        <input :id="'weight_' + index"
                               :name="'containers[' + index + '][weight]'"
                               type="number"
                               step="0.01"
                               min="0"
                               class="form-input"
                               x-model="container.weight"
                               placeholder="0.00" />
                    </div>

                    <div>
                        <label :for="'container_size_' + index">حجم الحاوية (بالمترية)</label>
                        <input :id="'container_size_' + index"
                               :name="'containers[' + index + '][container_size]'"
                               type="text"
                               class="form-input"
                               x-model="container.container_size"
                               placeholder="مثال: 68.0 MCB" />
                    </div>

                    <div>
                        <label :for="'carton_count_' + index">عدد الكراتين</label>
                        <input :id="'carton_count_' + index"
                               :name="'containers[' + index + '][carton_count]'"
                               type="number"
                               step="1"
                               min="0"
                               class="form-input"
                               x-model="container.carton_count"
                               placeholder="0" />
                    </div>
                </div>
            </div>
        </template>
    </div>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('shipmentForm', () => ({
            policyNumber: @json($initialPolicyNumber),
            ignoreId: @json($ignoreShipmentId),
            policyChecking: false,
            policyExists: false,
            duplicateShipment: null,
            lastCheckedPolicy: null,
            containers: @json($initialContainers),

            init() {
                if (this.policyNumber && this.policyNumber.trim() !== '') {
                    this.checkPolicyNumber();
                }
            },

            addContainer() {
                this.containers.push({
                    container_number: '',
                    weight: '',
                    container_size: '',
                    carton_count: ''
                });
            },

            removeContainer(index) {
                if (this.containers.length > 1) {
                    this.containers.splice(index, 1);
                }
            },

            async checkPolicyNumber() {
                const value = (this.policyNumber || '').trim();
                if (!value) {
                    this.policyExists = false;
                    this.duplicateShipment = null;
                    this.lastCheckedPolicy = '';
                    return;
                }

                this.policyChecking = true;
                try {
                    const params = new URLSearchParams({ policy_number: value });
                    if (this.ignoreId) {
                        params.append('ignore_id', this.ignoreId);
                    }

                    const response = await fetch(`{{ route('shipments.check-policy-number') }}?${params.toString()}`, {
                        headers: {
                            'Accept': 'application/json'
                        }
                    });

                    if (!response.ok) {
                        return;
                    }

                    const data = await response.json();
                    this.policyExists = Boolean(data.exists);
                    this.duplicateShipment = data.shipment || null;
                    this.lastCheckedPolicy = value;
                } catch (error) {
                    console.error('Error checking policy number:', error);
                } finally {
                    this.policyChecking = false;
                }
            },

            async handleSubmit(event) {
                const form = event.target;
                const value = (this.policyNumber || '').trim();

                if (value && value !== this.lastCheckedPolicy) {
                    event.preventDefault();
                    await this.checkPolicyNumber();

                    if (!this.policyExists) {
                        form.submit();
                        return;
                    }
                }

                if (this.policyExists) {
                    event.preventDefault();
                    const policyInput = document.getElementById('policy_number');
                    if (policyInput) {
                        policyInput.focus();
                        policyInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                    alert('رقم البوليصة مسجل مسبقاً في شحنة أخرى. يرجى استخدام رقم بوليصة مختلف.');
                }
            }
        }));
    });
</script>
