
<script setup lang="ts">
import { computed, reactive } from 'vue'
import { useI18n } from '../i18n'

const { t, locale, direction } = useI18n()

type RiskLevel = 'low' | 'medium' | 'high' | 'critical'

type RiskStatus =
    | 'open'
    | 'inProgress'
    | 'closed'
    | 'accepted'

type RiskResponse =
    | 'avoid'
    | 'mitigate'
    | 'transfer'
    | 'accept'

interface RiskFormPayload {
    id?: string
    title: string
    description: string
    category: string
    owner: string
    context: string
    cause: string
    consequence: string
    inherentLikelihood: number
    inherentImpact: number
    residualLikelihood: number
    residualImpact: number
    targetLikelihood: number
    targetImpact: number
    inherentScore: number
    residualScore: number
    targetScore: number
    response: RiskResponse
    existingControls: string
    treatmentPlan: string
    targetDate: string
    status: RiskStatus
}

const props = defineProps<{
    initialData?: Partial<RiskFormPayload>
}>()

const emit = defineEmits<{
    (event: 'save', payload: RiskFormPayload): void
    (event: 'cancel'): void
}>()

const form = reactive({
    id: props.initialData?.id,
    title: props.initialData?.title ?? '',
    description: props.initialData?.description ?? '',
    category: props.initialData?.category ?? '',
    owner: props.initialData?.owner ?? '',
    context: props.initialData?.context ?? '',
    cause: props.initialData?.cause ?? '',
    consequence: props.initialData?.consequence ?? '',
    inherentLikelihood: props.initialData?.inherentLikelihood ?? 3,
    inherentImpact: props.initialData?.inherentImpact ?? 3,
    residualLikelihood: props.initialData?.residualLikelihood ?? 2,
    residualImpact: props.initialData?.residualImpact ?? 2,
    targetLikelihood: props.initialData?.targetLikelihood ?? 1,
    targetImpact: props.initialData?.targetImpact ?? 2,
    response: props.initialData?.response ?? 'mitigate' as RiskResponse,
    existingControls: props.initialData?.existingControls ?? '',
    treatmentPlan: props.initialData?.treatmentPlan ?? '',
    targetDate: props.initialData?.targetDate ?? '',
    status: props.initialData?.status ?? 'open' as RiskStatus,
})

const errors = reactive({
    title: '',
    category: '',
    owner: '',
})

/*
 * موقت برای MVP.
 * آستانه‌ها در نسخه نهایی باید قابل تنظیم
 * برای هر سازمان و مدل ریسک باشند.
 */
const riskThresholds = {
    low: 4,
    medium: 9,
    high: 16,
}

function getRiskLevel(score: number): RiskLevel {
    if (score <= riskThresholds.low) return 'low'
    if (score <= riskThresholds.medium) return 'medium'
    if (score <= riskThresholds.high) return 'high'
    return 'critical'
}

const inherentScore = computed(
    () => form.inherentLikelihood * form.inherentImpact
)

const residualScore = computed(
    () => form.residualLikelihood * form.residualImpact
)

const targetScore = computed(
    () => form.targetLikelihood * form.targetImpact
)

const numberFormatter = computed(() =>
    new Intl.NumberFormat(
        locale.value === 'fa' ? 'fa-IR' : 'en-US'
    )
)

function formatNumber(value: number): string {
    return numberFormatter.value.format(value)
}

function levelLabel(score: number): string {
    return t(`riskLevels.${getRiskLevel(score)}`)
}

function validate(): boolean {
    errors.title = ''
    errors.category = ''
    errors.owner = ''

    if (!form.title.trim()) {
        errors.title = t('riskForm.validation.title')
    }

    if (!form.category.trim()) {
        errors.category = t('riskForm.validation.category')
    }

    if (!form.owner.trim()) {
        errors.owner = t('riskForm.validation.owner')
    }

    return !errors.title && !errors.category && !errors.owner
}

function saveRisk(): void {
    if (!validate()) return

    emit('save', {
        ...form,
        title: form.title.trim(),
        description: form.description.trim(),
        category: form.category.trim(),
        owner: form.owner.trim(),
        context: form.context.trim(),
        cause: form.cause.trim(),
        consequence: form.consequence.trim(),
        existingControls: form.existingControls.trim(),
        treatmentPlan: form.treatmentPlan.trim(),
        inherentScore: inherentScore.value,
        residualScore: residualScore.value,
        targetScore: targetScore.value,
    })
}

