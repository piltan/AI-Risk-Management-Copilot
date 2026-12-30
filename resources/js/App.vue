
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from './i18n'
import LanguageSwitcher from './components/LanguageSwitcher.vue'
import RiskRegister from './components/RiskRegister.vue'
import RiskMatrix from './components/RiskMatrix.vue'
import RiskAnalytics from './components/RiskAnalytics.vue'
import { useRiskStore } from './stores/riskStore'
import type { RiskRecord } from './types/risk'
import { calculateRiskLevel } from './types/risk'

interface Tenant {
    tenant_id: string
    name: string
    slug: string
    role_code: string
}

interface TenantApiResponse {
    success: boolean
    data?: Tenant[]
    message?: string
}

const { locale, direction, t } = useI18n()
const activeMenu = ref('dashboard')
const riskStore = useRiskStore()

// Tenant state
const tenants = ref<Tenant[]>([])
const activeTenantId = ref('')
const tenantsLoading = ref(true)
const tenantError = ref('')

const activeTenant = computed(() =>
    tenants.value.find(tenant => tenant.tenant_id === activeTenantId.value) ?? null
)

async function loadTenants(): Promise<void> {
    tenantsLoading.value = true
    tenantError.value = ''

    try {
        const response = await fetch('/api/v1/my/tenants', {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })

        if (!response.ok) {
            throw new Error(
                response.status === 401
                    ? 'Authentication is required.'
                    : `Unable to load organizations (${response.status}).`
            )
        }

        const result = await response.json() as TenantApiResponse

        if (!result.success || !Array.isArray(result.data)) {
            throw new Error(result.message || 'Invalid tenant response.')
        }

        tenants.value = result.data

        if (
            !activeTenantId.value ||
            !tenants.value.some(
                tenant => tenant.tenant_id === activeTenantId.value
            )
        ) {
            activeTenantId.value = tenants.value[0]?.tenant_id ?? ''
        }
    } catch (error) {
        tenants.value = []
        activeTenantId.value = ''

        tenantError.value = error instanceof Error
            ? error.message
            : 'An unexpected error occurred while loading organizations.'
    } finally {
        tenantsLoading.value = false
    }
}

onMounted(() => {
    void loadTenants()
})

const initialRisks: RiskRecord[] = [
    {
        id: 'R-001',
        title: 'Unauthorized access to information',
        description: 'Unauthorized access to sensitive organizational information.',
        category: 'Information Security',
        owner: 'IT Department',
        context: '',
        cause: '',
        consequence: '',
        inherentLikelihood: 5,
        inherentImpact: 4,
        residualLikelihood: 4,
        residualImpact: 5,
        targetLikelihood: 2,
        targetImpact: 3,
        inherentScore: 20,
        residualScore: 20,
        targetScore: 6,
        response: 'mitigate',
        existingControls: '',
        treatmentPlan: '',
        targetDate: '',
        status: 'open',
    },
    {
        id: 'R-002',
        title: 'Disruption of critical services',
        description: 'Interruption of essential business services.',
        category: 'Business Continuity',
        owner: 'Operations',
        context: '',
        cause: '',
        consequence: '',
        inherentLikelihood: 4,
        inherentImpact: 4,
        residualLikelihood: 2,
        residualImpact: 4,
        targetLikelihood: 2,
        targetImpact: 2,
        inherentScore: 16,
        residualScore: 8,
        targetScore: 4,
        response: 'mitigate',
        existingControls: '',
        treatmentPlan: '',
        targetDate: '',
        status: 'inProgress',
    },
    {
        id: 'R-003',
        title: 'Vendor dependency',
        description: 'Dependency on critical third-party providers.',
        category: 'Operational',
        owner: 'Procurement',
        context: '',
        cause: '',
        consequence: '',
        inherentLikelihood: 4,
        inherentImpact: 3,
        residualLikelihood: 3,
        residualImpact: 3,
        targetLikelihood: 2,
        targetImpact: 2,
        inherentScore: 12,
        residualScore: 9,
        targetScore: 4,
        response: 'mitigate',
        existingControls: '',
        treatmentPlan: '',
        targetDate: '',
        status: 'open',
    },
    {
        id: 'R-004',
        title: 'Non-compliance with requirements',
        description: 'Failure to comply with applicable requirements.',
        category: 'Compliance',
        owner: 'Compliance',
        context: '',
        cause: '',
        consequence: '',
        inherentLikelihood: 2,
        inherentImpact: 3,
        residualLikelihood: 2,
        residualImpact: 2,
        targetLikelihood: 1,
        targetImpact: 2,
        inherentScore: 6,
        residualScore: 4,
        targetScore: 2,
        response: 'mitigate',
        existingControls: '',
        treatmentPlan: '',
        targetDate: '',
        status: 'closed',
    },
]

