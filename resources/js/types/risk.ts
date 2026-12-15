
export type RiskLevel = 'low' | 'medium' | 'high' | 'critical'

export type RiskStatus = 'open' | 'inProgress' | 'closed' | 'accepted'

export type RiskResponse = 'avoid' | 'mitigate' | 'transfer' | 'accept'

export interface RiskRecord {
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
    createdAt?: string
    updatedAt?: string
}

export type RiskPayload = Omit<
    RiskRecord,
    'id' | 'inherentScore' | 'residualScore' | 'targetScore'
> & {
    id?: string
}

export function calculateRiskScore(
    likelihood: number,
    impact: number
): number {
    return likelihood * impact
}

export function calculateRiskLevel(score: number): RiskLevel {
    if (score <= 4) return 'low'
    if (score <= 9) return 'medium'
    if (score <= 16) return 'high'
    return 'critical'
}

export function enrichRisk(
    risk: Omit<RiskRecord, 'inherentScore' | 'residualScore' | 'targetScore'>
): RiskRecord {
    return {
        ...risk,
        inherentScore: calculateRiskScore(
            risk.inherentLikelihood,
            risk.inherentImpact
        ),
        residualScore: calculateRiskScore(
            risk.residualLikelihood,
            risk.residualImpact
        ),
        targetScore: calculateRiskScore(
            risk.targetLikelihood,
            risk.targetImpact
        ),
    }
}

export type RiskLevel = 'low' | 'medium' | 'high' | 'critical'

export type RiskStatus =
    | 'open'
    | 'inProgress'
    | 'closed'
    | 'accepted'

export type RiskResponse =
    | 'avoid'
    | 'mitigate'
    | 'transfer'
    | 'accept'

export interface RiskRecord {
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

    createdAt?: string
    updatedAt?: string
}

export type RiskPayload = Omit<
    RiskRecord,
    'id' | 'inherentScore' | 'residualScore' | 'targetScore'
> & {
    id?: string
}

export function calculateRiskScore(
    likelihood: number,
    impact: number
): number {
    return likelihood * impact
}

export function calculateRiskLevel(score: number): RiskLevel {
    if (score <= 4) return 'low'
    if (score <= 9) return 'medium'
    if (score <= 16) return 'high'
    return 'critical'
}

export function enrichRisk(
    risk: Omit<RiskRecord, 'inherentScore' | 'residualScore' | 'targetScore'>
): RiskRecord {
    return {
        ...risk,
        inherentScore: calculateRiskScore(
            risk.inherentLikelihood,
            risk.inherentImpact
        ),
        residualScore: calculateRiskScore(
            risk.residualLikelihood,
            risk.residualImpact
        ),
        targetScore: calculateRiskScore(
            risk.targetLikelihood,
            risk.targetImpact
        ),
    }
}
