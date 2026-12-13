
export type RiskStatus =
    | 'open'
    | 'inProgress'
    | 'closed'
    | 'accepted'

export type RiskLevel =
    | 'low'
    | 'medium'
    | 'high'
    | 'critical'

export type RiskTreatment =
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

    context?: string
    cause?: string
    consequence?: string

    inherentLikelihood: number
    inherentImpact: number

    residualLikelihood: number
    residualImpact: number

    targetLikelihood: number
    targetImpact: number

    responseStrategy?: RiskTreatment
    existingControls?: string
    treatmentPlan?: string
    targetDate?: string

    status: RiskStatus

    createdAt?: string
    updatedAt?: string
}

export type RiskPayload = Omit<RiskRecord, 'id'> & {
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