riskStore.initialize(initialRisks)

const risks = computed(() =>
    riskStore.risks.value.map(risk => ({
        ...risk,
        title: translatedRiskTitle(risk.id, risk.title),
        category: translatedRiskCategory(risk.id, risk.category),
    }))
)

function translatedRiskTitle(id: string, fallback: string): string {
    const keys: Record<string, string> = {
        'R-001': 'sampleRisks.unauthorizedAccess',
        'R-002': 'sampleRisks.serviceDisruption',
        'R-003': 'sampleRisks.vendorDependency',
        'R-004': 'sampleRisks.nonCompliance',
    }

    return keys[id] ? t(keys[id]) : fallback
}

function translatedRiskCategory(id: string, fallback: string): string {
    const keys: Record<string, string> = {
        'R-001': 'sampleRisks.informationSecurity',
        'R-002': 'sampleRisks.businessContinuity',
        'R-003': 'sampleRisks.operational',
        'R-004': 'sampleRisks.compliance',
    }

    return keys[id] ? t(keys[id]) : fallback
}

const criticalCount = computed(() => riskStore.criticalRisks.value)

const numberFormatter = computed(() =>
    new Intl.NumberFormat(locale.value === 'fa' ? 'fa-IR' : 'en-US')
)

function formatNumber(value: number): string {
    return numberFormatter.value.format(value)
}

function riskLevel(score: number): string {
    return calculateRiskLevel(score)
}

function riskLevelLabel(level: string): string {
    return t(`riskLevels.${level}`)
}

const menu = computed(() => [
    { id: 'dashboard', label: t('navigation.dashboard'), icon: '▦' },
    { id: 'risks', label: t('navigation.risks'), icon: '◈' },
    { id: 'assessments', label: t('navigation.assessment'), icon: '◎' },
    { id: 'analytics', label: t('riskAnalytics.title'), icon: '▥' },
    { id: 'controls', label: t('navigation.controls'), icon: '◉' },
    { id: 'reports', label: t('navigation.reports'), icon: '▤' },
    { id: 'users', label: t('navigation.users'), icon: '♙' },
])

const currentMenuLabel = computed(() =>
    menu.value.find(item => item.id === activeMenu.value)?.label ?? ''
)
</script>

