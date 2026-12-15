
<script setup lang="ts">
import { computed, reactive, watch } from 'vue'
import type {
    RiskPayload,
    RiskResponse,
    RiskStatus,
} from '../types/risk'

const props = defineProps<{
    initialData?: Partial<RiskPayload>
}>()

const emit = defineEmits<{
    save: [payload: RiskPayload]
    cancel: []
}>()

const form = reactive<RiskPayload>({
    title: '',
    description: '',
    category: 'operational',
    owner: '',
    context: '',
    cause: '',
    consequence: '',
    inherentLikelihood: 3,
    inherentImpact: 3,
    residualLikelihood: 2,
    residualImpact: 2,
    targetLikelihood: 1,
    targetImpact: 2,
    response: 'mitigate',
    existingControls: '',
    treatmentPlan: '',
    targetDate: '',
    status: 'open',
})

const errors = reactive({
    title: '',
    category: '',
    owner: '',
})

const isEditing = computed(() => Boolean(form.id))

const inherentScore = computed(
    () => form.inherentLikelihood * form.inherentImpact
)

const residualScore = computed(
    () => form.residualLikelihood * form.residualImpact
)

const targetScore = computed(
    () => form.targetLikelihood * form.targetImpact
)

function getRiskLevel(score: number): string {
    if (score <= 4) return 'پایین'
    if (score <= 9) return 'متوسط'
    if (score <= 16) return 'بالا'
    return 'بحرانی'
}

function resetForm(): void {
    Object.assign(form, {
        id: undefined,
        title: '',
        description: '',
        category: 'operational',
        owner: '',
        context: '',
        cause: '',
        consequence: '',
        inherentLikelihood: 3,
        inherentImpact: 3,
        residualLikelihood: 2,
        residualImpact: 2,
        targetLikelihood: 1,
        targetImpact: 2,
        response: 'mitigate' as RiskResponse,
        existingControls: '',
        treatmentPlan: '',
        targetDate: '',
        status: 'open' as RiskStatus,
        createdAt: undefined,
        updatedAt: undefined,
    })

    Object.keys(errors).forEach(key => {
        errors[key as keyof typeof errors] = ''
    })
}

function loadInitialData(): void {
    resetForm()

    if (props.initialData) {
        Object.assign(form, props.initialData)
    }
}

watch(
    () => props.initialData,
    loadInitialData,
    { immediate: true, deep: true }
)

function validate(): boolean {
    errors.title = ''
    errors.category = ''
    errors.owner = ''

    let valid = true

    if (!form.title.trim()) {
        errors.title = 'عنوان ریسک الزامی است.'
        valid = false
    }

    if (!form.category) {
        errors.category = 'انتخاب دسته‌بندی الزامی است.'
        valid = false
    }

    if (!form.owner.trim()) {
        errors.owner = 'تعیین مالک ریسک الزامی است.'
        valid = false
    }

    return valid
}

function submitForm(): void {
    if (!validate()) return

    const payload: RiskPayload = {
        ...form,
        title: form.title.trim(),
        owner: form.owner.trim(),
        inherentLikelihood: Number(form.inherentLikelihood),
        inherentImpact: Number(form.inherentImpact),
        residualLikelihood: Number(form.residualLikelihood),
        residualImpact: Number(form.residualImpact),
        targetLikelihood: Number(form.targetLikelihood),
        targetImpact: Number(form.targetImpact),
    }

    emit('save', payload)
}

function cancelForm(): void {
    emit('cancel')
}
</script>

