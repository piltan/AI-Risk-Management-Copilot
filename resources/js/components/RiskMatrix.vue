
<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from '../i18n'

const { t, locale, direction } = useI18n()

type AssessmentType = 'inherent' | 'residual' | 'target'
type RiskLevel = 'low' | 'medium' | 'high' | 'critical'

interface RiskRecord {
    id: string
    title: string
    category: string
    owner: string
    inherentLikelihood: number
    inherentImpact: number
    residualLikelihood: number
    residualImpact: number
    targetLikelihood: number
    targetImpact: number
    status: string
}

const props = withDefaults(defineProps<{
    risks?: RiskRecord[]
}>(), {
    risks: () => [],
})

const selectedAssessment = ref<AssessmentType>('residual')
const selectedCell = ref<{ likelihood: number; impact: number } | null>(null)

const thresholds = {
    low: 4,
    medium: 9,
    high: 16,
}

function getScoreLevel(score: number): RiskLevel {
    if (score <= thresholds.low) return 'low'
    if (score <= thresholds.medium) return 'medium'
    if (score <= thresholds.high) return 'high'
    return 'critical'
}

function getScore(risk: RiskRecord): number {
    if (selectedAssessment.value === 'inherent') {
        return risk.inherentLikelihood * risk.inherentImpact
    }

    if (selectedAssessment.value === 'target') {
        return risk.targetLikelihood * risk.targetImpact
    }

    return risk.residualLikelihood * risk.residualImpact
}

function getLikelihood(risk: RiskRecord): number {
    if (selectedAssessment.value === 'inherent') {
        return risk.inherentLikelihood
    }

    if (selectedAssessment.value === 'target') {
        return risk.targetLikelihood
    }

    return risk.residualLikelihood
}

function getImpact(risk: RiskRecord): number {
    if (selectedAssessment.value === 'inherent') {
        return risk.inherentImpact
    }

    if (selectedAssessment.value === 'target') {
        return risk.targetImpact
    }

    return risk.residualImpact
}

const matrixRisks = computed(() =>
    props.risks.filter(risk =>
        getLikelihood(risk) >= 1 &&
        getLikelihood(risk) <= 5 &&
        getImpact(risk) >= 1 &&
        getImpact(risk) <= 5
    )
)

function risksInCell(likelihood: number, impact: number) {
    return matrixRisks.value.filter(risk =>
        getLikelihood(risk) === likelihood &&
        getImpact(risk) === impact
    )
}

const totalRisks = computed(() => matrixRisks.value.length)

const levelCounts = computed(() => {
    const result: Record<RiskLevel, number> = {
        critical: 0,
        high: 0,
        medium: 0,
        low: 0,
    }

    matrixRisks.value.forEach(risk => {
        result[getScoreLevel(getScore(risk))]++
    })

    return result
})

const selectedCellRisks = computed(() => {
    if (!selectedCell.value) return []

    return risksInCell(
        selectedCell.value.likelihood,
        selectedCell.value.impact
    )
})

const numberFormatter = computed(() =>
    new Intl.NumberFormat(locale.value === 'fa' ? 'fa-IR' : 'en-US')
)

function number(value: number): string {
    return numberFormatter.value.format(value)
}

function levelLabel(level: RiskLevel): string {
    return t(`riskLevels.${level}`)
}

function assessmentLabel(type: AssessmentType): string {
    return t(`riskMatrix.${type}`)
}

function cellClass(likelihood: number, impact: number): string {
    return getScoreLevel(likelihood * impact)
}

function selectCell(likelihood: number, impact: number): void {
    selectedCell.value = { likelihood, impact }
}

function closeCellDetails(): void {
    selectedCell.value = null
}

function clearSelection(): void {
    selectedCell.value = null
}
</script>

