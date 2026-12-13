
<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from '../i18n'

const { t, locale, direction } = useI18n()

type RiskLevel = 'low' | 'medium' | 'high' | 'critical'

type RiskStatus = 'open' | 'inProgress' | 'closed' | 'accepted'

type RiskResponse = 'avoid' | 'mitigate' | 'transfer' | 'accept'

interface RiskRecord {
    id: string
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
    risk: RiskRecord
}>()

const emit = defineEmits<{
    (event: 'edit', risk: RiskRecord): void
    (event: 'back'): void
}>()

const thresholds = {
    low: 4,
    medium: 9,
    high: 16,
}

function getLevel(score: number): RiskLevel {
    if (score <= thresholds.low) return 'low'
    if (score <= thresholds.medium) return 'medium'
    if (score <= thresholds.high) return 'high'
    return 'critical'
}

const numberFormatter = computed(() =>
    new Intl.NumberFormat(locale.value === 'fa' ? 'fa-IR' : 'en-US')
)

function number(value: number): string {
    return numberFormatter.value.format(value)
}

function level(score: number): string {
    return t(`riskLevels.${getLevel(score)}`)
}

function formatDate(value: string): string {
    if (!value) return t('common.noData')

    const date = new Date(`${value}T00:00:00`)

    if (Number.isNaN(date.getTime())) {
        return value
    }

    return new Intl.DateTimeFormat(
        locale.value === 'fa' ? 'fa-IR' : 'en-US',
        {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        }
    ).format(date)
}

const responseLabel = computed(() =>
    t(`riskForm.${props.risk.response}`)
)

const statusLabel = computed(() =>
    t(`status.${props.risk.status}`)
)

const assessments = computed(() => [
    {
        key: 'inherent',
        title: t('risk.inherent'),
        likelihood: props.risk.inherentLikelihood,
        impact: props.risk.inherentImpact,
        score: props.risk.inherentScore,
    },
    {
        key: 'residual',
        title: t('risk.residual'),
        likelihood: props.risk.residualLikelihood,
        impact: props.risk.residualImpact,
        score: props.risk.residualScore,
    },
    {
        key: 'target',
        title: t('riskDetails.targetRisk'),
        likelihood: props.risk.targetLikelihood,
        impact: props.risk.targetImpact,
        score: props.risk.targetScore,
    },
])
</script>

<template>
    <main class="risk-details" :dir="direction">
        <header class="page-header">
            <div>
                <button
                    type="button"
                    class="back-button"
                    @click="emit('back')"
                >
                    ← {{ t('common.back') }}
                </button>

                <div class="title-row">
                    <span class="risk-id">{{ risk.id }}</span>
                    <h2>{{ risk.title }}</h2>
                </div>

                <p>{{ t('riskDetails.description') }}</p>
            </div>

            <button
                type="button"
                class="edit-button"
                @click="emit('edit', risk)"
            >
                {{ t('common.edit') }}
            </button>
        </header>

        <section class="overview-grid">
            <article class="overview-card">
                <span>{{ t('risk.category') }}</span>
                <strong>{{ risk.category || t('common.noData') }}</strong>
            </article>

            <article class="overview-card">
                <span>{{ t('risk.owner') }}</span>
                <strong>{{ risk.owner || t('common.noData') }}</strong>
            </article>

            <article class="overview-card">
                <span>{{ t('risk.status') }}</span>
                <strong>{{ statusLabel }}</strong>
            </article>

            <article class="overview-card">
                <span>{{ t('risk.level') }}</span>
                <strong
                    class="level-text"
                    :class="getLevel(risk.residualScore)"
                >
                    {{ level(risk.residualScore) }}
                </strong>
            </article>
        </section>

        <section class="detail-panel">
            <h3>{{ t('riskDetails.riskInformation') }}</h3>

            <div class="detail-grid">
                <div class="detail-item full">
                    <span>{{ t('riskForm.descriptionField') }}</span>
                    <p>{{ risk.description || t('common.noData') }}</p>
                </div>

                <div class="detail-item">
                    <span>{{ t('riskForm.context') }}</span>
                    <p>{{ risk.context || t('common.noData') }}</p>
                </div>

                <div class="detail-item">
                    <span>{{ t('riskForm.cause') }}</span>
                    <p>{{ risk.cause || t('common.noData') }}</p>
                </div>

                <div class="detail-item full">
                    <span>{{ t('riskForm.consequence') }}</span>
                    <p>{{ risk.consequence || t('common.noData') }}</p>
                </div>
            </div>
        </section>

        <section class="detail-panel">
            <h3>{{ t('riskDetails.assessmentComparison') }}</h3>

            <div class="assessment-grid">
                <article
                    v-for="assessment in assessments"
                    :key="assessment.key"
                    class="assessment-card"
                >
                    <h4>{{ assessment.title }}</h4>

                    <div class="assessment-values">
                        <div>
                            <span>{{ t('risk.probability') }}</span>
                            <strong>{{ number(assessment.likelihood) }}</strong>
                        </div>

                        <div>
                            <span>{{ t('risk.impact') }}</span>
                            <strong>{{ number(assessment.impact) }}</strong>
                        </div>
                    </div>

                    <div class="assessment-score">
                        <strong>
                            {{ number(assessment.score) }}
                        </strong>

                        <span :class="getLevel(assessment.score)">
                            {{ level(assessment.score) }}
                        </span>
                    </div>
                </article>
            </div>
        </section>

        <section class="detail-panel">
            <h3>{{ t('riskDetails.treatmentInformation') }}</h3>

            <div class="detail-grid">
                <div class="detail-item">
                    <span>{{ t('riskForm.response') }}</span>
                    <p>{{ responseLabel }}</p>
                </div>

                <div class="detail-item">
                    <span>{{ t('riskForm.targetDate') }}</span>
                    <p>{{ formatDate(risk.targetDate) }}</p>
                </div>

                <div class="detail-item full">
                    <span>{{ t('riskForm.existingControls') }}</span>
                    <p>{{ risk.existingControls || t('common.noData') }}</p>
                </div>

                <div class="detail-item full">
                    <span>{{ t('riskForm.treatmentPlan') }}</span>
                    <p>{{ risk.treatmentPlan || t('common.noData') }}</p>
                </div>
            </div>
        </section>

        <footer class="details-footer">
            <span>{{ t('riskDetails.recordIdentifier') }}: {{ risk.id }}</span>
            <span>{{ t('riskDetails.assessmentScale') }}</span>
        </footer>
    </main>
