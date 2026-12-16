@php
    $p1 = old('policy_number', isset($shipment) ? ($shipment->policy_number ?? '') : '');
    $d1 = old('shipping_date', isset($shipment) && $shipment->shipping_date ? $shipment->shipping_date->format('Y-m-d') : date('Y-m-d'));

    $p2 = old('policy_number_2', isset($shipment) ? ($shipment->policy_number_2 ?? '') : '');
    $d2 = old('shipping_date_2', isset($shipment) && $shipment->shipping_date_2 ? $shipment->shipping_date_2->format('Y-m-d') : '');

    $p3 = old('policy_number_3', isset($shipment) ? ($shipment->policy_number_3 ?? '') : '');
    $d3 = old('shipping_date_3', isset($shipment) && $shipment->shipping_date_3 ? $shipment->shipping_date_3->format('Y-m-d') : '');

    $initialPolicies = [
        ['value' => $p1, 'date' => $d1],
    ];
    if (trim((string) $p2) !== '' || trim((string) $d2) !== '' || trim((string) $p3) !== '' || trim((string) $d3) !== '') {
        $initialPolicies[] = ['value' => $p2, 'date' => $d2];
    }
    if (trim((string) $p3) !== '' || trim((string) $d3) !== '') {
        $initialPolicies[] = ['value' => $p3, 'date' => $d3];
    }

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

<!-- قسم أرقام البوليصات وتواريخ الشحن (حتى 3 بوليصات) -->
<div class="panel border border-primary/30 mb-5">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <div>
            <h6 class="font-semibold text-base">أرقام البوليصات وتواريخ الشحن (<span x-text="policies.length"></span> / 3)</h6>
            <small class="text-white-dark">البوليصة الأولى هي الرئيسية للربط، ويمكنك إضافة حتى 3 بوليصات مع تاريخ شحن خاص بكل بوليصة</small>
        </div>
        <button type="button"
                x-show="policies.length < 3"
                @click="addPolicy()"
                class="btn btn-sm btn-outline-primary gap-1">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd" />
            </svg>
            إضافة بوليصة أخرى
        </button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <template x-for="(policy, pIndex) in policies" :key="pIndex">
            <div class="border border-[#e0e6ed] dark:border-[#1b2e4b] rounded-lg p-3.5 bg-[#fafafa] dark:bg-[#121c2c] space-y-3">
                <div class="flex items-center justify-between">
                    <span class="font-semibold text-sm text-primary"
                          x-text="pIndex === 0 ? 'البوليصة 1 (الأساسية)' : 'البوليصة ' + (pIndex + 1) + ' (اختياري)'">
                    </span>
                    <button type="button"
                            x-show="pIndex > 0"
                            @click="removePolicy(pIndex)"
                            class="text-xs text-danger hover:underline">
                        حذف
                    </button>
                </div>

                <div>
                    <label :for="policyFieldName(pIndex)">
                        رقم البوليصة <span x-show="pIndex === 0" class="text-danger">*</span>
                    </label>
                    <input :id="policyFieldName(pIndex)"
                           :name="policyFieldName(pIndex)"
                           type="text"
                           class="form-input"
                           :class="{ 'border-danger text-danger focus:border-danger': policy.exists || policy.localDuplicate }"
                           x-model="policy.value"
                           @input.debounce.400ms="checkAllPolicies(pIndex)"
                           @blur="checkAllPolicies(pIndex)"
                           :required="pIndex === 0" />

                    <div x-show="policy.checking" class="text-xs text-info mt-1" style="display: none;">
                        جاري التحقق من رقم البوليصة...
                    </div>

                    <div x-show="policy.localDuplicate"
                         class="mt-2 p-2 rounded border border-danger bg-danger-light text-danger text-xs"
                         style="display: none;">
                        <strong>تنبيه:</strong> رقم البوليصة مكرر في حقل آخر ضمن نفس الشحنة!
                    </div>

                    <div x-show="!policy.localDuplicate && policy.exists"
                         class="mt-2 p-2.5 rounded border border-danger bg-danger-light text-danger text-xs"
                         style="display: none;">
                        <div class="font-bold mb-1">تنبيه: رقم البوليصة موجود مسبقاً في شحنة أخرى!</div>
                        <div x-show="policy.duplicateShipment">
                            <span>الشركة: <strong x-text="policy.duplicateShipment?.company_name"></strong></span>
                            <span class="mx-1">|</span>
                            <span>التاريخ: <strong x-text="policy.duplicateShipment?.shipping_date || '-'"></strong></span>
                            <div class="mt-0.5">الحاويات: <strong x-text="policy.duplicateShipment?.container_numbers || '-'"></strong></div>
                            <template x-if="policy.duplicateShipment?.url">
                                <a :href="policy.duplicateShipment.url" target="_blank" class="underline font-semibold inline-block mt-1">
                                    عرض الشحنة المسجلة
                                </a>
                            </template>
                        </div>
                    </div>
                </div>

                <div>
                    <label :for="shippingDateFieldName(pIndex)">
                        تاريخ الشحن <span x-show="pIndex === 0" class="text-danger">*</span>
                    </label>
                    <input :id="shippingDateFieldName(pIndex)"
                           :name="shippingDateFieldName(pIndex)"
                           type="date"
                           class="form-input"
                           x-model="policy.date"
                           :required="pIndex === 0" />
                </div>
            </div>
        </template>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-5">
    <div>
        <label for="status">حالة الشحن <span class="text-danger">*</span></label>
        <select id="status" name="status" class="form-select" required>
            <option value="not_shipped" {{ old('status', $shipment->status ?? 'not_shipped') === 'not_shipped' ? 'selected' : '' }}>غير مشحون</option>
            <option value="shipped" {{ old('status', $shipment->status ?? 'not_shipped') === 'shipped' ? 'selected' : '' }}>مشحون</option>
        </select>
    </div>