<template>
    <main class="risk-matrix" :dir="direction">
        <header class="page-header">
            <div>
                <h2>{{ t('riskMatrix.title') }}</h2>
                <p>{{ t('riskMatrix.description') }}</p>
            </div>

            <select
                v-model="selectedAssessment"
                class="assessment-select"
                @change="clearSelection"
            >
                <option value="inherent">
                    {{ t('riskMatrix.inherent') }}
                </option>

                <option value="residual">
                    {{ t('riskMatrix.residual') }}
                </option>

                <option value="target">
                    {{ t('riskMatrix.target') }}
                </option>
            </select>
        </header>

        <section class="summary-grid">
            <article class="summary-card">
                <span>{{ t('riskMatrix.totalRisks') }}</span>
                <strong>{{ number(totalRisks) }}</strong>
            </article>

            <article class="summary-card critical">
                <span>{{ t('riskLevels.critical') }}</span>
                <strong>{{ number(levelCounts.critical) }}</strong>
            </article>

            <article class="summary-card high">
                <span>{{ t('riskLevels.high') }}</span>
                <strong>{{ number(levelCounts.high) }}</strong>
            </article>

            <article class="summary-card medium">
                <span>{{ t('riskLevels.medium') }}</span>
                <strong>{{ number(levelCounts.medium) }}</strong>
            </article>

            <article class="summary-card low">
                <span>{{ t('riskLevels.low') }}</span>
                <strong>{{ number(levelCounts.low) }}</strong>
            </article>
        </section>

        <section class="matrix-panel">
            <div class="panel-heading">
                <h3>{{ t('riskMatrix.matrixTitle') }}</h3>
                <span>{{ assessmentLabel(selectedAssessment) }}</span>
            </div>

            <div class="matrix-container">
                <div class="vertical-axis">
                    {{ t('riskMatrix.likelihood') }}
                </div>

                <div class="matrix-content">
                    <div class="matrix-column-label">
                        {{ t('riskMatrix.impact') }}
                    </div>

                    <div class="matrix-grid">
                        <template v-for="likelihood in [5, 4, 3, 2, 1]" :key="likelihood">
                            <button
                                v-for="impact in [1, 2, 3, 4, 5]"
                                :key="`${likelihood}-${impact}`"
                                type="button"
                                class="matrix-cell"
                                :class="[
                                    cellClass(likelihood, impact),
                                    {
                                        selected:
                                            selectedCell?.likelihood === likelihood &&
                                            selectedCell?.impact === impact
                                    }
                                ]"
                                :aria-label="`${t('riskMatrix.likelihood')} ${likelihood}, ${t('riskMatrix.impact')} ${impact}`"
                                @click="selectCell(likelihood, impact)"
                            >
                                <span class="cell-score">
                                    {{ number(likelihood * impact) }}
                                </span>

                                <strong>
                                    {{ number(risksInCell(likelihood, impact).length) }}
                                </strong>
                            </button>
                        </template>
                    </div>

                    <div class="axis-values">
                        <span v-for="impact in [1, 2, 3, 4, 5]" :key="impact">
                            {{ number(impact) }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="matrix-legend">
                <span class="legend-item low">
                    <i></i>{{ t('riskLevels.low') }}
                </span>

                <span class="legend-item medium">
                    <i></i>{{ t('riskLevels.medium') }}
                </span>

                <span class="legend-item high">
                    <i></i>{{ t('riskLevels.high') }}
                </span>

                <span class="legend-item critical">
                    <i></i>{{ t('riskLevels.critical') }}
                </span>
            </div>

            <p class="matrix-hint">
                {{ t('riskMatrix.hint') }}
            </p>
        </section>

        <section v-if="selectedCell" class="cell-details">
            <div class="cell-details-header">
                <div>
                    <h3>{{ t('riskMatrix.cellDetails') }}</h3>

                    <p>
                        {{ t('riskMatrix.likelihood') }}:
                        {{ number(selectedCell.likelihood) }}
                        |
                        {{ t('riskMatrix.impact') }}:
                        {{ number(selectedCell.impact) }}
                        |
                        {{ t('risk.score') }}:
                        {{ number(selectedCell.likelihood * selectedCell.impact) }}
                    </p>
                </div>

                <button type="button" @click="closeCellDetails">
                    ×
                </button>
            </div>

            <div v-if="selectedCellRisks.length" class="risk-list">
                <article
                    v-for="risk in selectedCellRisks"
                    :key="risk.id"
                    class="risk-item"
                >
                    <div>
                        <strong>{{ risk.id }}</strong>
                        <p>{{ risk.title }}</p>
                        <small>{{ risk.category }} — {{ risk.owner }}</small>
                    </div>

                    <span
                        class="risk-level"
                        :class="getScoreLevel(getScore(risk))"
                    >
                        {{ levelLabel(getScoreLevel(getScore(risk))) }}
                    </span>
                </article>
            </div>

            <div v-else class="empty-state">
                {{ t('riskMatrix.emptyCell') }}
            </div>
        </section>

        <div class="matrix-footer">
            {{ t('riskMatrix.formula') }}
        </div>
    </main>
</template>

<style scoped>
.risk-matrix {
    width: 100%;
    color: #1e293b;
}

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 22px;
}

.page-header h2 {
    margin: 0 0 7px;
    font-size: 22px;
}

.page-header p {
    margin: 0;
    color: #64748b;
    font-size: 13px;
}

