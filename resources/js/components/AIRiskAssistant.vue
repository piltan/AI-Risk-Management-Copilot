
<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import type { RiskPayload } from '../types/risk'

type Locale = 'fa' | 'en'

type AnalysisStatus =
    | 'queued'
    | 'processing'
    | 'completed'
    | 'failed'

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

interface ApiResponse<T> {
    success: boolean
    data: T
    message?: string
}

interface AnalysisSubmission {
    id: string
    status: AnalysisStatus
}

interface AnalysisStatusResponse {
    id: string
    status: AnalysisStatus
    result?: RiskAnalysis
    error?: {
        code: string
        message: string
    }
}

const props = withDefaults(defineProps<{
    locale?: Locale
    tenantId: string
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
const queueStatus = ref<AnalysisStatus | null>(null)

const POLLING_INTERVAL = 3000
const MAX_POLL_ATTEMPTS = 100

let abortController: AbortController | null = null

const labels = computed(() => isFa.value ? {
    title: 'دستیار هوشمند ارزیابی ریسک',
    subtitle: 'شرح اولیه ریسک را وارد کنید تا دستیار آن را تحلیل کند.',
    description: 'شرح اولیه ریسک',
    descriptionPlaceholder: 'برای مثال: احتمال دسترسی غیرمجاز به اطلاعات مشتریان به دلیل ضعف کنترل دسترسی...',
    context: 'زمینه و شرایط سازمانی',
    contextPlaceholder: 'اطلاعات تکمیلی درباره فرایند، سامانه یا واحد سازمانی...',
    analyze: 'تحلیل ریسک با هوش مصنوعی',
    analyzing: 'در حال تحلیل...',
    queued: 'در صف انتظار برای تحلیل...',
    processing: 'هوش مصنوعی در حال تحلیل ریسک است...',
    completed: 'تحلیل با موفقیت تکمیل شد.',
    failed: 'تحلیل ریسک ناموفق بود.',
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
    warning: 'این خروجی پیشنهادی است و باید توسط کارشناس بررسی و تأیید شود.',
    empty: 'پس از تحلیل، پیشنهادهای دستیار در این قسمت نمایش داده می‌شوند.',
    required: 'ابتدا شرح ریسک را وارد کنید.',
    missingTenant: 'شناسه سازمان فعال مشخص نیست.',
    serviceError: 'سرویس هوش مصنوعی در دسترس نیست یا هنوز راه‌اندازی نشده است.',
    timeout: 'زمان انتظار برای دریافت نتیجه به پایان رسید. لطفاً دوباره تلاش کنید.',
    invalidResponse: 'پاسخ دریافتی از سرویس معتبر نیست.',
    low: 'پایین',
    medium: 'متوسط',
    high: 'بالا',
    critical: 'بحرانی',
}) : {
    title: 'AI Risk Assessment Assistant',
    subtitle: 'Describe the risk to receive a structured assessment.',
    description: 'Initial risk description',
    descriptionPlaceholder: 'Example: Unauthorized access to customer data due to weak access controls...',
    context: 'Organizational context',
    contextPlaceholder: 'Additional information about the process, system, or department...',
    analyze: 'Analyze with AI',
    analyzing: 'Analyzing...',
    queued: 'Waiting in the analysis queue...',
    processing: 'AI is analyzing the risk...',
    completed: 'Analysis completed successfully.',
    failed: 'Risk analysis failed.',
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
    warning: 'This is an AI-generated suggestion and requires expert review and approval.',
    empty: 'The assistant results will appear here after analysis.',
    required: 'Please enter a risk description first.',
    missingTenant: 'The active tenant identifier is missing.',
    serviceError: 'The AI service is unavailable or has not been configured yet.',
    timeout: 'The result polling time has expired. Please try again.',
    invalidResponse: 'The response received from the service is invalid.',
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

const queueStatusLabel = computed(() => {
    if (!queueStatus.value) return ''

    switch (queueStatus.value) {
        case 'queued':
            return labels.value.queued
        case 'processing':
            return labels.value.processing
        case 'completed':
            return labels.value.completed
        case 'failed':
            return labels.value.failed
    }
})

function getCsrfToken(): string {
    return document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]'
    )?.content ?? ''
}

function getApiBaseUrl(): string {
    return `/api/v1/tenants/${encodeURIComponent(props.tenantId)}/ai/risk-assessment`
}

function isAbortError(err: unknown): boolean {
    return err instanceof DOMException && err.name === 'AbortError'
}

function waitForNextPoll(signal: AbortSignal): Promise<void> {
    return new Promise((resolve, reject) => {
        if (signal.aborted) {
            reject(new DOMException('Request aborted', 'AbortError'))
            return
        }

        const timer = window.setTimeout(() => {
            signal.removeEventListener('abort', handleAbort)
            resolve()
        }, POLLING_INTERVAL)

        function handleAbort(): void {
            window.clearTimeout(timer)
            signal.removeEventListener('abort', handleAbort)

            reject(new DOMException('Request aborted', 'AbortError'))
        }

        signal.addEventListener('abort', handleAbort, { once: true })
    })
}

function validateAnalysis(result: unknown): asserts result is RiskAnalysis {
    if (
        typeof result !== 'object' ||
        result === null
    ) {
        throw new Error('Invalid AI response structure')
    }

    const item = result as Record<string, unknown>

    const validScore =
        Number.isInteger(item.likelihood) &&
        Number.isInteger(item.impact) &&
        Number(item.likelihood) >= 1 &&
        Number(item.likelihood) <= 5 &&
        Number(item.impact) >= 1 &&
        Number(item.impact) <= 5

    const validResponse = [
        'avoid',
        'mitigate',
        'transfer',
        'accept',
    ].includes(String(item.response))

    const validConfidence =
        typeof item.confidence === 'number' &&
        Number.isFinite(item.confidence) &&
        item.confidence >= 0 &&
        item.confidence <= 100

    const validStringArray = (value: unknown): boolean =>
        Array.isArray(value) &&
        value.every(entry => typeof entry === 'string')

    if (
        typeof item.title !== 'string' ||
        !item.title.trim() ||
        typeof item.description !== 'string' ||
        !item.description.trim() ||
        typeof item.category !== 'string' ||
        !item.category.trim() ||
        typeof item.context !== 'string' ||
        typeof item.cause !== 'string' ||
        typeof item.consequence !== 'string' ||
        typeof item.existingControls !== 'string' ||
        typeof item.treatmentPlan !== 'string' ||
        !validScore ||
        !validResponse ||
        !validConfidence ||
        !validStringArray(item.recommendedControls) ||
        !validStringArray(item.assumptions)
    ) {
        throw new Error('Invalid AI response structure')
    }
}

async function submitAnalysis(
    signal: AbortSignal
): Promise<AnalysisSubmission> {
    const response = await fetch(getApiBaseUrl(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': getCsrfToken(),
        },
        credentials: 'same-origin',
        signal,
        body: JSON.stringify({
            description: description.value.trim(),
            context: context.value.trim(),
            locale: props.locale,
        }),
    })

    if (response.status !== 202) {
        throw new Error(`Analysis submission failed: ${response.status}`)
    }

    const result = await response.json() as ApiResponse<AnalysisSubmission>

    if (
        !result.success ||
        !result.data ||
        typeof result.data.id !== 'string' ||
        !result.data.id ||
        !['queued', 'processing'].includes(result.data.status)
    ) {
        throw new Error('Invalid analysis submission response')
    }

    return result.data
}