</template>

<style scoped>
.risk-details {
    width: 100%;
    color: #1e293b;
}

.page-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 22px;
}

.back-button {
    display: block;
    margin-bottom: 15px;
    padding: 0;
    border: 0;
    background: transparent;
    color: #2563eb;
    font-size: 13px;
}

.title-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.title-row h2 {
    margin: 0;
    font-size: 21px;
}

.risk-id {
    padding: 5px 9px;
    border-radius: 6px;
    background: #eff6ff;
    color: #2563eb;
    font-size: 12px;
    font-weight: 700;
}

.page-header p {
    margin: 9px 0 0;
    color: #64748b;
    font-size: 13px;
}

.edit-button {
    padding: 10px 18px;
    border: 0;
    border-radius: 8px;
    background: #2563eb;
    color: white;
    font-size: 13px;
}

.overview-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}

.overview-card {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 17px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
}

.overview-card span,
.detail-item > span {
    color: #64748b;
    font-size: 12px;
}

.overview-card strong {
    font-size: 14px;
}

.level-text.critical,
.assessment-score .critical {
    color: #dc2626;
}

.level-text.high,
.assessment-score .high {
    color: #ea580c;
}

.level-text.medium,
.assessment-score .medium {
    color: #ca8a04;
}

.level-text.low,
.assessment-score .low {
    color: #16a34a;
}

.detail-panel {
    margin-bottom: 20px;
    padding: 21px;
    border: 1px solid #e2e8f0;
    border-radius: 11px;
    background: #fff;
}

.detail-panel h3 {
    margin: 0 0 20px;
    font-size: 15px;
}

.detail-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.detail-item {
    min-width: 0;
}

.detail-item.full {
    grid-column: 1 / -1;
}

.detail-item p {
    margin: 9px 0 0;
    color: #334155;
    font-size: 13px;
    line-height: 1.9;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.assessment-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}

.assessment-card {
    padding: 17px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #f8fafc;
}

.assessment-card h4 {
    margin: 0 0 18px;
    font-size: 14px;
}

.assessment-values {
    display: flex;
    justify-content: space-between;
    gap: 10px;
}

.assessment-values div {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.assessment-values span {
    color: #64748b;
    font-size: 11px;
}

.assessment-values strong {
    font-size: 19px;
}

.assessment-score {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 18px;
    padding-top: 13px;
    border-top: 1px solid #e2e8f0;
}

.assessment-score > strong {
    font-size: 25px;
}

.assessment-score > span {
    font-size: 12px;
    font-weight: 700;
}

.details-footer {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    color: #94a3b8;
    font-size: 11px;
}

@media (max-width: 850px) {
    .overview-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .assessment-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .page-header {
        flex-direction: column;
    }

    .detail-grid {
        grid-template-columns: 1fr;
    }

    .detail-item.full {
        grid-column: auto;
    }

    .detail-panel {
        padding: 16px;
    }
}
</style>