const isEditing = computed(() => Boolean(form.id))
</script>

<template>
    <section class="risk-form" :dir="direction">
        <header class="form-header">
            <div>
                <h2>
                    {{ isEditing ? t('riskForm.editTitle') : t('riskForm.createTitle') }}
                </h2>
                <p>{{ t('riskForm.description') }}</p>
            </div>

            <button
                type="button"
                class="close-button"
                @click="emit('cancel')"
            >
                ×
            </button>
        </header>

        <form @submit.prevent="saveRisk">
            <section class="form-section">
                <h3>{{ t('riskForm.basicInformation') }}</h3>

                <div class="form-grid">
                    <label class="field full">
                        <span>{{ t('riskForm.title') }} *</span>
                        <input
                            v-model="form.title"
                            type="text"
                            maxlength="250"
                            :placeholder="t('riskForm.titlePlaceholder')"
                        />
                        <small v-if="errors.title" class="error">
                            {{ errors.title }}
                        </small>
                    </label>

                    <label class="field">
                        <span>{{ t('riskForm.category') }} *</span>
                        <input
                            v-model="form.category"
                            type="text"
                            :placeholder="t('riskForm.categoryPlaceholder')"
                        />
                        <small v-if="errors.category" class="error">
                            {{ errors.category }}
                        </small>
                    </label>

                    <label class="field">
                        <span>{{ t('riskForm.owner') }} *</span>
                        <input
                            v-model="form.owner"
                            type="text"
                            :placeholder="t('riskForm.ownerPlaceholder')"
                        />
                        <small v-if="errors.owner" class="error">
                            {{ errors.owner }}
                        </small>
                    </label>

                    <label class="field full">
                        <span>{{ t('riskForm.descriptionField') }}</span>
                        <textarea v-model="form.description" rows="3" />
                    </label>

                    <label class="field full">
                        <span>{{ t('riskForm.context') }}</span>
                        <textarea v-model="form.context" rows="2" />
                    </label>

                    <label class="field">
                        <span>{{ t('riskForm.cause') }}</span>
                        <textarea v-model="form.cause" rows="2" />
                    </label>

                    <label class="field">
                        <span>{{ t('riskForm.consequence') }}</span>
                        <textarea v-model="form.consequence" rows="2" />
                    </label>
                </div>
            </section>

            <section class="form-section">
                <h3>{{ t('riskForm.assessment') }}</h3>
                <p class="section-description">
                    {{ t('riskForm.scaleDescription') }}
                </p>

                <div class="assessment-grid">
                    <div class="assessment-card">
                        <h4>{{ t('riskForm.inherentRisk') }}</h4>

                        <label class="field">
                            <span>{{ t('risk.probability') }}</span>
                            <select v-model.number="form.inherentLikelihood">
                                <option v-for="n in 5" :key="n" :value="n">
                                    {{ formatNumber(n) }}
                                </option>
                            </select>
                        </label>

                        <label class="field">
                            <span>{{ t('risk.impact') }}</span>
                            <select v-model.number="form.inherentImpact">
                                <option v-for="n in 5" :key="n" :value="n">
                                    {{ formatNumber(n) }}
                                </option>
                            </select>
                        </label>

                        <div class="score">
                            <strong>{{ formatNumber(inherentScore) }}</strong>
                            <span>{{ levelLabel(inherentScore) }}</span>
                        </div>
                    </div>

                    <div class="assessment-card">
                        <h4>{{ t('risk.residual') }}</h4>

                        <label class="field">
                            <span>{{ t('risk.probability') }}</span>
                            <select v-model.number="form.residualLikelihood">
                                <option v-for="n in 5" :key="n" :value="n">
                                    {{ formatNumber(n) }}
                                </option>
                            </select>
                        </label>

                        <label class="field">
                            <span>{{ t('risk.impact') }}</span>
                            <select v-model.number="form.residualImpact">
                                <option v-for="n in 5" :key="n" :value="n">
                                    {{ formatNumber(n) }}
                                </option>
                            </select>
                        </label>

                        <div class="score">
                            <strong>{{ formatNumber(residualScore) }}</strong>
                            <span>{{ levelLabel(residualScore) }}</span>
                        </div>
                    </div>

                    <div class="assessment-card">
                        <h4>{{ t('riskForm.targetRisk') }}</h4>

                        <label class="field">
                            <span>{{ t('risk.probability') }}</span>
                            <select v-model.number="form.targetLikelihood">
                                <option v-for="n in 5" :key="n" :value="n">
                                    {{ formatNumber(n) }}
                                </option>
                            </select>
                        </label>

                        <label class="field">
                            <span>{{ t('risk.impact') }}</span>
                            <select v-model.number="form.targetImpact">
                                <option v-for="n in 5" :key="n" :value="n">
                                    {{ formatNumber(n) }}
                                </option>
                            </select>
                        </label>

                        <div class="score">
                            <strong>{{ formatNumber(targetScore) }}</strong>
                            <span>{{ levelLabel(targetScore) }}</span>
                        </div>
                    </div>
                </div>
            </section>

            <section class="form-section">
                <h3>{{ t('riskForm.treatment') }}</h3>

                <div class="form-grid">
                    <label class="field">
                        <span>{{ t('riskForm.response') }}</span>
                        <select v-model="form.response">
                            <option value="avoid">{{ t('riskForm.avoid') }}</option>
                            <option value="mitigate">{{ t('riskForm.mitigate') }}</option>
                            <option value="transfer">{{ t('riskForm.transfer') }}</option>
                            <option value="accept">{{ t('riskForm.accept') }}</option>
                        </select>
                    </label>

                    <label class="field">
                        <span>{{ t('risk.status') }}</span>
                        <select v-model="form.status">
                            <option value="open">{{ t('status.open') }}</option>
                            <option value="inProgress">{{ t('status.inProgress') }}</option>
                            <option value="closed">{{ t('status.closed') }}</option>
                            <option value="accepted">{{ t('status.accepted') }}</option>
                        </select>
                    </label>

                    <label class="field full">
                        <span>{{ t('riskForm.existingControls') }}</span>
                        <textarea v-model="form.existingControls" rows="3" />
                    </label>

                    <label class="field full">
                        <span>{{ t('riskForm.treatmentPlan') }}</span>
                        <textarea v-model="form.treatmentPlan" rows="3" />
                    </label>

                    <label class="field">
                        <span>{{ t('riskForm.targetDate') }}</span>
                        <input v-model="form.targetDate" type="date" />
                    </label>
                </div>
            </section>

            <footer class="form-actions">
                <button type="button" class="secondary-button" @click="emit('cancel')">
                    {{ t('common.cancel') }}
                </button>

                <button type="submit" class="primary-button">
                    {{ t('common.save') }}
                </button>
            </footer>
        </form>
    </section>