.assessment-select {
    min-height: 42px;
    padding: 9px 13px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #fff;
    color: #334155;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 22px;
}

.summary-card {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 16px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
}

.summary-card span {
    color: #64748b;
    font-size: 12px;
}

.summary-card strong {
    font-size: 25px;
}

.summary-card.critical strong {
    color: #dc2626;
}

.summary-card.high strong {
    color: #ea580c;
}

.summary-card.medium strong {
    color: #ca8a04;
}

.summary-card.low strong {
    color: #16a34a;
}

.matrix-panel,
.cell-details {
    margin-bottom: 20px;
    padding: 22px;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
}

.panel-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 22px;
}

.panel-heading h3 {
    margin: 0;
    font-size: 16px;
}

.panel-heading span {
    color: #64748b;
    font-size: 12px;
}

.matrix-container {
    display: flex;
    align-items: stretch;
    justify-content: center;
    gap: 14px;
}

.vertical-axis {
    display: flex;
    align-items: center;
    justify-content: center;
    writing-mode: vertical-rl;
    transform: rotate(180deg);
    color: #475569;
    font-size: 12px;
    font-weight: 600;
}

.matrix-content {
    width: min(100%, 650px);
}

.matrix-column-label {
    margin-bottom: 10px;
    color: #475569;
    text-align: center;
    font-size: 12px;
    font-weight: 600;
}

.matrix-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 5px;
}

.matrix-cell {
    display: flex;
    min-height: 88px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: 2px solid transparent;
    border-radius: 7px;
    color: #334155;
    cursor: pointer;
    transition: transform 0.15s ease, border-color 0.15s ease;
}

.matrix-cell:hover {
    transform: scale(1.025);
}

.matrix-cell.selected {
    border-color: #1e293b;
    box-shadow: 0 0 0 2px #fff inset;
}

.matrix-cell.low {
    background: #dcfce7;
}

.matrix-cell.medium {
    background: #fef3c7;
}

.matrix-cell.high {
    background: #ffedd5;
}

.matrix-cell.critical {
    background: #fee2e2;
}

.cell-score {
    font-size: 11px;
    opacity: 0.8;
}

.matrix-cell strong {
    font-size: 20px;
}

.axis-values {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 5px;
    margin-top: 8px;
    text-align: center;
    color: #64748b;
    font-size: 12px;
}

.matrix-legend {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 20px;
    margin-top: 24px;
}

.legend-item {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #475569;
    font-size: 12px;
}

.legend-item i {
    width: 12px;
    height: 12px;
    border-radius: 3px;
}

.legend-item.low i {
    background: #22c55e;
}

.legend-item.medium i {
    background: #eab308;
}

.legend-item.high i {
    background: #f97316;
}

.legend-item.critical i {
    background: #ef4444;
}

.matrix-hint {
    margin: 20px 0 0;
    color: #94a3b8;
    text-align: center;
    font-size: 11px;
}

.cell-details-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 18px;
}

.cell-details-header h3 {
    margin: 0 0 8px;
    font-size: 15px;
}

.cell-details-header p {
    margin: 0;
    color: #64748b;
    font-size: 12px;
}

.cell-details-header button {
    width: 32px;
    height: 32px;
    border: 1px solid #e2e8f0;
    border-radius: 7px;
    background: #fff;
    color: #64748b;
    font-size: 20px;
}

.risk-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.risk-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 14px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
}

.risk-item strong {
    color: #2563eb;
    font-size: 12px;
}

.risk-item p {
    margin: 5px 0;
    font-size: 13px;
}

.risk-item small {
    color: #64748b;
    font-size: 11px;
}

.risk-level {
    flex-shrink: 0;
    font-size: 12px;
    font-weight: 700;
}

.risk-level.low {
    color: #16a34a;
}

.risk-level.medium {
    color: #ca8a04;
}

.risk-level.high {
    color: #ea580c;
}

.risk-level.critical {
    color: #dc2626;
}

.empty-state {
    padding: 22px;
    color: #94a3b8;
    text-align: center;
    font-size: 13px;
}

.matrix-footer {
    color: #64748b;
    text-align: center;
    font-size: 12px;
}

@media (max-width: 850px) {
    .summary-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .matrix-cell {
        min-height: 68px;
    }
}

@media (max-width: 550px) {
    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .matrix-panel {
        padding: 12px;
    }

    .matrix-grid {
        gap: 3px;
    }

    .matrix-cell {
        min-height: 55px;
        gap: 5px;
    }

    .matrix-cell strong {
        font-size: 15px;
    }

    .cell-score {
        font-size: 9px;
    }

    .matrix-legend {
        gap: 10px;
    }
}
</style>
