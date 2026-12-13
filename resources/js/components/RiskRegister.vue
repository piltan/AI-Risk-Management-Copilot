
<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from '../i18n'

const { t, locale, direction } = useI18n()

type RiskLevel = 'critical' | 'high' | 'medium' | 'low'

interface Risk {
    id: string
    title: string
    category: string
    owner: string
    score: number
    level: RiskLevel
    status: 'open' | 'inProgress' | 'closed'
}

const search = ref('')
const selectedLevel = ref('all')
const selectedStatus = ref('all')

const risks = ref<Risk[]>([
    {
        id: 'R-001',
        title: 'Unauthorized access to information',
        category: 'Information Security',
        owner: 'IT Department',
        score: 20,
        level: 'critical',
        status: 'open',
    },
    {
        id: 'R-002',
        title: 'Disruption of critical services',
        category: 'Business Continuity',
        owner: 'Operations',
        score: 16,
        level: 'high',
        status: 'inProgress',
    },
    {
        id: 'R-003',
        title: 'Vendor dependency',
        category: 'Operational',
        owner: 'Procurement',
        score: 12,
        level: 'high',
        status: 'open',
    },
    {
        id: 'R-004',
        title: 'Non-compliance with requirements',
        category: 'Compliance',
        owner: 'Compliance',
        score: 6,
        level: 'medium',
        status: 'closed',
    },
    {
        id: 'R-005',
        title: 'Data loss due to system failure',
        category: 'Technology',
        owner: 'IT Department',
        score: 4,
        level: 'low',
        status: 'open',
    },
])

const filteredRisks = computed(() => {
    const query = search.value.trim().toLowerCase()

    return risks.value.filter(risk => {
        const matchesSearch =
            !query ||
            risk.id.toLowerCase().includes(query) ||
            risk.title.toLowerCase().includes(query) ||
            risk.category.toLowerCase().includes(query) ||
            risk.owner.toLowerCase().includes(query)

        const matchesLevel =
            selectedLevel.value === 'all' ||
            risk.level === selectedLevel.value

        const matchesStatus =
            selectedStatus.value === 'all' ||
            risk.status === selectedStatus.value

        return matchesSearch && matchesLevel && matchesStatus
    })
})

const numberFormatter = computed(() =>
    new Intl.NumberFormat(locale.value === 'fa' ? 'fa-IR' : 'en-US')
)

function formatNumber(value: number): string {
    return numberFormatter.value.format(value)
}

function getLevelLabel(level: RiskLevel): string {
    return t(`riskLevels.${level}`)
}

function getStatusLabel(status: Risk['status']): string {
    return t(`status.${status}`)
}
</script>