</template>

<style scoped>
.risk-form {
    width: 100%;
    color: #1e293b;
}

.form-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 24px;
}

.form-header h2 {
    margin: 0 0 7px;
    font-size: 21px;
}

.form-header p,
.section-description {
    margin: 0;
    color: #64748b;
    font-size: 13px;
}

.close-button {
    width: 34px;
    height: 34px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: white;
    color: #64748b;
    font-size: 24px;
}

.form-section {
    margin-bottom: 24px;
    padding: 22px;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
}

.form-section h3 {
    margin: 0 0 18px;
    font-size: 16px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
    color: #475569;
    font-size: 13px;
}

.field.full {
    grid-column: 1 / -1;
}

.field input,
.field select,
.field textarea {
    width: 100%;
    min-height: 42px;
    padding: 10px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #fff;
    color: #1e293b;
    outline: none;
}

.field textarea {
    resize: vertical;
}

.field input:focus,
.field select:focus,
.field textarea:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgb(37 99 235 / 10%);
}

.error {
    color: #dc2626;
}

.assessment-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-top: 18px;
}

.assessment-card {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 16px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #f8fafc;
}

.assessment-card h4 {
    margin: 0;
    font-size: 14px;
}

.score {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-top: 12px;
    border-top: 1px solid #e2e8f0;
}

.score strong {
    font-size: 24px;
    color: #1d4ed8;
}

.score span {
    font-size: 12px;
    color: #475569;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 20px;
}

.form-actions button {
    min-width: 110px;
    padding: 11px 20px;
    border-radius: 8px;
    font-weight: 600;
}

.primary-button {
    border: 1px solid #1d4ed8;
    background: #2563eb;
    color: #fff;
}

.secondary-button {
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #475569;
}

@media (max-width: 760px) {
    .assessment-grid {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .field.full {
        grid-column: auto;
    }

    .form-section {
        padding: 16px;
    }
}
</style>
