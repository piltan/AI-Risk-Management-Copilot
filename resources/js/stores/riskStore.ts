
import { computed, reactive, readonly } from 'vue'

import type {
    RiskRecord,
    RiskPayload,
} from '../types/risk'

import {
    calculateRiskScore,
    calculateRiskLevel,
} from '../types/risk'

const state = reactive<{
    risks: RiskRecord[]
    initialized: boolean
}>({
    risks: [],
    initialized: false,
})

function initialize(initialRisks: RiskRecord[] = []): void {
    if (state.initialized) {
        return
    }

    state.risks = initialRisks.map(risk => ({ ...risk }))
    state.initialized = true
}

function getRiskById(id: string): RiskRecord | undefined {
    return state.risks.find(risk => risk.id === id)
}

function createRisk(payload: RiskPayload): RiskRecord {
    const now = new Date().toISOString()

    const risk: RiskRecord = {
        ...payload,
        id: payload.id || crypto.randomUUID(),
        createdAt: now,
        updatedAt: now,
    }

    state.risks.push(risk)

    return risk
}

function updateRisk(
    id: string,
    payload: Partial<RiskPayload>
): RiskRecord | undefined {
    const index = state.risks.findIndex(
        risk => risk.id === id
    )

    if (index === -1) {
        return undefined
    }

    const current = state.risks[index]

    const updated: RiskRecord = {
        ...current,
        ...payload,
        id,
        createdAt: current.createdAt,
        updatedAt: new Date().toISOString(),
    }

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
    const index = state.risks.findIndex(
        risk => risk.id === id
    )

    if (index === -1) {
        return false
    }

    state.risks.splice(index, 1)

    return true
}

function getScore(
    risk: RiskRecord,
    type: 'inherent' | 'residual' | 'target'
): number {
    if (type === 'inherent') {
        return calculateRiskScore(
            risk.inherentLikelihood,
            risk.inherentImpact
        )
    }

    if (type === 'target') {
        return calculateRiskScore(
            risk.targetLikelihood,
            risk.targetImpact
        )
    }

    return calculateRiskScore(
        risk.residualLikelihood,
        risk.residualImpact
    )
}

const totalRisks = computed(() => state.risks.length)

const criticalRisks = computed(() =>
    state.risks.filter(
        risk => calculateRiskLevel(getScore(risk, 'residual')) === 'critical'
    ).length
)

const highRisks = computed(() =>
    state.risks.filter(
        risk => calculateRiskLevel(getScore(risk, 'residual')) === 'high'
    ).length
)

export function useRiskStore() {
    return {
        risks: readonly(state.risks),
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