async function fetchAnalysisStatus(
    analysisId: string,
    signal: AbortSignal
): Promise<AnalysisStatusResponse> {
    const response = await fetch(
        `${getApiBaseUrl()}/${encodeURIComponent(analysisId)}`,
        {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            cache: 'no-store',
            signal,
        }
    )

    if (!response.ok) {
        throw new Error(`Status request failed: ${response.status}`)
    }

    const result = await response.json() as ApiResponse<AnalysisStatusResponse>

    if (
        !result.success ||
        !result.data ||
        result.data.id !== analysisId ||
        ![
            'queued',
            'processing',
            'completed',
            'failed',
        ].includes(result.data.status)
    ) {
        throw new Error('Invalid analysis status response')
    }

    return result.data
}

async function pollAnalysis(
    analysisId: string,
    signal: AbortSignal
): Promise<RiskAnalysis> {
    for (let attempt = 0; attempt < MAX_POLL_ATTEMPTS; attempt++) {
        await waitForNextPoll(signal)

        const statusResult = await fetchAnalysisStatus(
            analysisId,
            signal
        )

        queueStatus.value = statusResult.status

        if (statusResult.status === 'completed') {
            validateAnalysis(statusResult.result)

            return statusResult.result
        }

        if (statusResult.status === 'failed') {
            throw new Error('AI analysis failed')
        }
    }

    throw new Error('Analysis polling timeout')
}