<template>
    <div class="app-shell" :dir="direction">

        <!-- نوار کناری -->
        <aside class="sidebar">

            <div class="brand">
                <div class="brand-icon">R</div>

                <div>
                    <strong>Raymand Risk</strong>
                    <small>AI Risk Management</small>
                </div>
            </div>

            <div class="workspace">
                <small>{{ t('workspace.activeOrganization') }}</small>

                <div v-if="tenantsLoading" class="tenant-status">
                    در حال دریافت سازمان‌ها...
                </div>

                <div v-else-if="tenantError" class="tenant-error">
                    {{ tenantError }}
                    <button
                        type="button"
                        class="tenant-retry"
                        @click="loadTenants"
                    >
                        تلاش مجدد
                    </button>
                </div>

                <div v-else-if="tenants.length === 0" class="tenant-status">
                    سازمان فعالی برای حساب کاربری یافت نشد.
                </div>

                <template v-else>
                    <select
                        v-model="activeTenantId"
                        class="tenant-select"
                        aria-label="انتخاب سازمان فعال"
                    >
                        <option
                            v-for="tenant in tenants"
                            :key="tenant.tenant_id"
                            :value="tenant.tenant_id"
                        >
                            {{ tenant.name }}
                        </option>
                    </select>

                    <small v-if="activeTenant">
                        {{ activeTenant.role_code }}
                    </small>
                </template>
            </div>

            <nav>
                <button
                    v-for="item in menu"
                    :key="item.id"
                    type="button"
                    :class="{ active: activeMenu === item.id }"
                    :aria-current="activeMenu === item.id ? 'page' : undefined"
                    @click="activeMenu = item.id"
                >
                    <span>{{ item.icon }}</span>
                    {{ item.label }}
                </button>
            </nav>

            <div class="sidebar-footer">
                {{ t('app.version') }}
            </div>
        </aside>

        <!-- محتوای اصلی -->
        <main class="main-content">

            <header class="topbar">

                <div class="breadcrumb">
                    <strong>{{ t('app.name') }}</strong>
                    <small>/ {{ currentMenuLabel }}</small>
                </div>

                <div class="topbar-actions">

                    <LanguageSwitcher />

                    <div class="profile">
                        <span class="avatar">A</span>
                        <span>{{ t('profile.systemAdministrator') }}</span>
                    </div>

                </div>
            </header>

            <section class="page">

                <div v-if="tenantError" class="tenant-alert" role="alert">
                    دریافت اطلاعات سازمان با خطا مواجه شد.
                    <button type="button" @click="loadTenants">
                        تلاش مجدد
                    </button>
                </div>

                <div
                    v-else-if="!tenantsLoading && tenants.length === 0"
                    class="tenant-alert"
                    role="status"
                >
                    برای استفاده از سامانه، حساب کاربری باید حداقل یک عضویت فعال
                    در سازمان داشته باشد.
                </div>

                <RiskRegister
                    v-if="activeMenu === 'risks'"
                    :tenant-id="activeTenantId"
                />

                <RiskMatrix
                    v-else-if="activeMenu === 'assessments'"
                    :risks="risks"
                />

                <RiskAnalytics
                    v-else-if="activeMenu === 'analytics'"
                    :risks="risks"
                />

                <template v-else-if="activeMenu === 'dashboard'">
                    <div class="page-heading">
                        <div>
                            <h1>{{ t('dashboard.title') }}</h1>
                            <p>{{ t('dashboard.description') }}</p>
                        </div>

                        <button
                            class="primary-button"
                            type="button"
                            @click="activeMenu = 'risks'"
                        >
                            + {{ t('dashboard.addRisk') }}
                        </button>
                    </div>

                    <div class="stats-grid">
                        <article class="stat-card">
                            <span>{{ t('dashboard.totalRisks') }}</span>
                            <strong>{{ formatNumber(risks.length) }}</strong>
                            <small>{{ t('dashboard.registeredRisks') }}</small>
                        </article>

                        <article class="stat-card danger">
                            <span>{{ t('dashboard.criticalRisks') }}</span>
                            <strong>{{ formatNumber(criticalCount) }}</strong>
                            <small>{{ t('dashboard.immediateAction') }}</small>
                        </article>

                        <article class="stat-card warning">
                            <span>{{ t('dashboard.openActions') }}</span>
                            <strong>{{ formatNumber(24) }}</strong>
                            <small>{{ t('dashboard.pendingActions') }}</small>
                        </article>

                        <article class="stat-card success">
                            <span>{{ t('dashboard.effectiveControls') }}</span>
                            <strong>86%</strong>
                            <small>{{ t('dashboard.controlEffectiveness') }}</small>
                        </article>
                    </div>

                    <div class="content-grid">
                        <section class="panel risk-panel">
                            <div class="panel-heading">
                                <h2>{{ t('dashboard.importantRisks') }}</h2>
                                <button
                                    class="text-button"
                                    type="button"
                                    @click="activeMenu = 'risks'"
                                >
                                    {{ t('dashboard.viewAll') }}
                                </button>
                            </div>

                            <div class="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>{{ t('risk.code') }}</th>
                                            <th>{{ t('risk.name') }}</th>
                                            <th>{{ t('risk.category') }}</th>
                                            <th>{{ t('risk.score') }}</th>
                                            <th>{{ t('risk.level') }}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <tr v-for="risk in risks" :key="risk.id">
                                            <td>{{ risk.id }}</td>
                                            <td>{{ risk.title }}</td>
                                            <td>{{ risk.category }}</td>
                                            <td>{{ formatNumber(risk.residualScore) }}</td>
                                            <td>
                                                <span
                                                    class="level"
                                                    :class="riskLevel(risk.residualScore)"
                                                >
                                                    {{ riskLevelLabel(riskLevel(risk.residualScore)) }}
                                                </span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <section class="panel">
                            <div class="panel-heading">
                                <h2>{{ t('dashboard.actionStatus') }}</h2>
                            </div>

                            <div class="progress-item">
                                <div>
                                    <span>{{ t('dashboard.completed') }}</span>
                                    <strong>68%</strong>
                                </div>
                                <div class="progress"><i style="width: 68%"></i></div>
                            </div>

                            <div class="progress-item">
                                <div>
                                    <span>{{ t('dashboard.inProgress') }}</span>
                                    <strong>22%</strong>
                                </div>
                                <div class="progress"><i style="width: 22%"></i></div>
                            </div>

                            <div class="progress-item">
                                <div>
                                    <span>{{ t('dashboard.notStarted') }}</span>
                                    <strong>10%</strong>
                                </div>
                                <div class="progress"><i style="width: 10%"></i></div>
                            </div>

                            <div class="ai-box">
                                <strong>✦ {{ t('dashboard.aiAssistant') }}</strong>
                                <p>{{ t('dashboard.aiDescription') }}</p>
                            </div>
                        </section>
                    </div>
                </template>
            </section>
        </main>
    </div>
