
<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from '../i18n'
import RiskForm from './RiskForm.vue'
import RiskDetails from './RiskDetails.vue'
import AIRiskAssistant from './AIRiskAssistant.vue'
import { useRiskStore } from '../stores/riskStore'
import type { RiskRecord, RiskStatus, RiskPayload } from '../types/risk'

const props = defineProps<{
    tenantId: string
}>()

const { t, locale, direction } = useI18n()
const riskStore = useRiskStore()
const risks = riskStore.risks

const showForm = ref(false)
const showAiAssistant = ref(false)
const selectedRiskId = ref<string | null>(null)
const editingRisk = ref<Partial<RiskPayload> | null>(null)
const formKey = ref(0)

const search = ref('')
const selectedLevel = ref('all')
const selectedStatus = ref('all')

const hasActiveTenant = computed(() => Boolean(props.tenantId))

const selectedRisk = computed(() =>
    risks.value.find(risk => risk.id === selectedRiskId.value) ?? null
)

function getRiskLevel(score: number): string {
    if (score <= 4) return 'low'
    if (score <= 9) return 'medium'
    if (score <= 16) return 'high'
    return 'critical'
}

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
            getRiskLevel(risk.residualScore) === selectedLevel.value

        const matchesStatus =
            selectedStatus.value === 'all' ||
            risk.status === selectedStatus.value

        return matchesSearch && matchesLevel && matchesStatus
    })
})

const counts = computed(() => ({
    total: risks.value.length,
    critical: risks.value.filter(
        risk => getRiskLevel(risk.residualScore) === 'critical'
    ).length,
    high: risks.value.filter(
        risk => getRiskLevel(risk.residualScore) === 'high'
    ).length,
    medium: risks.value.filter(
        risk => getRiskLevel(risk.residualScore) === 'medium'
    ).length,
}))

const numberFormatter = computed(() =>
    new Intl.NumberFormat(locale.value === 'fa' ? 'fa-IR' : 'en-US')
)

function formatNumber(value: number): string {
    return numberFormatter.value.format(value)
}

function levelLabel(score: number): string {
    return t(`riskLevels.${getRiskLevel(score)}`)
}

function statusLabel(status: RiskStatus): string {
    return t(`status.${status}`)
}

/* ---------------------------------
   Risk creation and editing
---------------------------------- */

function openCreateForm(): void {
    editingRisk.value = null
    showAiAssistant.value = false
    selectedRiskId.value = null
    formKey.value++
    showForm.value = true
}

function openEditForm(risk: RiskRecord): void {
    editingRisk.value = { ...risk }
    showAiAssistant.value = false
    selectedRiskId.value = null
    formKey.value++
    showForm.value = true
}

function closeForm(): void {
    showForm.value = false
    editingRisk.value = null
}

function saveRisk(payload: RiskPayload): void {
    riskStore.saveRisk(payload)
    closeForm()
}

/* ---------------------------------
   AI Risk Assistant
---------------------------------- */

function openAiAssistant(): void {
    if (!hasActiveTenant.value) return

    showForm.value = false
    editingRisk.value = null
    selectedRiskId.value = null
    showAiAssistant.value = true
}

function closeAiAssistant(): void {
    showAiAssistant.value = false
}

function applyAiSuggestion(
    suggestion: Partial<RiskPayload>
): void {
    editingRisk.value = { ...suggestion }
    showAiAssistant.value = false
    selectedRiskId.value = null
    formKey.value++
    showForm.value = true
}

/* ---------------------------------
   Risk details
---------------------------------- */

function openDetails(risk: RiskRecord): void {
    showForm.value = false
    showAiAssistant.value = false
    editingRisk.value = null
    selectedRiskId.value = risk.id
}

function backToList(): void {
    selectedRiskId.value = null
}

function editSelectedRisk(risk: RiskRecord): void {
    openEditForm(risk)
}

/* ---------------------------------
   Risk deletion
---------------------------------- */

function deleteRisk(id: string): void {
    const confirmed = window.confirm(t('riskRegister.confirmDelete'))

    if (!confirmed) return

    riskStore.deleteRisk(id)

    if (selectedRiskId.value === id) {
        selectedRiskId.value = null
    }
}
</script>

