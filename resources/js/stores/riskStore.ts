
import { computed, reactive, readonly } from 'vue'

import type {
    RiskRecord,
    RiskPayload,
} from '../types/risk'

import { enrichRisk } from '../types/risk'

const state = reactive({
    risks: [] as RiskRecord[],
    initialized: false,
})

const risks = computed(() => readonly(state.risks))

function initialize(initialRisks: RiskRecord[] = []): void {
    if (state.initialized) return

    state.risks = initialRisks.map(risk => ({
        ...risk,
    }))

    state.initialized = true
}

function getRiskById(id: string): RiskRecord | undefined {
    return state.risks.find(risk => risk.id === id)
}

function nextRiskId(): string {
    const maxNumber = state.risks.reduce((max, risk) => {
        const number = Number(risk.id.replace('R-', ''))
        return Number.isFinite(number) ? Math.max(max, number) : max
    }, 0)

    return `R-${String(maxNumber + 1).padStart(3, '0')}`
}

function createRisk(payload: RiskPayload): RiskRecord {
    const now = new Date().toISOString()

    const risk = enrichRisk({
        ...payload,
        id: payload.id || nextRiskId(),
        createdAt: now,
        updatedAt: now,
    })

    state.risks.unshift(risk)

    return risk
}

function updateRisk(
    id: string,
    payload: Partial<RiskPayload>
): RiskRecord | undefined {
    const index = state.risks.findIndex(risk => risk.id === id)

    if (index === -1) return undefined

    const current = state.risks[index]

    const updated = enrichRisk({
        ...current,
        ...payload,
        id,
        createdAt: current.createdAt,
        updatedAt: new Date().toISOString(),
    })

    state.risks[index] = updated

    return updated
}

function saveRisk(payload: RiskPayload): RiskRecord {
    if (payload.id && getRiskById(payload.id)) {
        return updateRisk(payload.id, payload)!
    }

    return createRisk(payload)
}

function deleteRisk(id: string): boolean {
    const index = state.risks.findIndex(risk => risk.id === id)

    if (index === -1) return false

    state.risks.splice(index, 1)

    return true
}

function getScore(
    risk: RiskRecord,
    type: 'inherent' | 'residual' | 'target'
): number {
    if (type === 'inherent') return risk.inherentScore
    if (type === 'target') return risk.targetScore

    return risk.residualScore
}

const totalRisks = computed(() => state.risks.length)

const criticalRisks = computed(() =>
    state.risks.filter(risk => risk.residualScore > 16).length
)

const highRisks = computed(() =>
    state.risks.filter(
        risk => risk.residualScore > 9 && risk.residualScore <= 16
    ).length
)

export function useRiskStore() {
    return {
        risks,
        totalRisks,
        criticalRisks,
        highRisks,
        initialize,
        getRiskById,
        getScore,
        saveRisk,
        createRisk,
        updateRisk,
        deleteRisk,
    }
}