</template>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f5f7fb;
    color: #172033;
    font-family: 'Vazirmatn', Tahoma, sans-serif;
}

button {
    font: inherit;
    cursor: pointer;
}

.app-shell {
    display: flex;
    min-height: 100vh;
    width: 100%;
}

.sidebar {
    width: 250px;
    background: #111c32;
    color: white;
    padding: 24px 16px;
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 32px;
}

.brand-icon {
    background: #3678e5;
    padding: 10px 14px;
    border-radius: 10px;
    font-weight: 800;
}

.brand strong,
.brand small {
    display: block;
}

.brand small {
    color: #9cabc4;
    font-size: 11px;
}

.workspace {
    background: #1d2b45;
    padding: 14px;
    border-radius: 10px;
    margin-bottom: 24px;
}

.workspace small {
    display: block;
    color: #9cabc4;
    margin-bottom: 5px;
}

.tenant-select {
    width: 100%;
    padding: 9px 8px;
    border: 1px solid #40516d;
    border-radius: 7px;
    background: #263a5d;
    color: white;
    font: inherit;
    font-size: 12px;
}

.tenant-select option {
    background: #1d2b45;
    color: white;
}

.tenant-status,
.tenant-error {
    color: #c4cede;
    font-size: 11px;
    line-height: 1.8;
}

.tenant-error {
    color: #ffb4b4;
}

.tenant-retry {
    display: block;
    border: 0;
    background: transparent;
    color: #9fc2ff;
    padding: 5px 0;
    font-size: 11px;
}

.tenant-alert {
    background: #fff4e5;
    color: #8a5310;
    border: 1px solid #f3d7ae;
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 18px;
    font-size: 13px;
}

.tenant-alert button {
    border: 0;
    background: transparent;
    color: #2458a7;
    margin-inline-start: 10px;
}

