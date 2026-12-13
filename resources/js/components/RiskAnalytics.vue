
<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from '../i18n'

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

const { locale, direction, t } = useI18n()

const numberFormatter = computed(() =>
    new Intl.NumberFormat(locale.value)
)

function formatNumber(value: number): string {
    return numberFormatter.value.format(value)
}

function score(risk: RiskRecord, type: 'inherent' | 'residual' | 'target'): number {
    if (type === 'inherent') {
        return risk.inherentLikelihood * risk.inherentImpact
    }

    if (type === 'target') {
        return risk.targetLikelihood * risk.targetImpact
    }

    return risk.residualLikelihood * risk.residualImpact
}

function level(value: number): string {
    if (value <= 4) return 'low'
    if (value <= 9) return 'medium'
    if (value <= 16) return 'high'
    return 'critical'
}

const totalRisks = computed(() => props.risks.length)

const criticalRisks = computed(() =>
    props.risks.filter(risk => level(score(risk, 'residual')) === 'critical').length
)

const highRisks = computed(() =>
    props.risks.filter(risk => level(score(risk, 'residual')) === 'high').length
)

const averageScores = computed(() => {
    const total = props.risks.length

    if (!total) {
        return {
            inherent: 0,
            residual: 0,
            target: 0,
        }
    }

    return {
        inherent: props.risks.reduce((sum, risk) => sum + score(risk, 'inherent'), 0) / total,
        residual: props.risks.reduce((sum, risk) => sum + score(risk, 'residual'), 0) / total,
        target: props.risks.reduce((sum, risk) => sum + score(risk, 'target'), 0) / total,
    }
})

const levelDistribution = computed(() => {
    const levels = ['critical', 'high', 'medium', 'low'] as const

    return levels.map(name => ({
        name,
        count: props.risks.filter(
            risk => level(score(risk, 'residual')) === name
        ).length,
        percentage: totalRisks.value
            ? props.risks.filter(
                risk => level(score(risk, 'residual')) === name
            ).length / totalRisks.value * 100
            : 0,
    }))
})

const statusDistribution = computed(() => {
    const statuses = ['open', 'inProgress', 'closed', 'accepted'] as const

    return statuses.map(name => ({
        name,
        count: props.risks.filter(risk => risk.status === name).length,
        percentage: totalRisks.value
            ? props.risks.filter(risk => risk.status === name).length / totalRisks.value * 100
            : 0,
    }))
})

const topRisks = computed(() =>
    [...props.risks]
        .sort((a, b) => score(b, 'residual') - score(a, 'residual'))
        .slice(0, 5)
)

function levelClass(value: number): string {
    return `level-${level(value)}`
}

function barWidth(value: number): string {
    return `${Math.min(100, Math.max(0, value))}%`
}

function averageWidth(value: number): string {
    return `${Math.min(100, Math.max(0, value / 25 * 100))}%`
}
</script>

