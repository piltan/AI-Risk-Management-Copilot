
<script setup lang="ts">
import { computed, ref } from 'vue'
import type { RiskPayload } from '../types/risk'

type Locale = 'fa' | 'en'

interface RiskAnalysis {
    title: string
    description: string
    category: string
    context: string
    cause: string
    consequence: string
    likelihood: number
    impact: number
    existingControls: string
    recommendedControls: string[]
    treatmentPlan: string
    response: 'avoid' | 'mitigate' | 'transfer' | 'accept'
    confidence: number
    assumptions: string[]
}

const props = withDefaults(defineProps<{
    locale?: Locale
}>(), {
    locale: 'fa',
})

const emit = defineEmits<{
    apply: [suggestion: Partial<RiskPayload>]
    cancel: []
}>()

const isFa = computed(() => props.locale === 'fa')

const description = ref('')
const context = ref('')
const analysis = ref<RiskAnalysis | null>(null)
const loading = ref(false)
const error = ref('')

const labels = computed(() => isFa.value ? {
    title: 'دستیار هوشمند ارزیابی ریسک',
    subtitle: 'شرح اولیه ریسک را وارد کنید تا دستیار آن را تحلیل کند.',
    description: 'شرح اولیه ریسک',
    descriptionPlaceholder: 'برای مثال: احتمال دسترسی غیرمجاز به اطلاعات مشتریان به دلیل ضعف کنترل دسترسی...',
    context: 'زمینه و شرایط سازمانی',
    contextPlaceholder: 'اطلاعات تکمیلی درباره فرایند، سامانه یا واحد سازمانی...',
    analyze: 'تحلیل ریسک با هوش مصنوعی',
    analyzing: 'در حال تحلیل...',
    result: 'نتیجه تحلیل پیشنهادی',
    cause: 'علل و عوامل ایجاد',
    consequence: 'پیامدهای احتمالی',
    controls: 'کنترل‌های پیشنهادی',
    treatment: 'برنامه درمان پیشنهادی',
    assumptions: 'فرضیات تحلیل',
    confidence: 'میزان اطمینان مدل',
    apply: 'انتقال پیشنهادها به فرم ثبت ریسک',
    cancel: 'بازگشت',
    likelihood: 'احتمال وقوع',
    impact: 'شدت اثر',
    score: 'امتیاز ریسک',
    category: 'دسته‌بندی',
    warning: 'این خروجی پیشنهادی است و باید توسط کارشناس بررسی و تأیید شود.',
    empty: 'پس از تحلیل، پیشنهادهای دستیار در این قسمت نمایش داده می‌شوند.',
    required: 'ابتدا شرح ریسک را وارد کنید.',
    serviceError: 'سرویس هوش مصنوعی در دسترس نیست یا هنوز راه‌اندازی نشده است.',
    low: 'پایین',
    medium: 'متوسط',
    high: 'بالا',
    critical: 'بحرانی',
} : {
    title: 'AI Risk Assessment Assistant',
    subtitle: 'Describe the risk to receive a structured assessment.',
    description: 'Initial risk description',
    descriptionPlaceholder: 'Example: Unauthorized access to customer data due to weak access controls...',
    context: 'Organizational context',
    contextPlaceholder: 'Additional information about the process, system, or department...',
    analyze: 'Analyze with AI',
    analyzing: 'Analyzing...',
    result: 'Suggested assessment',
    cause: 'Causes and drivers',
    consequence: 'Potential consequences',
    controls: 'Recommended controls',
    treatment: 'Suggested treatment plan',
    assumptions: 'Analysis assumptions',
    confidence: 'Model confidence',
    apply: 'Transfer suggestions to risk form',
    cancel: 'Back',
    likelihood: 'Likelihood',
    impact: 'Impact',
    score: 'Risk score',
    category: 'Category',
    warning: 'This is an AI-generated suggestion and requires expert review and approval.',
    empty: 'The assistant results will appear here after analysis.',
    required: 'Please enter a risk description first.',
    serviceError: 'The AI service is unavailable or has not been configured yet.',
    low: 'Low',
    medium: 'Medium',
    high: 'High',
    critical: 'Critical',
})

const score = computed(() => {
    if (!analysis.value) return 0
    return analysis.value.likelihood * analysis.value.impact
})

const riskLevel = computed(() => {
    if (score.value <= 4) return labels.value.low
    if (score.value <= 9) return labels.value.medium
    if (score.value <= 16) return labels.value.high
    return labels.value.critical
})