nav {
    display: grid;
    gap: 7px;
}

nav button {
    border: 0;
    background: transparent;
    color: #b6c1d3;
    text-align: start;
    padding: 12px;
    border-radius: 8px;
}

nav button span {
    margin-inline-end: 10px;
}

nav button.active,
nav button:hover {
    background: #263a5d;
    color: white;
}

.sidebar-footer {
    margin-top: auto;
    color: #8291aa;
    font-size: 11px;
    padding: 16px 5px 0;
}

.main-content {
    flex: 1;
    min-width: 0;
}

.topbar {
    min-height: 76px;
    background: white;
    border-bottom: 1px solid #e8edf4;
    padding: 12px 32px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.breadcrumb small {
    color: #8490a3;
}

.topbar-actions {
    display: flex;
    align-items: center;
    gap: 20px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13px;
    white-space: nowrap;
}

.avatar {
    background: #e8efff;
    color: #2863c7;
    padding: 8px 12px;
    border-radius: 50%;
}

.page {
    padding: 32px;
}

.page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 25px;
}

h1 {
    font-size: 23px;
    margin: 0 0 5px;
}

.page-heading p {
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

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 22px;
}

.stat-card,
.panel {
    background: white;
    border: 1px solid #edf0f5;
    border-radius: 12px;
    padding: 20px;
}

.stat-card span,
.stat-card small {
    display: block;
    color: #8994a6;
    font-size: 12px;
}

.stat-card strong {
    display: block;
    font-size: 29px;
    margin: 12px 0 5px;
}

.stat-card.danger strong {
    color: #dc4545;
}

.stat-card.warning strong {
    color: #d18b20;
}

.stat-card.success strong {
    color: #15966a;
}

.content-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 18px;
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.panel-heading h2 {
    font-size: 15px;
    margin: 0;
}

.text-button {
    border: 0;
    background: transparent;
    color: #2868d7;
    font-size: 12px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    text-align: start;
    font-size: 12px;
}

th {
    color: #8994a6;
    font-weight: 500;
    background: #f8f9fc;
}

td,
th {
    padding: 14px 9px;
    border-bottom: 1px solid #edf0f5;
    white-space: nowrap;
}

.level {
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
}

.level.critical {
    color: #d63f3f;
    background: #fff0f0;
}

.level.high {
    color: #ca831d;
    background: #fff7e8;
}

.level.medium {
    color: #2872c7;
    background: #edf5ff;
}

.progress-item {
    margin: 22px 0;
}

.progress-item div:first-child {
    display: flex;
    justify-content: space-between;
    font-size: 12px;
    margin-bottom: 9px;
}

.progress {
    height: 8px;
    border-radius: 10px;
    background: #edf0f5;
    overflow: hidden;
}

.progress i {
    display: block;
    height: 100%;
    background: #3478df;
    border-radius: 10px;
}

.ai-box {
    background: #f0f5ff;
    border-radius: 10px;
    padding: 15px;
    margin-top: 30px;
    color: #2458a7;
}

.ai-box p {
    font-size: 11px;
    line-height: 2;
    margin-bottom: 0;
}

@media (max-width: 1000px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 650px) {
    .sidebar {
        width: 70px;
        padding: 15px 8px;
    }

    .brand div:not(.brand-icon),
    .workspace,
    nav button:not(.active),
    .sidebar-footer {
        display: none;
    }

    nav button {
        font-size: 0;
        text-align: center;
    }

    .page {
        padding: 18px 12px;
    }

    .topbar {
        padding: 12px 14px;
        flex-wrap: wrap;
    }

    .topbar-actions {
        gap: 10px;
    }

    .stats-grid {
        gap: 9px;
    }

    .stat-card {
        padding: 13px;
    }

    .page-heading {
        align-items: flex-start;
        gap: 10px;
    }

    .primary-button {
        padding: 9px 11px;
        font-size: 12px;
    }
}
</style>