<template>
    <div class="risk-form" dir="rtl">
        <div class="form-header">
            <div>
                <h2>{{ isEditing ? 'ویرایش ریسک' : 'ثبت ریسک جدید' }}</h2>
                <p>اطلاعات ریسک را تکمیل و ارزیابی آن را ثبت کنید.</p>
            </div>

            <button
                type="button"
                class="close-button"
                @click="cancelForm"
                aria-label="بستن فرم"
            >
                ×
            </button>
        </div>

        <form @submit.prevent="submitForm">
            <section class="form-section">
                <h3>۱. اطلاعات پایه ریسک</h3>

                <div class="form-grid">
                    <div class="field full-width">
                        <label for="risk-title">عنوان ریسک *</label>
                        <input
                            id="risk-title"
                            v-model="form.title"
                            type="text"
                            placeholder="عنوان ریسک را وارد کنید"
                        />
                        <span v-if="errors.title" class="error">
                            {{ errors.title }}
                        </span>
                    </div>

                    <div class="field">
                        <label for="risk-category">دسته‌بندی *</label>
                        <select
                            id="risk-category"
                            v-model="form.category"
                        >
                            <option value="strategic">استراتژیک</option>
                            <option value="operational">عملیاتی</option>
                            <option value="financial">مالی</option>
                            <option value="compliance">تطبیق و مقررات</option>
                            <option value="technology">فناوری اطلاعات</option>
                            <option value="cybersecurity">امنیت سایبری</option>
                            <option value="legal">حقوقی</option>
                            <option value="reputational">اعتباری و شهرت</option>
                            <option value="environmental">محیط‌زیستی</option>
                            <option value="other">سایر</option>
                        </select>
                        <span v-if="errors.category" class="error">
                            {{ errors.category }}
                        </span>
                    </div>

                    <div class="field">
                        <label for="risk-owner">مالک ریسک *</label>
                        <input
                            id="risk-owner"
                            v-model="form.owner"
                            type="text"
                            placeholder="نام مسئول ریسک"
                        />
                        <span v-if="errors.owner" class="error">
                            {{ errors.owner }}
                        </span>
                    </div>

                    <div class="field full-width">
                        <label for="risk-description">شرح ریسک</label>
                        <textarea
                            id="risk-description"
                            v-model="form.description"
                            rows="3"
                            placeholder="شرح مختصری از ریسک"
                        />
                    </div>

                    <div class="field full-width">
                        <label for="risk-context">زمینه و شرایط وقوع</label>
                        <textarea
                            id="risk-context"
                            v-model="form.context"
                            rows="2"
                            placeholder="شرایط و زمینه مرتبط با ریسک"
                        />
                    </div>

                    <div class="field">
                        <label for="risk-cause">علت یا عوامل ایجاد</label>
                        <textarea
                            id="risk-cause"
                            v-model="form.cause"
                            rows="2"
                            placeholder="علل اصلی ایجاد ریسک"
                        />
                    </div>

                    <div class="field">
                        <label for="risk-consequence">پیامدهای احتمالی</label>
                        <textarea
                            id="risk-consequence"
                            v-model="form.consequence"
                            rows="2"
                            placeholder="پیامدهای تحقق ریسک"
                        />
                    </div>
                </div>
            </section>

            <section class="form-section">
                <h3>۲. ارزیابی ریسک ذاتی</h3>
                <p class="section-description">
                    ارزیابی ریسک پیش از در نظر گرفتن کنترل‌های موجود
                </p>

                <div class="assessment-grid">
                    <div class="field">
                        <label for="inherent-likelihood">احتمال وقوع</label>
                        <select
                            id="inherent-likelihood"
                            v-model.number="form.inherentLikelihood"
                        >
                            <option :value="1">۱ - بسیار کم</option>
                            <option :value="2">۲ - کم</option>
                            <option :value="3">۳ - متوسط</option>
                            <option :value="4">۴ - زیاد</option>
                            <option :value="5">۵ - بسیار زیاد</option>
                        </select>
                    </div>

                    <div class="field">
                        <label for="inherent-impact">شدت اثر</label>
                        <select
                            id="inherent-impact"
                            v-model.number="form.inherentImpact"
                        >
                            <option :value="1">۱ - ناچیز</option>
                            <option :value="2">۲ - کم</option>
                            <option :value="3">۳ - متوسط</option>
                            <option :value="4">۴ - زیاد</option>
                            <option :value="5">۵ - بحرانی</option>
                        </select>
                    </div>

                    <div class="score-card">
                        <span>امتیاز ریسک ذاتی</span>
                        <strong>{{ inherentScore }}</strong>
                        <small>{{ getRiskLevel(inherentScore) }}</small>
                    </div>
                </div>
            </section>

            <section class="form-section">
                <h3>۳. کنترل‌های موجود</h3>

                <div class="field">
                    <label for="existing-controls">
                        کنترل‌ها و اقدامات فعلی
                    </label>
                    <textarea
                        id="existing-controls"
                        v-model="form.existingControls"
                        rows="3"
                        placeholder="کنترل‌های فعلی سازمان برای مدیریت این ریسک"
                    />
                </div>
            </section>

            <section class="form-section">
                <h3>۴. ارزیابی ریسک باقیمانده</h3>
                <p class="section-description">
                    ارزیابی پس از لحاظ کردن کنترل‌های موجود
                </p>

                <div class="assessment-grid">
                    <div class="field">
                        <label for="residual-likelihood">احتمال وقوع</label>
                        <select
                            id="residual-likelihood"
                            v-model.number="form.residualLikelihood"
                        >
                            <option :value="1">۱ - بسیار کم</option>
                            <option :value="2">۲ - کم</option>
                            <option :value="3">۳ - متوسط</option>
                            <option :value="4">۴ - زیاد</option>
                            <option :value="5">۵ - بسیار زیاد</option>
                        </select>
                    </div>

                    <div class="field">
                        <label for="residual-impact">شدت اثر</label>
                        <select
                            id="residual-impact"
                            v-model.number="form.residualImpact"
                        >
                            <option :value="1">۱ - ناچیز</option>
                            <option :value="2">۲ - کم</option>
                            <option :value="3">۳ - متوسط</option>
                            <option :value="4">۴ - زیاد</option>
                            <option :value="5">۵ - بحرانی</option>
                        </select>
                    </div>

                    <div class="score-card">
                        <span>امتیاز ریسک باقیمانده</span>
                        <strong>{{ residualScore }}</strong>
                        <small>{{ getRiskLevel(residualScore) }}</small>
                    </div>
                </div>
            </section>

            <section class="form-section">
                <h3>۵. برنامه پاسخ و درمان ریسک</h3>

                <div class="form-grid">
                    <div class="field">
                        <label for="risk-response">راهبرد پاسخ</label>
                        <select id="risk-response" v-model="form.response">
                            <option value="avoid">اجتناب (Avoid)</option>
                            <option value="mitigate">کاهش (Mitigate)</option>
                            <option value="transfer">انتقال (Transfer)</option>
                            <option value="accept">پذیرش (Accept)</option>
                        </select>
                    </div>

                    <div class="field">
                        <label for="risk-status">وضعیت ریسک</label>
                        <select id="risk-status" v-model="form.status">
                            <option value="open">باز</option>
                            <option value="inProgress">در حال اقدام</option>
                            <option value="closed">بسته‌شده</option>
                            <option value="accepted">پذیرفته‌شده</option>
                        </select>
                    </div>

                    <div class="field full-width">
                        <label for="treatment-plan">برنامه اقدام و درمان</label>
                        <textarea
                            id="treatment-plan"
                            v-model="form.treatmentPlan"
                            rows="3"
                            placeholder="اقدامات موردنیاز برای مدیریت ریسک"
                        />
                    </div>

                    <div class="field">
                        <label for="target-date">مهلت اجرای برنامه</label>
                        <input
                            id="target-date"
                            v-model="form.targetDate"
                            type="date"
                        />
                    </div>
                </div>
            </section>

            <section class="form-section">
                <h3>۶. سطح ریسک هدف</h3>
                <p class="section-description">
                    سطح ریسک مورد انتظار پس از اجرای برنامه درمان
                </p>

                <div class="assessment-grid">
                    <div class="field">
                        <label for="target-likelihood">احتمال وقوع هدف</label>
                        <select
                            id="target-likelihood"
                            v-model.number="form.targetLikelihood"
                        >
                            <option :value="1">۱ - بسیار کم</option>
                            <option :value="2">۲ - کم</option>
                            <option :value="3">۳ - متوسط</option>
                            <option :value="4">۴ - زیاد</option>
                            <option :value="5">۵ - بسیار زیاد</option>
                        </select>
                    </div>

                    <div class="field">
                        <label for="target-impact">شدت اثر هدف</label>
                        <select
                            id="target-impact"
                            v-model.number="form.targetImpact"
                        >
                            <option :value="1">۱ - ناچیز</option>
                            <option :value="2">۲ - کم</option>
                            <option :value="3">۳ - متوسط</option>
                            <option :value="4">۴ - زیاد</option>
                            <option :value="5">۵ - بحرانی</option>
                        </select>
                    </div>

                    <div class="score-card">
                        <span>امتیاز ریسک هدف</span>
                        <strong>{{ targetScore }}</strong>
                        <small>{{ getRiskLevel(targetScore) }}</small>
                    </div>
                </div>
            </section>

            <div class="form-actions">
                <button type="button" class="btn-secondary" @click="cancelForm">
                    انصراف
                </button>

                <button type="submit" class="btn-primary">
                    {{ isEditing ? 'ذخیره تغییرات' : 'ثبت ریسک' }}
                </button>
            </div>
        </form>
    </div>