async function analyze(): Promise<void> {
    error.value = ''
    analysis.value = null

    if (!description.value.trim()) {
        error.value = labels.value.required
        return
    }

    loading.value = true

    try {
        const response = await fetch('/api/ai/risk-assessment', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN':
                    document.querySelector<HTMLMetaElement>(
                        'meta[name="csrf-token"]'
                    )?.content ?? '',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                description: description.value.trim(),
                context: context.value.trim(),
                locale: props.locale,
            }),
        })

        if (!response.ok) {
            throw new Error(`AI service returned ${response.status}`)
        }

        const result = await response.json()
        analysis.value = result.data as RiskAnalysis

        validateAnalysis(analysis.value)
    } catch (err) {
        console.error('AI risk assessment failed:', err)
        error.value = labels.value.serviceError
    } finally {
        loading.value = false
    }
}

function validateAnalysis(result: RiskAnalysis): void {
    const validScore =
        Number.isInteger(result.likelihood) &&
        Number.isInteger(result.impact) &&
        result.likelihood >= 1 &&
        result.likelihood <= 5 &&
        result.impact >= 1 &&
        result.impact <= 5

    if (!validScore) {
        analysis.value = null
        throw new Error('Invalid likelihood or impact in AI response')
    }

    if (
        !result.title ||
        !result.description ||
        !Array.isArray(result.recommendedControls)
    ) {
        analysis.value = null
        throw new Error('Invalid AI response structure')
    }
}

function applySuggestion(): void {
    if (!analysis.value) return

    const result = analysis.value

    emit('apply', {
        title: result.title,
        description: result.description,
        category: result.category || 'operational',
        context: result.context || context.value,
        cause: result.cause,
        consequence: result.consequence,
        inherentLikelihood: result.likelihood,
        inherentImpact: result.impact,

        // این مقادیر باید پس از بررسی کنترل‌های موجود توسط کاربر تأیید شوند.
        residualLikelihood: result.likelihood,
        residualImpact: result.impact,

        // سطح هدف فعلاً برابر ارزیابی اولیه است و باید توسط کاربر تعیین شود.
        targetLikelihood: result.likelihood,
        targetImpact: result.impact,

        existingControls: result.existingControls || '',
        treatmentPlan: [
            result.treatmentPlan,
            ...result.recommendedControls.map(item => `- ${item}`),
        ].filter(Boolean).join('\n'),
        response: result.response || 'mitigate',
        status: 'open',
    })
}
</script>

<template>
    <div class="ai-assistant" :dir="isFa ? 'rtl' : 'ltr'">
        <header class="assistant-header">
            <div class="assistant-icon">✦</div>
            <div>
                <h2>{{ labels.title }}</h2>
                <p>{{ labels.subtitle }}</p>
            </div>
        </header>

        <section class="input-panel">
            <div class="field">
                <label>{{ labels.description }} *</label>
                <textarea
                    v-model="description"
                    rows="5"
                    :placeholder="labels.descriptionPlaceholder"
                    :disabled="loading"
                />
            </div>

            <div class="field">
                <label>{{ labels.context }}</label>
                <textarea
                    v-model="context"
                    rows="3"
                    :placeholder="labels.contextPlaceholder"
                    :disabled="loading"
                />
            </div>

            <button
                class="analyze-button"
                type="button"
                :disabled="loading"
                @click="analyze"
            >
                {{ loading ? labels.analyzing : labels.analyze }}
            </button>

            <p v-if="error" class="error-message">
                {{ error }}
            </p>
        </section>

        <section class="result-panel">
            <h3>{{ labels.result }}</h3>

            <div v-if="!analysis" class="empty-state">
                {{ labels.empty }}
            </div>

            <template v-else>
                <div class="risk-summary">
                    <h4>{{ analysis.title }}</h4>
                    <p>{{ analysis.description }}</p>

                    <div class="score-grid">
                        <div class="score-item">
                            <span>{{ labels.likelihood }}</span>
                            <strong>{{ analysis.likelihood }}/5</strong>
                        </div>
                        <div class="score-item">
                            <span>{{ labels.impact }}</span>
                            <strong>{{ analysis.impact }}/5</strong>
                        </div>
                        <div class="score-item">
                            <span>{{ labels.score }}</span>
                            <strong>{{ score }} - {{ riskLevel }}</strong>
                        </div>
                    </div>

                    <div class="confidence">
                        {{ labels.confidence }}:
                        {{ analysis.confidence }}%
                    </div>
                </div>

                <div class="result-section">
                    <h4>{{ labels.cause }}</h4>
                    <p>{{ analysis.cause }}</p>
                </div>

                <div class="result-section">
                    <h4>{{ labels.consequence }}</h4>
                    <p>{{ analysis.consequence }}</p>
                </div>

                <div class="result-section">
                    <h4>{{ labels.controls }}</h4>
                    <ul>
                        <li
                            v-for="(item, index) in analysis.recommendedControls"
                            :key="index"
                        >
                            {{ item }}
                        </li>
                    </ul>
                </div>

                <div class="result-section">
                    <h4>{{ labels.treatment }}</h4>
                    <p>{{ analysis.treatmentPlan }}</p>
                </div>

                <div class="result-section" v-if="analysis.assumptions?.length">
                    <h4>{{ labels.assumptions }}</h4>
                    <ul>
                        <li
                            v-for="(item, index) in analysis.assumptions"
                            :key="index"
                        >
                            {{ item }}
                        </li>
                    </ul>
                </div>

                <div class="approval-warning">
                    <strong>!</strong>
                    {{ labels.warning }}
                </div>

                <button
                    class="apply-button"
                    type="button"
                    @click="applySuggestion"
                >
                    {{ labels.apply }}
                </button>
            </template>
        </section>

        <footer class="assistant-footer">
            <button type="button" class="back-button" @click="emit('cancel')">
                {{ labels.cancel }}
            </button>
        </footer>
    </div>