async function analyze(): Promise<void> {
    error.value = ''
    analysis.value = null
    queueStatus.value = null

    if (!description.value.trim()) {
        error.value = labels.value.required
        return
    }

    if (!props.tenantId || !props.tenantId.trim()) {
        error.value = labels.value.missingTenant
        return
    }

    abortController?.abort()

    const controller = new AbortController()
    abortController = controller

    loading.value = true

    try {
        const submission = await submitAnalysis(controller.signal)

        queueStatus.value = submission.status

        const result = await pollAnalysis(
            submission.id,
            controller.signal
        )

        if (props.tenantId) {
            analysis.value = result
        }
    } catch (err) {
        if (isAbortError(err)) {
            return
        }

        console.error('AI risk assessment failed:', err)

        if (
            err instanceof Error &&
            err.message === 'Analysis polling timeout'
        ) {
            error.value = labels.value.timeout
        } else if (
            err instanceof Error &&
            err.message === 'Invalid AI response structure'
        ) {
            error.value = labels.value.invalidResponse
        } else if (
            err instanceof Error &&
            err.message === 'AI analysis failed'
        ) {
            error.value = labels.value.serviceError
        } else {
            error.value = labels.value.serviceError
        }
    } finally {
        if (abortController === controller) {
            abortController = null
            loading.value = false
        }
    }
}

function stopAnalysis(): void {
    abortController?.abort()
    abortController = null
    loading.value = false
    queueStatus.value = null
}

function cancel(): void {
    stopAnalysis()
    emit('cancel')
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

        // AI assessment is an initial inherent-risk estimate.
        inherentLikelihood: result.likelihood,
        inherentImpact: result.impact,

        // Residual and target ratings must be assessed separately.
        existingControls: result.existingControls,
        treatmentPlan: [
            result.treatmentPlan,
            ...result.recommendedControls.map(item => `- ${item}`),
        ].filter(Boolean).join('\n'),
        response: result.response,
        status: 'open',
    })
}

// A tenant switch invalidates any in-progress analysis and old result.
watch(
    () => props.tenantId,
    () => {
        stopAnalysis()
        analysis.value = null
        error.value = ''
        queueStatus.value = null
    }
)

onBeforeUnmount(() => {
    stopAnalysis()
})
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

            <div
                v-if="loading && queueStatus"
                class="queue-status"
                role="status"
                aria-live="polite"
            >
                <span class="loading-indicator"></span>
                {{ queueStatusLabel }}
            </div>

            <p
                v-if="error"
                class="error-message"
                role="alert"
            >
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

                <div
                    v-if="analysis.assumptions.length"
                    class="result-section"
                >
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
            <button
                type="button"
                class="back-button"
                @click="cancel"
            >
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

.queue-status {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 15px;
    color: var(--text-secondary, #64748b);
    font-size: 13px;
}

.loading-indicator {
    width: 15px;
    height: 15px;
    border: 2px solid #ddd6fe;
    border-top-color: #6d28d9;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
    flex-shrink: 0;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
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