</template>

<style scoped>
.risk-form {
    width: 100%;
    color: var(--text-primary, #1e293b);
}

.form-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 24px;
}

.form-header h2 {
    margin: 0 0 6px;
    font-size: 22px;
}

.form-header p,
.section-description {
    color: var(--text-secondary, #64748b);
    font-size: 13px;
    margin: 0;
}

.close-button {
    border: 0;
    background: transparent;
    font-size: 28px;
    cursor: pointer;
    color: #64748b;
}

.form-section {
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 18px;
    background: var(--surface-color, #fff);
}

.form-section h3 {
    font-size: 16px;
    margin: 0 0 18px;
}

.section-description {
    margin: -10px 0 18px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.assessment-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    align-items: end;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 0;
}

.full-width {
    grid-column: 1 / -1;
}

.field label {
    font-size: 13px;
    font-weight: 600;
}

.field input,
.field select,
.field textarea {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 8px;
    padding: 10px 12px;
    background: var(--input-background, #fff);
    color: inherit;
    font: inherit;
    font-size: 13px;
}

.field textarea {
    resize: vertical;
    min-height: 76px;
}

.field input:focus,
.field select:focus,
.field textarea:focus {
    outline: 2px solid #93c5fd;
    border-color: #3b82f6;
}

.error {
    color: #dc2626;
    font-size: 12px;
}

.score-card {
    min-height: 88px;
    border-radius: 10px;
    padding: 12px;
    background: var(--score-background, #f1f5f9);
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    gap: 5px;
}

.score-card span {
    font-size: 12px;
    color: var(--text-secondary, #64748b);
}

.score-card strong {
    font-size: 26px;
    line-height: 1.2;
}

.score-card small {
    font-size: 12px;
    color: var(--text-secondary, #64748b);
}

.form-actions {
    display: flex;
    justify-content: flex-start;
    gap: 10px;
    margin-top: 24px;
}

.form-actions button {
    border: 0;
    border-radius: 8px;
    padding: 11px 24px;
    font: inherit;
    font-size: 13px;
    cursor: pointer;
}

.btn-primary {
    background: #2563eb;
    color: white;
}

.btn-secondary {
    background: #e2e8f0;
    color: #334155;
}

@media (max-width: 700px) {
    .form-grid,
    .assessment-grid {
        grid-template-columns: 1fr;
    }

    .form-section {
        padding: 14px;
    }

    .form-header h2 {
        font-size: 19px;
    }
}
</style>