<template>
    <main class="analytics" :dir="direction">
        <header class="page-header">
            <div>
                <h1>{{ t('riskAnalytics.title') }}</h1>
                <p>{{ t('riskAnalytics.description') }}</p>
            </div>
        </header>

        <section class="kpi-grid">
            <article class="kpi-card">
                <span>{{ t('riskAnalytics.totalRisks') }}</span>
                <strong>{{ formatNumber(totalRisks) }}</strong>
            </article>

            <article class="kpi-card critical-card">
                <span>{{ t('riskLevels.critical') }}</span>
                <strong>{{ formatNumber(criticalRisks) }}</strong>
            </article>

            <article class="kpi-card high-card">
                <span>{{ t('riskLevels.high') }}</span>
                <strong>{{ formatNumber(highRisks) }}</strong>
            </article>

            <article class="kpi-card">
                <span>{{ t('riskAnalytics.averageResidual') }}</span>
                <strong>{{ formatNumber(averageScores.residual.toFixed(1)) }}</strong>
            </article>
        </section>

        <section class="analytics-grid">
            <article class="panel">
                <h2>{{ t('riskAnalytics.levelDistribution') }}</h2>

                <div v-if="totalRisks" class="distribution-list">
                    <div
                        v-for="item in levelDistribution"
                        :key="item.name"
                        class="distribution-item"
                    >
                        <div class="distribution-heading">
                            <span>{{ t(`riskLevels.${item.name}`) }}</span>
                            <strong>{{ formatNumber(item.count) }}</strong>
                        </div>

                        <div class="progress-track">
                            <div
                                class="progress-fill"
                                :class="`level-${item.name}`"
                                :style="{ width: barWidth(item.percentage) }"
                            />
                        </div>
                    </div>
                </div>

                <p v-else class="empty-state">
                    {{ t('riskAnalytics.noData') }}
                </p>
            </article>

            <article class="panel">
                <h2>{{ t('riskAnalytics.scoreComparison') }}</h2>

                <div class="score-list">
                    <div class="score-item">
                        <span>{{ t('risk.inherent') }}</span>
                        <div class="score-track">
                            <div
                                class="score-fill inherent-fill"
                                :style="{ width: averageWidth(averageScores.inherent) }"
                            />
                        </div>
                        <strong>{{ formatNumber(averageScores.inherent.toFixed(1)) }}</strong>
                    </div>

                    <div class="score-item">
                        <span>{{ t('risk.residual') }}</span>
                        <div class="score-track">
                            <div
                                class="score-fill residual-fill"
                                :style="{ width: averageWidth(averageScores.residual) }"
                            />
                        </div>
                        <strong>{{ formatNumber(averageScores.residual.toFixed(1)) }}</strong>
                    </div>

                    <div class="score-item">
                        <span>{{ t('risk.target') }}</span>
                        <div class="score-track">
                            <div
                                class="score-fill target-fill"
                                :style="{ width: averageWidth(averageScores.target) }"
                            />
                        </div>
                        <strong>{{ formatNumber(averageScores.target.toFixed(1)) }}</strong>
                    </div>
                </div>

                <p class="chart-note">
                    {{ t('riskAnalytics.scoreNote') }}
                </p>
            </article>

            <article class="panel">
                <h2>{{ t('riskAnalytics.statusDistribution') }}</h2>

                <div v-if="totalRisks" class="distribution-list">
                    <div
                        v-for="item in statusDistribution"
                        :key="item.name"
                        class="distribution-item"
                    >
                        <div class="distribution-heading">
                            <span>{{ t(`status.${item.name}`) }}</span>
                            <strong>{{ formatNumber(item.count) }}</strong>
                        </div>

                        <div class="progress-track">
                            <div
                                class="progress-fill status-fill"
                                :style="{ width: barWidth(item.percentage) }"
                            />
                        </div>
                    </div>
                </div>

                <p v-else class="empty-state">
                    {{ t('riskAnalytics.noData') }}
                </p>
            </article>
        </section>

        <section class="panel top-risks-panel">
            <div class="panel-header">
                <h2>{{ t('riskAnalytics.topRisks') }}</h2>
                <span>{{ t('riskAnalytics.topFive') }}</span>
            </div>

            <div v-if="topRisks.length" class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>{{ t('risk.code') }}</th>
                            <th>{{ t('risk.name') }}</th>
                            <th>{{ t('risk.category') }}</th>
                            <th>{{ t('risk.owner') }}</th>
                            <th>{{ t('risk.score') }}</th>
                            <th>{{ t('risk.level') }}</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr v-for="risk in topRisks" :key="risk.id">
                            <td>{{ risk.id }}</td>
                            <td class="risk-name">{{ risk.title }}</td>
                            <td>{{ risk.category }}</td>
                            <td>{{ risk.owner }}</td>
                            <td>{{ formatNumber(score(risk, 'residual')) }}</td>
                            <td>
                                <span
                                    class="level-badge"
                                    :class="levelClass(score(risk, 'residual'))"
                                >
                                    {{ t(`riskLevels.${level(score(risk, 'residual'))}`) }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p v-else class="empty-state">
                {{ t('riskAnalytics.noData') }}
            </p>
        </section>

        <p class="historical-note">
            <strong>{{ t('riskAnalytics.historicalTitle') }}</strong>
            {{ t('riskAnalytics.historicalDescription') }}
        </p>
    </main>
</template>

<style scoped>
.analytics {
    display: flex;
    flex-direction: column;
    gap: 22px;
    color: #1e293b;
}

.page-header h1 {
    margin: 0;
    font-size: 25px;
    font-weight: 800;
}

.page-header p {
    margin: 8px 0 0;
    color: #64748b;
    font-size: 14px;
}

.kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
}

.kpi-card,
.panel {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 13px;
    padding: 20px;
}

.kpi-card {
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.kpi-card span {
    color: #64748b;
    font-size: 13px;
}

.kpi-card strong {
    font-size: 27px;
    font-weight: 800;
}

.critical-card strong { color: #dc2626; }
.high-card strong { color: #ea580c; }

.analytics-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.panel h2 {
    margin: 0 0 20px;
    font-size: 16px;
    font-weight: 700;
}

.distribution-list,
.score-list {
    display: flex;
    flex-direction: column;
    gap: 19px;
}

.distribution-heading {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 13px;
}

.progress-track,
.score-track {
    height: 9px;
    overflow: hidden;
    background: #f1f5f9;
    border-radius: 20px;
}

.progress-fill,
.score-fill {
    height: 100%;
    border-radius: inherit;
    transition: width 0.25s ease;
}

.level-critical { background: #dc2626; }
.level-high { background: #ea580c; }
.level-medium { background: #eab308; }
.level-low { background: #16a34a; }

.score-item {
    display: grid;
    grid-template-columns: 95px minmax(50px, 1fr) 42px;
    align-items: center;
    gap: 10px;
    font-size: 13px;
}

.score-item strong {
    text-align: end;
}

.inherent-fill { background: #64748b; }
.residual-fill { background: #2563eb; }
.target-fill { background: #16a34a; }
.status-fill { background: #6366f1; }

.chart-note,
.historical-note {
    color: #64748b;
    font-size: 12px;
    line-height: 1.8;
}

.chart-note {
    margin: 18px 0 0;
}

.panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.panel-header span {
    color: #64748b;
    font-size: 12px;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    text-align: start;
    white-space: nowrap;
    font-size: 13px;
}

th, td {
    padding: 13px 10px;
    border-bottom: 1px solid #f1f5f9;
}

th {
    color: #64748b;
    font-weight: 600;
}

.risk-name {
    font-weight: 600;
}

.level-badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
    background: #f1f5f9;
}

.level-badge.level-critical { color: #b91c1c; background: #fee2e2; }
.level-badge.level-high { color: #c2410c; background: #ffedd5; }
.level-badge.level-medium { color: #a16207; background: #fef9c3; }
.level-badge.level-low { color: #15803d; background: #dcfce7; }

.empty-state {
    color: #94a3b8;
    text-align: center;
    padding: 25px 10px;
    font-size: 13px;
}

.historical-note {
    margin: 0;
    padding: 13px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #f8fafc;
}

@media (max-width: 900px) {
    .kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 650px) {
    .analytics-grid {
        grid-template-columns: 1fr;
    }

    .kpi-card {
        padding: 15px;
    }

    .kpi-card strong {
        font-size: 23px;
    }

    .score-item {
        grid-template-columns: 80px minmax(40px, 1fr) 38px;
    }
}
</style>