<template>
    <section class="risk-register" :dir="direction">

        <!-- Tenant validation -->
        <div v-if="!hasActiveTenant" class="tenant-warning" role="alert">
            {{
                locale === 'fa'
                    ? 'برای استفاده از این بخش ابتدا یک سازمان فعال انتخاب کنید.'
                    : 'Select an active organization before using this section.'
            }}
        </div>

        <!-- Risk Details -->
        <RiskDetails
            v-if="selectedRisk"
            :risk="selectedRisk"
            @back="backToList"
            @edit="editSelectedRisk"
        />

        <!-- AI Risk Assistant -->
        <AIRiskAssistant
            v-else-if="showAiAssistant && hasActiveTenant"
            :locale="locale"
            :tenant-id="props.tenantId"
            @apply="applyAiSuggestion"
            @cancel="closeAiAssistant"
        />

        <!-- Risk Form -->
        <RiskForm
            v-else-if="showForm"
            :key="formKey"
            :initial-data="editingRisk ?? undefined"
            @save="saveRisk"
            @cancel="closeForm"
        />

        <!-- Risk Register -->
        <template v-else>

            <header class="page-header">

                <div>
                    <h2>{{ t('riskRegister.title') }}</h2>
                    <p>{{ t('riskRegister.description') }}</p>
                </div>

                <div class="header-actions">

                    <button
                        type="button"
                        class="ai-button"
                        :disabled="!hasActiveTenant"
                        @click="openAiAssistant"
                    >
                        ✦
                        {{ locale === 'fa'
                            ? 'دستیار هوشمند'
                            : 'AI Assistant'
                        }}
                    </button>

                    <button
                        type="button"
                        class="primary-button"
                        @click="openCreateForm"
                    >
                        + {{ t('riskRegister.addRisk') }}
                    </button>

                </div>

            </header>

            <!-- Summary -->
            <div class="summary-grid">

                <article class="summary-card">
                    <span>{{ t('riskRegister.total') }}</span>
                    <strong>{{ formatNumber(counts.total) }}</strong>
                </article>

                <article class="summary-card critical">
                    <span>{{ t('riskLevels.critical') }}</span>
                    <strong>{{ formatNumber(counts.critical) }}</strong>
                </article>

                <article class="summary-card high">
                    <span>{{ t('riskLevels.high') }}</span>
                    <strong>{{ formatNumber(counts.high) }}</strong>
                </article>

                <article class="summary-card medium">
                    <span>{{ t('riskLevels.medium') }}</span>
                    <strong>{{ formatNumber(counts.medium) }}</strong>
                </article>

            </div>

            <!-- Risk List -->
            <section class="list-panel">

                <div class="panel-header">

                    <h3>{{ t('riskRegister.listTitle') }}</h3>

                    <span class="result-count">
                        {{ formatNumber(filteredRisks.length) }}
                        {{ t('riskRegister.results') }}
                    </span>

                </div>

                <!-- Filters -->
                <div class="filters">

                    <input
                        v-model="search"
                        type="search"
                        :placeholder="t('common.search')"
                        class="search-input"
                    />

                    <select v-model="selectedLevel">
                        <option value="all">
                            {{ t('riskRegister.allLevels') }}
                        </option>
                        <option value="critical">
                            {{ t('riskLevels.critical') }}
                        </option>
                        <option value="high">
                            {{ t('riskLevels.high') }}
                        </option>
                        <option value="medium">
                            {{ t('riskLevels.medium') }}
                        </option>
                        <option value="low">
                            {{ t('riskLevels.low') }}
                        </option>
                    </select>

                    <select v-model="selectedStatus">
                        <option value="all">
                            {{ t('riskRegister.allStatuses') }}
                        </option>
                        <option value="open">
                            {{ t('status.open') }}
                        </option>
                        <option value="inProgress">
                            {{ t('status.inProgress') }}
                        </option>
                        <option value="closed">
                            {{ t('status.closed') }}
                        </option>
                        <option value="accepted">
                            {{ t('status.accepted') }}
                        </option>
                    </select>

                </div>

                <!-- Table -->
                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>{{ t('risk.code') }}</th>
                                <th>{{ t('risk.name') }}</th>
                                <th>{{ t('risk.category') }}</th>
                                <th>{{ t('risk.owner') }}</th>
                                <th>{{ t('risk.inherent') }}</th>
                                <th>{{ t('risk.residual') }}</th>
                                <th>{{ t('risk.level') }}</th>
                                <th>{{ t('risk.status') }}</th>
                                <th>{{ t('common.actions') }}</th>
                            </tr>
                        </thead>

                        <tbody>

                            <tr
                                v-for="risk in filteredRisks"
                                :key="risk.id"
                            >

                                <td>
                                    <button
                                        type="button"
                                        class="link-button risk-code"
                                        @click="openDetails(risk)"
                                    >
                                        {{ risk.id }}
                                    </button>
                                </td>

                                <td>
                                    <button
                                        type="button"
                                        class="link-button risk-title"
                                        @click="openDetails(risk)"
                                    >
                                        {{ risk.title }}
                                    </button>
                                </td>

                                <td>{{ risk.category }}</td>

                                <td>{{ risk.owner }}</td>

                                <td>
                                    {{ formatNumber(risk.inherentScore) }}
                                </td>

                                <td>
                                    {{ formatNumber(risk.residualScore) }}
                                </td>

                                <td>
                                    <span
                                        class="level-badge"
                                        :class="getRiskLevel(risk.residualScore)"
                                    >
                                        {{ levelLabel(risk.residualScore) }}
                                    </span>
                                </td>

                                <td>
                                    {{ statusLabel(risk.status) }}
                                </td>

                                <td>
                                    <div class="row-actions">

                                        <button
                                            type="button"
                                            class="edit-button"
                                            @click="openEditForm(risk)"
                                        >
                                            {{ t('common.edit') }}
                                        </button>

                                        <button
                                            type="button"
                                            class="delete-button"
                                            @click="deleteRisk(risk.id)"
                                        >
                                            {{ t('common.delete') }}
                                        </button>

                                    </div>
                                </td>

                            </tr>

                            <tr v-if="filteredRisks.length === 0">
                                <td colspan="9" class="empty-state">
                                    {{ t('riskRegister.empty') }}
                                </td>
                            </tr>

                        </tbody>

                    </table>

                </div>

            </section>

        </template>

    </section>