<template>
    <section class="risk-register" :dir="direction">

        <header class="page-header">
            <div>
                <h1>{{ t('riskRegister.title') }}</h1>
                <p>{{ t('riskRegister.description') }}</p>
            </div>

            <button class="primary-button" type="button">
                + {{ t('riskRegister.addRisk') }}
            </button>
        </header>

        <div class="summary-grid">
            <article class="summary-card">
                <span>{{ t('riskRegister.total') }}</span>
                <strong>{{ formatNumber(risks.length) }}</strong>
            </article>

            <article class="summary-card critical">
                <span>{{ t('riskLevels.critical') }}</span>
                <strong>
                    {{ formatNumber(risks.filter(r => r.level === 'critical').length) }}
                </strong>
            </article>

            <article class="summary-card high">
                <span>{{ t('riskLevels.high') }}</span>
                <strong>
                    {{ formatNumber(risks.filter(r => r.level === 'high').length) }}
                </strong>
            </article>

            <article class="summary-card medium">
                <span>{{ t('riskLevels.medium') }}</span>
                <strong>
                    {{ formatNumber(risks.filter(r => r.level === 'medium').length) }}
                </strong>
            </article>
        </div>

        <div class="filter-panel">

            <input
                v-model="search"
                type="search"
                :placeholder="t('common.search')"
                class="search-input"
            />

            <select v-model="selectedLevel">
                <option value="all">{{ t('riskRegister.allLevels') }}</option>
                <option value="critical">{{ t('riskLevels.critical') }}</option>
                <option value="high">{{ t('riskLevels.high') }}</option>
                <option value="medium">{{ t('riskLevels.medium') }}</option>
                <option value="low">{{ t('riskLevels.low') }}</option>
            </select>

            <select v-model="selectedStatus">
                <option value="all">{{ t('riskRegister.allStatuses') }}</option>
                <option value="open">{{ t('status.open') }}</option>
                <option value="inProgress">{{ t('status.inProgress') }}</option>
                <option value="closed">{{ t('status.closed') }}</option>
            </select>

        </div>

        <div class="table-panel">

            <div class="table-heading">
                <h2>{{ t('riskRegister.listTitle') }}</h2>
                <span>
                    {{ formatNumber(filteredRisks.length) }}
                    {{ t('riskRegister.results') }}
                </span>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>{{ t('risk.code') }}</th>
                            <th>{{ t('risk.name') }}</th>
                            <th>{{ t('risk.category') }}</th>
                            <th>{{ t('risk.owner') }}</th>
                            <th>{{ t('risk.score') }}</th>
                            <th>{{ t('risk.level') }}</th>
                            <th>{{ t('risk.status') }}</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr v-for="risk in filteredRisks" :key="risk.id">
                            <td>{{ risk.id }}</td>
                            <td>{{ risk.title }}</td>
                            <td>{{ risk.category }}</td>
                            <td>{{ risk.owner }}</td>
                            <td>{{ formatNumber(risk.score) }}</td>
                            <td>
                                <span class="badge" :class="risk.level">
                                    {{ getLevelLabel(risk.level) }}
                                </span>
                            </td>
                            <td>{{ getStatusLabel(risk.status) }}</td>
                        </tr>

                        <tr v-if="filteredRisks.length === 0">
                            <td colspan="7" class="empty-state">
                                {{ t('common.noData') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </section>
</template>

<style scoped>
.risk-register {
    width: 100%;
    color: #172033;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 24px;
}

.page-header h1 {
    font-size: 23px;
    margin: 0 0 7px;
}

.page-header p {
    color: #8994a6;
    font-size: 13px;
    margin: 0;
}

.primary-button {
    background: #2868d7;
    color: white;
    border: 0;
    border-radius: 8px;
    padding: 11px 18px;
    white-space: nowrap;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 20px;
}

.summary-card,
.table-panel,
.filter-panel {
    background: white;
    border: 1px solid #edf0f5;
    border-radius: 12px;
    padding: 18px;
}

.summary-card span {
    display: block;
    color: #8994a6;
    font-size: 12px;
}

.summary-card strong {
    display: block;
    font-size: 27px;
    margin-top: 10px;
}

.summary-card.critical strong {
    color: #dc4545;
}

.summary-card.high strong {
    color: #ca831d;
}

.summary-card.medium strong {
    color: #2872c7;
}

.filter-panel {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.search-input,
.filter-panel select {
    min-height: 42px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 9px 12px;
    background: white;
    color: #334155;
    font: inherit;
}

.search-input {
    flex: 1;
    min-width: 180px;
}

.filter-panel select {
    min-width: 150px;
}

.table-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.table-heading h2 {
    font-size: 15px;
    margin: 0;
}

.table-heading span {
    font-size: 12px;
    color: #8994a6;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    text-align: start;
    font-size: 12px;
}

th {
    background: #f8f9fc;
    color: #8994a6;
    font-weight: 500;
}

td,
th {
    padding: 14px 10px;
    border-bottom: 1px solid #edf0f5;
    white-space: nowrap;
}

.badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
}

.badge.critical {
    color: #d63f3f;
    background: #fff0f0;
}

.badge.high {
    color: #ca831d;
    background: #fff7e8;
}

.badge.medium {
    color: #2872c7;
    background: #edf5ff;
}

.badge.low {
    color: #15966a;
    background: #eaf8f1;
}

.empty-state {
    text-align: center;
    padding: 30px;
    color: #8994a6;
}

@media (max-width: 800px) {
    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 550px) {
    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .filter-panel {
        flex-direction: column;
    }

    .search-input,
    .filter-panel select {
        width: 100%;
    }
}
</style>