</template>

<style scoped>
.ai-assistant {
    width: 100%;
    color: var(--text-primary, #1e293b);
}

.assistant-header {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 24px;
}

.assistant-icon {
    width: 46px;
    height: 46px;
    border-radius: 13px;
    display: grid;
    place-items: center;
    background: #ede9fe;
    color: #6d28d9;
    font-size: 27px;
}

.assistant-header h2 {
    margin: 0 0 6px;
    font-size: 21px;
}

.assistant-header p {
    margin: 0;
    color: var(--text-secondary, #64748b);
    font-size: 13px;
}

.input-panel,
.result-panel {
    padding: 22px;
    margin-bottom: 20px;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    background: var(--surface-color, #fff);
}

.field {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-bottom: 17px;
}

.field label {
    font-size: 13px;
    font-weight: 600;
}

.field textarea {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 8px;
    padding: 12px;
    font: inherit;
    font-size: 13px;
    resize: vertical;
    background: var(--input-background, #fff);
    color: inherit;
}

.analyze-button,
.apply-button {
    border: 0;
    border-radius: 8px;
    padding: 12px 20px;
    color: white;
    background: #6d28d9;
    font: inherit;
    font-size: 13px;
    cursor: pointer;
}

.analyze-button:disabled {
    opacity: 0.6;
    cursor: wait;
}

.result-panel h3 {
    margin: 0 0 18px;
    font-size: 17px;
}

.empty-state {
    padding: 35px 15px;
    text-align: center;
    color: var(--text-secondary, #64748b);
    font-size: 13px;
}

.risk-summary {
    padding: 18px;
    border-radius: 10px;
    background: var(--score-background, #f1f5f9);
}

.risk-summary h4 {
    margin: 0 0 10px;
}

.risk-summary p,
.result-section p {
    font-size: 13px;
    line-height: 1.9;
}

.score-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    margin-top: 18px;
}

.score-item {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 12px;
    border-radius: 8px;
    background: var(--surface-color, white);
}

.score-item span,
.confidence {
    font-size: 12px;
    color: var(--text-secondary, #64748b);
}

.score-item strong {
    font-size: 17px;
}

.confidence {
    margin-top: 14px;
}

.result-section {
    padding: 17px 0;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
}

.result-section h4 {
    margin: 0 0 9px;
    font-size: 14px;
}

.result-section p,
.result-section ul {
    margin: 0;
    font-size: 13px;
    line-height: 2;
}

.result-section ul {
    padding-inline-start: 22px;
}

.approval-warning {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 18px 0;
    padding: 13px;
    border-radius: 8px;
    background: #fff7ed;
    color: #9a3412;
    font-size: 12px;
    line-height: 1.8;
}

.approval-warning strong {
    font-size: 20px;
}

.error-message {
    color: #dc2626;
    font-size: 13px;
    margin-top: 12px;
}

.assistant-footer {
    display: flex;
    justify-content: flex-start;
}

.back-button {
    border: 0;
    border-radius: 8px;
    padding: 10px 20px;
    background: #e2e8f0;
    color: #334155;
    font: inherit;
    cursor: pointer;
}

@media (max-width: 650px) {
    .score-grid {
        grid-template-columns: 1fr;
    }

    .input-panel,
    .result-panel {
        padding: 15px;
    }
}
</style>