</template>

<style scoped>
.risk-register {
    width: 100%;
    color: #1e293b;
}

.tenant-warning {
    margin-bottom: 16px;
    padding: 12px 16px;
    border: 1px solid #f3d7ae;
    border-radius: 8px;
    background: #fff4e5;
    color: #8a5310;
    font-size: 13px;
}

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 24px;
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

.header-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

.primary-button {
    padding: 11px 18px;
    border: 0;
    border-radius: 8px;
    background: #2563eb;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}

.primary-button:hover {
    background: #1d4ed8;
}

.ai-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 11px 16px;
    border: 1px solid #c4b5fd;
    border-radius: 8px;
    background: #f5f3ff;
    color: #6d28d9;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.2s ease;
}

.ai-button:hover:not(:disabled) {
    background: #ede9fe;
}

.ai-button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

.summary-card {
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 18px;
    border: 1px solid #e2e8f0;
    border-radius: 11px;
    background: #fff;
}

.summary-card span {
    color: #64748b;
    font-size: 13px;
}

.summary-card strong {
    font-size: 26px;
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

.list-panel {
    overflow: hidden;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
}

.panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 18px 20px;
    border-bottom: 1px solid #e2e8f0;
}

.panel-header h3 {
    margin: 0;
    font-size: 15px;
}

.result-count {
    color: #64748b;
    font-size: 12px;
}

.filters {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    padding: 16px 20px;
}

.filters input,
.filters select {
    min-height: 40px;
    padding: 8px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #fff;
    color: #334155;
    font-size: 12px;
}

.search-input {
    flex: 1;
    min-width: 180px;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
    text-align: start;
    font-size: 12px;
}

th,
td {
    padding: 14px 16px;
    border-bottom: 1px solid #f1f5f9;
}

th {
    background: #f8fafc;
    color: #64748b;
    font-weight: 600;
}

td {
    color: #475569;
}

.link-button {
    padding: 0;
    border: 0;
    background: transparent;
    text-align: start;
    cursor: pointer;
}

.risk-code {
    color: #2563eb;
    font-weight: 700;
}

.risk-title {
    max-width: 240px;
    overflow: hidden;
    color: #1e293b;
    text-overflow: ellipsis;
}

.risk-title:hover,
.risk-code:hover {
    text-decoration: underline;
}

.level-badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
}

.level-badge.critical {
    background: #fee2e2;
    color: #b91c1c;
}

.level-badge.high {
    background: #ffedd5;
    color: #c2410c;
}

.level-badge.medium {
    background: #fef3c7;
    color: #a16207;
}

.level-badge.low {
    background: #dcfce7;
    color: #15803d;
}

.row-actions {
    display: flex;
    align-items: center;
    gap: 8px;
}

.row-actions button {
    padding: 6px 9px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    background: #fff;
    font-size: 11px;
    cursor: pointer;
}

.edit-button {
    color: #2563eb;
}

.delete-button {
    color: #dc2626;
}

.empty-state {
    padding: 35px;
    color: #94a3b8;
    text-align: center;
}

@media (max-width: 850px) {
    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .header-actions {
        width: 100%;
    }

    .header-actions button {
        flex: 1;
    }

    .filters {
        flex-direction: column;
    }

    .filters input,
    .filters select {
        width: 100%;
    }
}
</style>