</div>

<!-- قسم الحاويات -->
<div class="panel border border-primary/30 mb-5">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <div>
            <h6 class="font-semibold text-base">الحاويات التابعة للشحنة (<span x-text="containers.length"></span>)</h6>
            <small class="text-white-dark">يمكنك إضافة حاوية واحدة أو أكثر للشحنة ولكل حاوية وزنها وحجمها وعدد كراتينها</small>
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
        const makePolicyState = (val = '', date = '') => ({
            value: val || '',
            date: date || '',
            checking: false,
            exists: false,
            localDuplicate: false,
            duplicateShipment: null,
            lastChecked: null,
        });

        Alpine.data('shipmentForm', () => ({
            policies: @json($initialPolicies).map(p => makePolicyState(p.value, p.date)),
            ignoreId: @json($ignoreShipmentId),
            containers: @json($initialContainers),

            init() {
                this.refreshLocalDuplicates();
                this.policies.forEach((p, idx) => {
                    if ((p.value || '').trim() !== '') {
                        this.checkPolicyField(idx);
                    }
                });
            },

            policyFieldName(index) {
                if (index === 0) return 'policy_number';
                if (index === 1) return 'policy_number_2';
                return 'policy_number_3';
            },

            shippingDateFieldName(index) {
                if (index === 0) return 'shipping_date';
                if (index === 1) return 'shipping_date_2';
                return 'shipping_date_3';
            },

            addPolicy() {
                if (this.policies.length < 3) {
                    this.policies.push(makePolicyState('', ''));
                }
            },

            removePolicy(index) {
                if (index > 0 && this.policies.length > 1) {
                    this.policies.splice(index, 1);
                    this.refreshLocalDuplicates();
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

            refreshLocalDuplicates() {
                const counts = {};
                this.policies.forEach((p) => {
                    const v = (p.value || '').trim();
                    if (v !== '') {
                        counts[v] = (counts[v] || 0) + 1;
                    }
                });

                this.policies.forEach((p) => {
                    const v = (p.value || '').trim();
                    p.localDuplicate = v !== '' && counts[v] > 1;
                });
            },

            async checkAllPolicies(changedIndex) {
                this.refreshLocalDuplicates();
                await this.checkPolicyField(changedIndex);
            },

            async checkPolicyField(index) {
                const policy = this.policies[index];
                if (!policy) return;

                const value = (policy.value || '').trim();
                if (!value) {
                    policy.exists = false;
                    policy.duplicateShipment = null;
                    policy.lastChecked = '';
                    return;
                }

                policy.checking = true;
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
                    policy.exists = Boolean(data.exists);
                    policy.duplicateShipment = data.shipment || null;
                    policy.lastChecked = value;
                } catch (error) {
                    console.error('Error checking policy number:', error);
                } finally {
                    policy.checking = false;
                }
            },

            async handleSubmit(event) {
                const form = event.target;
                this.refreshLocalDuplicates();

                let needsNetworkCheck = false;
                for (let i = 0; i < this.policies.length; i++) {
                    const v = (this.policies[i].value || '').trim();
                    if (v && v !== this.policies[i].lastChecked) {
                        needsNetworkCheck = true;
                    }
                }

                if (needsNetworkCheck) {
                    event.preventDefault();
                    await Promise.all(
                        this.policies.map((p, idx) => {
                            const v = (p.value || '').trim();
                            return v && v !== p.lastChecked ? this.checkPolicyField(idx) : Promise.resolve();
                        })
                    );

                    const firstBadAfterCheck = this.policies.findIndex(p => p.localDuplicate || p.exists);
                    if (firstBadAfterCheck === -1) {
                        form.submit();
                        return;
                    }
                }

                const badIndex = this.policies.findIndex(p => p.localDuplicate || p.exists);
                if (badIndex !== -1) {
                    event.preventDefault();
                    const fieldEl = document.getElementById(this.policyFieldName(badIndex));
                    if (fieldEl) {
                        fieldEl.focus();
                        fieldEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                    alert(
                        this.policies[badIndex].localDuplicate
                            ? 'يوجد تكرار في أرقام البوليصات داخل نفس الشحنة.'
                            : 'رقم البوليصة مسجل مسبقاً في شحنة أخرى. يرجى استخدام رقم بوليصة مختلف.'
                    );
                }
            }
        }));
    });
</script>
