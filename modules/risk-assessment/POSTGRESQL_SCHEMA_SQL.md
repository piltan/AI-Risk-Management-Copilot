
-- ============================================================
-- AI-POWERED RISK MANAGEMENT SYSTEM
-- PostgreSQL Schema
-- Module: Risk Assessment Engine
-- Document: POSTGRESQL_SCHEMA_SQL.md
-- Version: 1.0
--
-- Prerequisites:
--   tenants(id)
--   users(tenant_id, id)
--   risks(tenant_id, id)
--
-- PostgreSQL 15+
-- ============================================================


-- ============================================================
-- 1. PREREQUISITE VALIDATION
-- ============================================================

CREATE EXTENSION IF NOT EXISTS pgcrypto;

-- Required unique constraints on existing platform tables.
-- Run only if equivalent constraints do not already exist.

-- ALTER TABLE tenants
--     ADD CONSTRAINT uq_tenants_id UNIQUE (id);

-- ALTER TABLE users
--     ADD CONSTRAINT uq_users_tenant_id_id
--     UNIQUE (tenant_id, id);

-- ALTER TABLE risks
--     ADD CONSTRAINT uq_risks_tenant_id_id
--     UNIQUE (tenant_id, id);


-- ============================================================
-- 2. ASSESSMENT MODELS
-- ============================================================

CREATE TABLE assessment_models (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,

    name VARCHAR(150) NOT NULL,
    code VARCHAR(100) NOT NULL,
    description TEXT,

    methodology_type VARCHAR(30) NOT NULL,

    status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',

    source_template_code VARCHAR(100),

    created_by UUID NOT NULL,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    deleted_at TIMESTAMPTZ,

    CONSTRAINT uq_assessment_models_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_assessment_models_code
        UNIQUE (tenant_id, code),

    CONSTRAINT fk_assessment_models_tenant
        FOREIGN KEY (tenant_id)
        REFERENCES tenants(id),

    CONSTRAINT fk_assessment_models_creator
        FOREIGN KEY (tenant_id, created_by)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_assessment_models_methodology
        CHECK (
            methodology_type IN (
                'QUALITATIVE',
                'SEMI_QUANTITATIVE',
                'QUANTITATIVE',
                'HYBRID'
            )
        ),

    CONSTRAINT chk_assessment_models_status
        CHECK (
            status IN ('ACTIVE', 'INACTIVE', 'ARCHIVED')
        )
);

CREATE INDEX idx_assessment_models_status
    ON assessment_models(tenant_id, status);

CREATE INDEX idx_assessment_models_methodology
    ON assessment_models(tenant_id, methodology_type);


-- ============================================================
-- 3. ASSESSMENT MODEL VERSIONS
-- ============================================================

CREATE TABLE assessment_model_versions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    model_id UUID NOT NULL,

    version_number INTEGER NOT NULL,

    methodology_config JSONB NOT NULL DEFAULT '{}',
    aggregation_config JSONB NOT NULL DEFAULT '{}',
    classification_config JSONB NOT NULL DEFAULT '{}',
    rounding_config JSONB NOT NULL DEFAULT '{}',

    status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',

    effective_from DATE,
    effective_until DATE,

    published_by UUID,
    published_at TIMESTAMPTZ,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_assessment_model_versions_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_assessment_model_versions_number
        UNIQUE (tenant_id, model_id, version_number),

    CONSTRAINT fk_assessment_versions_model
        FOREIGN KEY (tenant_id, model_id)
        REFERENCES assessment_models(tenant_id, id),

    CONSTRAINT fk_assessment_versions_publisher
        FOREIGN KEY (tenant_id, published_by)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_assessment_version_number
        CHECK (version_number > 0),

    CONSTRAINT chk_assessment_version_status
        CHECK (
            status IN ('DRAFT', 'PUBLISHED', 'RETIRED')
        ),

    CONSTRAINT chk_assessment_version_dates
        CHECK (
            effective_until IS NULL
            OR effective_from IS NULL
            OR effective_until >= effective_from
        ),

    CONSTRAINT chk_published_version_metadata
        CHECK (
            status <> 'PUBLISHED'
            OR (
                published_by IS NOT NULL
                AND published_at IS NOT NULL
            )
        )
);

CREATE INDEX idx_assessment_versions_model_status
    ON assessment_model_versions(
        tenant_id,
        model_id,
        status
    );


-- ============================================================
-- 4. ASSESSMENT DIMENSIONS
-- ============================================================

CREATE TABLE assessment_dimensions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    model_version_id UUID NOT NULL,

    code VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,

    dimension_type VARCHAR(30) NOT NULL,
    measurement_type VARCHAR(30) NOT NULL,

    unit_code VARCHAR(30),

    is_required BOOLEAN NOT NULL DEFAULT FALSE,
    is_aggregatable BOOLEAN NOT NULL DEFAULT FALSE,

    aggregation_weight NUMERIC(12,8),

    display_order INTEGER NOT NULL DEFAULT 0,

    configuration JSONB NOT NULL DEFAULT '{}',

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_assessment_dimensions_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_assessment_dimensions_version_id
        UNIQUE (tenant_id, model_version_id, id),

    CONSTRAINT uq_assessment_dimensions_code
        UNIQUE (tenant_id, model_version_id, code),

    CONSTRAINT fk_assessment_dimensions_version
        FOREIGN KEY (tenant_id, model_version_id)
        REFERENCES assessment_model_versions(tenant_id, id),

    CONSTRAINT chk_assessment_dimension_type
        CHECK (
            dimension_type IN (
                'LIKELIHOOD',
                'IMPACT',
                'CUSTOM'
            )
        ),

    CONSTRAINT chk_assessment_measurement_type
        CHECK (
            measurement_type IN (
                'ORDINAL',
                'NUMERIC',
                'MONETARY',
                'PROBABILITY',
                'FREQUENCY',
                'BOOLEAN',
                'TEXT'
            )
        ),

    CONSTRAINT chk_assessment_dimension_weight
        CHECK (
            aggregation_weight IS NULL
            OR aggregation_weight >= 0
        ),

    CONSTRAINT chk_assessment_dimension_order
        CHECK (display_order >= 0)
);

CREATE INDEX idx_assessment_dimensions_version
    ON assessment_dimensions(
        tenant_id,
        model_version_id
    );


-- ============================================================
-- 5. ASSESSMENT SCALE LEVELS
-- ============================================================

CREATE TABLE assessment_scale_levels (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    dimension_id UUID NOT NULL,

    level_code VARCHAR(50) NOT NULL,
    level_name VARCHAR(100) NOT NULL,

    numeric_value NUMERIC(18,6) NOT NULL,

    description TEXT,

    display_order INTEGER NOT NULL,

    metadata JSONB NOT NULL DEFAULT '{}',

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_assessment_scale_levels_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_assessment_scale_levels_dimension_id
        UNIQUE (tenant_id, dimension_id, id),

    CONSTRAINT uq_assessment_scale_levels_code
        UNIQUE (tenant_id, dimension_id, level_code),

    CONSTRAINT fk_assessment_scale_levels_dimension
        FOREIGN KEY (tenant_id, dimension_id)
        REFERENCES assessment_dimensions(tenant_id, id),

    CONSTRAINT chk_assessment_scale_order
        CHECK (display_order >= 0)
);

CREATE INDEX idx_assessment_scale_levels_order
    ON assessment_scale_levels(
        tenant_id,
        dimension_id,
        display_order
    );


-- ============================================================
-- 6. FORMULA DEFINITIONS
-- ============================================================

CREATE TABLE assessment_formula_definitions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    model_version_id UUID NOT NULL,

    code VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,

    formula_type VARCHAR(30) NOT NULL,

    expression TEXT NOT NULL,

    input_schema JSONB NOT NULL,
    output_schema JSONB NOT NULL,

    validation_rules JSONB NOT NULL DEFAULT '{}',

    version_number INTEGER NOT NULL DEFAULT 1,

    status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',

    created_by UUID NOT NULL,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_assessment_formula_definitions_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_assessment_formula_version
        UNIQUE (
            tenant_id,
            model_version_id,
            code,
            version_number
        ),

    CONSTRAINT fk_assessment_formula_version
        FOREIGN KEY (tenant_id, model_version_id)
        REFERENCES assessment_model_versions(tenant_id, id),

    CONSTRAINT fk_assessment_formula_creator
        FOREIGN KEY (tenant_id, created_by)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_assessment_formula_type
        CHECK (
            formula_type IN (
                'SCORING',
                'AGGREGATION',
                'CLASSIFICATION',
                'QUANTITATIVE'
            )
        ),

    CONSTRAINT chk_assessment_formula_status
        CHECK (
            status IN ('DRAFT', 'ACTIVE', 'RETIRED')
        ),

    CONSTRAINT chk_assessment_formula_version_number
        CHECK (version_number > 0)
);

CREATE INDEX idx_assessment_formula_type
    ON assessment_formula_definitions(
        tenant_id,
        model_version_id,
        formula_type
    );


-- ============================================================
-- 7. RISK ASSESSMENTS
-- ============================================================

CREATE TABLE risk_assessments (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,

    risk_id UUID NOT NULL,
    model_version_id UUID NOT NULL,

    baseline_assessment_id UUID,

    assessment_type VARCHAR(20) NOT NULL,

    assessment_number INTEGER NOT NULL DEFAULT 1,

    title VARCHAR(200) NOT NULL,

    status VARCHAR(30) NOT NULL DEFAULT 'DRAFT',

    assessment_date DATE NOT NULL,

    assessment_period_start DATE,
    assessment_period_end DATE,

    assessed_by UUID NOT NULL,

    finalized_at TIMESTAMPTZ,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    deleted_at TIMESTAMPTZ,

    CONSTRAINT uq_risk_assessments_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_risk_assessment_revision
        UNIQUE (
            tenant_id,
            risk_id,
            assessment_type,
            assessment_number
        ),

    CONSTRAINT fk_risk_assessments_risk
        FOREIGN KEY (tenant_id, risk_id)
        REFERENCES risks(tenant_id, id),

    CONSTRAINT fk_risk_assessments_model_version
        FOREIGN KEY (tenant_id, model_version_id)
        REFERENCES assessment_model_versions(tenant_id, id),

    CONSTRAINT fk_risk_assessments_baseline
        FOREIGN KEY (tenant_id, baseline_assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_risk_assessments_assessor
        FOREIGN KEY (tenant_id, assessed_by)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_risk_assessment_type
        CHECK (
            assessment_type IN (
                'INHERENT',
                'RESIDUAL',
                'TARGET'
            )
        ),

    CONSTRAINT chk_risk_assessment_status
        CHECK (
            status IN (
                'DRAFT',
                'IN_PROGRESS',
                'UNDER_REVIEW',
                'APPROVED',
                'REJECTED',
                'FINALIZED'
            )
        ),

    CONSTRAINT chk_risk_assessment_number
        CHECK (assessment_number > 0),

    CONSTRAINT chk_risk_assessment_baseline
        CHECK (
            baseline_assessment_id IS NULL
            OR baseline_assessment_id <> id
        ),

    CONSTRAINT chk_risk_assessment_period
        CHECK (
            assessment_period_end IS NULL
            OR assessment_period_start IS NULL
            OR assessment_period_end >= assessment_period_start
        ),

    CONSTRAINT chk_risk_assessment_finalized
        CHECK (
            status <> 'FINALIZED'
            OR finalized_at IS NOT NULL
        )
);

CREATE INDEX idx_risk_assessments_risk_type
    ON risk_assessments(
        tenant_id,
        risk_id,
        assessment_type
    );

CREATE INDEX idx_risk_assessments_status
    ON risk_assessments(tenant_id, status);

CREATE INDEX idx_risk_assessments_date
    ON risk_assessments(
        tenant_id,
        assessment_date DESC
    );

CREATE INDEX idx_risk_assessments_baseline
    ON risk_assessments(
        tenant_id,
        baseline_assessment_id
    );


-- ============================================================
-- 8. ASSESSMENT VALUES
-- ============================================================

CREATE TABLE risk_assessment_values (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,

    assessment_id UUID NOT NULL,
    model_version_id UUID NOT NULL,
    dimension_id UUID NOT NULL,

    scale_level_id UUID,

    numeric_value NUMERIC(24,8),
    text_value TEXT,
    boolean_value BOOLEAN,

    measurement_unit VARCHAR(30),

    input_source VARCHAR(30) NOT NULL DEFAULT 'MANUAL',

    entered_by UUID,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_risk_assessment_values_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_risk_assessment_dimension_value
        UNIQUE (
            tenant_id,
            assessment_id,
            dimension_id
        ),

    CONSTRAINT fk_assessment_values_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_assessment_values_dimension
        FOREIGN KEY (
            tenant_id,
            model_version_id,
            dimension_id
        )
        REFERENCES assessment_dimensions(
            tenant_id,
            model_version_id,
            id
        ),

    CONSTRAINT fk_assessment_values_scale
        FOREIGN KEY (
            tenant_id,
            dimension_id,
            scale_level_id
        )
        REFERENCES assessment_scale_levels(
            tenant_id,
            dimension_id,
            id
        ),

    CONSTRAINT fk_assessment_values_user
        FOREIGN KEY (tenant_id, entered_by)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_assessment_value_source
        CHECK (
            input_source IN (
                'MANUAL',
                'IMPORT',
                'AI_SUGGESTION',
                'SYSTEM'
            )
        ),

    CONSTRAINT chk_assessment_value_single_representation
        CHECK (
            (CASE WHEN scale_level_id IS NOT NULL THEN 1 ELSE 0 END) +
            (CASE WHEN numeric_value IS NOT NULL THEN 1 ELSE 0 END) +
            (CASE WHEN text_value IS NOT NULL THEN 1 ELSE 0 END) +
            (CASE WHEN boolean_value IS NOT NULL THEN 1 ELSE 0 END) = 1
        )
);

CREATE INDEX idx_assessment_values_assessment
    ON risk_assessment_values(
        tenant_id,
        assessment_id
    );


-- ============================================================
-- 9. QUANTITATIVE INPUTS
-- ============================================================

CREATE TABLE risk_quantitative_inputs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    assessment_id UUID NOT NULL,

    input_code VARCHAR(100) NOT NULL,
    input_type VARCHAR(30) NOT NULL,

    numeric_value NUMERIC(24,8) NOT NULL,

    unit_code VARCHAR(30),

    currency_code CHAR(3),

    valuation_date DATE,

    period_unit VARCHAR(20),

    source_reference TEXT,

    metadata JSONB NOT NULL DEFAULT '{}',

    created_by UUID NOT NULL,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_risk_quantitative_inputs_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_risk_quantitative_input_code
        UNIQUE (
            tenant_id,
            assessment_id,
            input_code
        ),

    CONSTRAINT fk_quantitative_inputs_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_quantitative_inputs_creator
        FOREIGN KEY (tenant_id, created_by)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_quantitative_input_type
        CHECK (
            input_type IN (
                'ASSET_VALUE',
                'EXPOSURE_FACTOR',
                'ARO',
                'PROBABILITY',
                'SLE',
                'OTHER'
            )
        ),

    CONSTRAINT chk_quantitative_probability
        CHECK (
            input_type <> 'PROBABILITY'
            OR numeric_value BETWEEN 0 AND 1
        ),

    CONSTRAINT chk_quantitative_aro
        CHECK (
            input_type <> 'ARO'
            OR numeric_value >= 0
        ),

    CONSTRAINT chk_quantitative_asset_value
        CHECK (
            input_type <> 'ASSET_VALUE'
            OR numeric_value >= 0
        ),

    CONSTRAINT chk_quantitative_exposure_factor
        CHECK (
            input_type <> 'EXPOSURE_FACTOR'
            OR numeric_value BETWEEN 0 AND 1
        ),

    CONSTRAINT chk_quantitative_currency
        CHECK (
            currency_code IS NULL
            OR currency_code ~ '^[A-Z]{3}$'
        ),

    CONSTRAINT chk_quantitative_monetary_currency
        CHECK (
            input_type NOT IN ('ASSET_VALUE', 'SLE')
            OR currency_code IS NOT NULL
        )
);

CREATE INDEX idx_quantitative_inputs_assessment
    ON risk_quantitative_inputs(
        tenant_id,
        assessment_id
    );


-- ============================================================
-- 10. ASSESSMENT SCENARIOS
-- ============================================================

CREATE TABLE risk_assessment_scenarios (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    assessment_id UUID NOT NULL,

    scenario_code VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,

    probability NUMERIC(12,8),

    scenario_type VARCHAR(30) NOT NULL DEFAULT 'CUSTOM',

    input_overrides JSONB NOT NULL DEFAULT '{}',

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_risk_assessment_scenarios_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_risk_assessment_scenario_code
        UNIQUE (
            tenant_id,
            assessment_id,
            scenario_code
        ),

    CONSTRAINT fk_assessment_scenarios_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT chk_assessment_scenario_probability
        CHECK (
            probability IS NULL
            OR probability BETWEEN 0 AND 1
        ),

    CONSTRAINT chk_assessment_scenario_type
        CHECK (
            scenario_type IN (
                'BEST_CASE',
                'BASE_CASE',
                'WORST_CASE',
                'CUSTOM'
            )
        )
);

CREATE INDEX idx_assessment_scenarios_assessment
    ON risk_assessment_scenarios(
        tenant_id,
        assessment_id
    );


-- ============================================================
-- 11. CALCULATION EXECUTION LOGS
-- Created before results because results reference executions.
-- One row represents one complete calculation execution.
-- ============================================================

CREATE TABLE risk_assessment_calculation_logs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    assessment_id UUID NOT NULL,

    execution_id UUID NOT NULL DEFAULT gen_random_uuid(),

    formula_definition_id UUID,

    engine_version VARCHAR(50) NOT NULL,

    execution_status VARCHAR(20) NOT NULL,

    input_snapshot JSONB NOT NULL,
    output_snapshot JSONB,

    error_code VARCHAR(100),
    error_message TEXT,

    execution_duration_ms INTEGER,

    executed_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_calculation_logs_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_calculation_logs_execution
        UNIQUE (tenant_id, execution_id),

    CONSTRAINT fk_calculation_logs_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_calculation_logs_formula
        FOREIGN KEY (tenant_id, formula_definition_id)
        REFERENCES assessment_formula_definitions(tenant_id, id),

    CONSTRAINT chk_calculation_execution_status
        CHECK (
            execution_status IN ('SUCCESS', 'FAILED')
        ),

    CONSTRAINT chk_calculation_execution_duration
        CHECK (
            execution_duration_ms IS NULL
            OR execution_duration_ms >= 0
        )
);

CREATE INDEX idx_calculation_logs_assessment
    ON risk_assessment_calculation_logs(
        tenant_id,
        assessment_id,
        executed_at DESC
    );


-- ============================================================
-- 12. ASSESSMENT RESULTS
-- ============================================================

CREATE TABLE risk_assessment_results (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    assessment_id UUID NOT NULL,

    calculation_execution_id UUID NOT NULL,

    result_code VARCHAR(100) NOT NULL,
    result_type VARCHAR(30) NOT NULL,

    numeric_value NUMERIC(24,8),
    text_value TEXT,

    currency_code CHAR(3),
    measurement_unit VARCHAR(30),

    classification VARCHAR(30),

    calculation_metadata JSONB NOT NULL DEFAULT '{}',

    calculated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_risk_assessment_results_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_risk_assessment_execution_result
        UNIQUE (
            tenant_id,
            calculation_execution_id,
            result_code
        ),

    CONSTRAINT fk_assessment_results_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_assessment_results_execution
        FOREIGN KEY (tenant_id, calculation_execution_id)
        REFERENCES risk_assessment_calculation_logs(
            tenant_id,
            execution_id
        ),

    CONSTRAINT chk_assessment_result_type
        CHECK (
            result_type IN (
                'SCORE',
                'RISK_LEVEL',
                'SLE',
                'ALE',
                'PROBABILITY',
                'OTHER'
            )
        ),

    CONSTRAINT chk_assessment_result_currency
        CHECK (
            currency_code IS NULL
            OR currency_code ~ '^[A-Z]{3}$'
        ),

    CONSTRAINT chk_assessment_result_classification
        CHECK (
            classification IS NULL
            OR classification IN (
                'LOW',
                'MEDIUM',
                'HIGH',
                'CRITICAL'
            )
        ),

    CONSTRAINT chk_assessment_result_value
        CHECK (
            numeric_value IS NOT NULL
            OR text_value IS NOT NULL
            OR classification IS NOT NULL
        )
);

CREATE INDEX idx_assessment_results_assessment
    ON risk_assessment_results(
        tenant_id,
        assessment_id
    );


-- ============================================================
-- 13. ASSESSMENT REVIEWS
-- ============================================================

CREATE TABLE risk_assessment_reviews (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    assessment_id UUID NOT NULL,

    reviewer_id UUID NOT NULL,

    review_status VARCHAR(20) NOT NULL,

    comments TEXT,

    reviewed_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_assessment_reviews_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT fk_assessment_reviews_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_assessment_reviews_reviewer
        FOREIGN KEY (tenant_id, reviewer_id)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_assessment_review_status
        CHECK (
            review_status IN (
                'APPROVED',
                'REJECTED',
                'NEEDS_CHANGES'
            )
        )
);

CREATE INDEX idx_assessment_reviews_history
    ON risk_assessment_reviews(
        tenant_id,
        assessment_id,
        reviewed_at DESC
    );


-- ============================================================
-- 14. ASSESSMENT APPROVALS
-- ============================================================

CREATE TABLE risk_assessment_approvals (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    assessment_id UUID NOT NULL,

    approver_id UUID NOT NULL,

    approval_status VARCHAR(20) NOT NULL,

    comments TEXT,

    approval_level INTEGER NOT NULL,

    decided_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_assessment_approvals_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT fk_assessment_approvals_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_assessment_approvals_approver
        FOREIGN KEY (tenant_id, approver_id)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_assessment_approval_status
        CHECK (
            approval_status IN ('APPROVED', 'REJECTED')
        ),

    CONSTRAINT chk_assessment_approval_level
        CHECK (approval_level > 0)
);

CREATE INDEX idx_assessment_approvals_history
    ON risk_assessment_approvals(
        tenant_id,
        assessment_id,
        approval_level
    );


-- ============================================================
-- 15. ASSESSMENT SNAPSHOTS
-- ============================================================

CREATE TABLE risk_assessment_snapshots (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    assessment_id UUID NOT NULL,

    snapshot_number INTEGER NOT NULL,

    snapshot_type VARCHAR(30) NOT NULL,

    model_version_id UUID NOT NULL,

    snapshot_data JSONB NOT NULL,

    content_hash VARCHAR(64) NOT NULL,

    hash_algorithm VARCHAR(20) NOT NULL DEFAULT 'SHA256',

    created_by UUID NOT NULL,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_assessment_snapshots_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT uq_assessment_snapshot_number
        UNIQUE (
            tenant_id,
            assessment_id,
            snapshot_number
        ),

    CONSTRAINT fk_assessment_snapshots_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_assessment_snapshots_model_version
        FOREIGN KEY (tenant_id, model_version_id)
        REFERENCES assessment_model_versions(tenant_id, id),

    CONSTRAINT fk_assessment_snapshots_creator
        FOREIGN KEY (tenant_id, created_by)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_assessment_snapshot_number
        CHECK (snapshot_number > 0),

    CONSTRAINT chk_assessment_snapshot_type
        CHECK (
            snapshot_type IN (
                'REVIEW',
                'APPROVAL',
                'FINALIZATION'
            )
        ),

    CONSTRAINT chk_assessment_snapshot_hash
        CHECK (content_hash ~ '^[0-9a-f]{64}$'),

    CONSTRAINT chk_assessment_snapshot_hash_algorithm
        CHECK (hash_algorithm = 'SHA256')
);

CREATE INDEX idx_assessment_snapshots_history
    ON risk_assessment_snapshots(
        tenant_id,
        assessment_id,
        snapshot_number DESC
    );


-- ============================================================
-- 16. AI ASSESSMENT SUGGESTIONS
-- ============================================================

CREATE TABLE risk_assessment_ai_suggestions (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    tenant_id UUID NOT NULL,
    assessment_id UUID NOT NULL,

    dimension_id UUID,

    suggestion_type VARCHAR(50) NOT NULL,

    suggested_value JSONB NOT NULL,

    explanation TEXT NOT NULL,

    confidence_score NUMERIC(5,4),

    model_provider VARCHAR(100) NOT NULL,
    model_identifier VARCHAR(150) NOT NULL,

    review_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',

    reviewed_by UUID,
    reviewed_at TIMESTAMPTZ,

    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    CONSTRAINT uq_assessment_ai_suggestions_tenant_id
        UNIQUE (tenant_id, id),

    CONSTRAINT fk_ai_suggestions_assessment
        FOREIGN KEY (tenant_id, assessment_id)
        REFERENCES risk_assessments(tenant_id, id),

    CONSTRAINT fk_ai_suggestions_dimension
        FOREIGN KEY (tenant_id, dimension_id)
        REFERENCES assessment_dimensions(tenant_id, id),

    CONSTRAINT fk_ai_suggestions_reviewer
        FOREIGN KEY (tenant_id, reviewed_by)
        REFERENCES users(tenant_id, id),

    CONSTRAINT chk_ai_suggestion_confidence
        CHECK (
            confidence_score IS NULL
            OR confidence_score BETWEEN 0 AND 1
        ),

    CONSTRAINT chk_ai_suggestion_review_status
        CHECK (
            review_status IN (
                'PENDING',
                'ACCEPTED',
                'REJECTED'
            )
        ),

    CONSTRAINT chk_ai_suggestion_review_metadata
        CHECK (
            (
                review_status = 'PENDING'
                AND reviewed_by IS NULL
                AND reviewed_at IS NULL
            )
            OR
            (
                review_status IN ('ACCEPTED', 'REJECTED')
                AND reviewed_by IS NOT NULL
                AND reviewed_at IS NOT NULL
            )
        )
);

CREATE INDEX idx_ai_suggestions_assessment
    ON risk_assessment_ai_suggestions(
        tenant_id,
        assessment_id,
        review_status
    );


-- ============================================================
-- 17. ROW LEVEL SECURITY
-- Apply to every tenant-owned table.
-- ============================================================

DO $$
DECLARE
    table_name TEXT;
    tenant_tables TEXT[] := ARRAY[
        'assessment_models',
        'assessment_model_versions',
        'assessment_dimensions',
        'assessment_scale_levels',
        'assessment_formula_definitions',
        'risk_assessments',
        'risk_assessment_values',
        'risk_quantitative_inputs',
        'risk_assessment_scenarios',
        'risk_assessment_calculation_logs',
        'risk_assessment_results',
        'risk_assessment_reviews',
        'risk_assessment_approvals',
        'risk_assessment_snapshots',
        'risk_assessment_ai_suggestions'
    ];
BEGIN
    FOREACH table_name IN ARRAY tenant_tables
    LOOP
        EXECUTE format(
            'ALTER TABLE %I ENABLE ROW LEVEL SECURITY',
            table_name
        );

        EXECUTE format(
            'ALTER TABLE %I FORCE ROW LEVEL SECURITY',
            table_name
        );

        EXECUTE format(
            'CREATE POLICY tenant_isolation_policy ON %I
             USING (
                tenant_id =
                NULLIF(current_setting(''app.tenant_id'', true), '''')::uuid
             )
             WITH CHECK (
                tenant_id =
                NULLIF(current_setting(''app.tenant_id'', true), '''')::uuid
             )',
            table_name
        );
    END LOOP;
END $$;


-- ============================================================
-- 18. TENANT CONTEXT
-- ============================================================

-- Application must establish tenant context inside a transaction.
--
-- Example:
--
-- BEGIN;
--
-- SELECT set_config(
--     'app.tenant_id',
--     '00000000-0000-0000-0000-000000000001',
--     true
-- );
--
-- SELECT *
-- FROM risk_assessments;
--
-- COMMIT;
--
-- The third parameter TRUE makes the setting transaction-local.
--
-- Never trust a tenant_id supplied by the frontend without
-- server-side authorization.


-- ============================================================
-- 19. SECURITY AND PERMISSIONS
-- ============================================================

-- Create a dedicated application role outside this script.
--
-- Example:
--
-- CREATE ROLE risk_app_user LOGIN;
--
-- GRANT SELECT, INSERT, UPDATE, DELETE
-- ON ALL TABLES IN SCHEMA public
-- TO risk_app_user;
--
-- GRANT USAGE, SELECT
-- ON ALL SEQUENCES IN SCHEMA public
-- TO risk_app_user;
--
-- The application role must:
--   - NOT be a superuser.
--   - NOT have BYPASSRLS.
--   - NOT own tenant tables.
--
-- Restrict direct UPDATE and DELETE access to immutable
-- historical records through database permissions or
-- controlled service roles.
--
-- RLS is not a substitute for application authorization.


-- ============================================================
-- 20. VALIDATION QUERIES
-- ============================================================

-- Check tables:
--
-- SELECT table_name
-- FROM information_schema.tables
-- WHERE table_schema = 'public'
-- AND table_name LIKE 'risk_assessment%';
--
-- Check RLS:
--
-- SELECT
--     schemaname,
--     tablename,
--     rowsecurity,
--     forcerowsecurity
-- FROM pg_tables
-- WHERE schemaname = 'public'
-- AND tablename IN (
--     'risk_assessments',
--     'risk_assessment_values',
--     'risk_assessment_results'
-- );
--
-- Check policies:
--
-- SELECT *
-- FROM pg_policies
-- WHERE schemaname = 'public';
--
-- Check constraints:
--
-- SELECT
--     conrelid::regclass AS table_name,
--     conname,
--     contype
-- FROM pg_constraint
-- WHERE connamespace = 'public'::regnamespace
-- ORDER BY conrelid::regclass::text;


-- ============================================================
-- END OF RISK ASSESSMENT SCHEMA
-- ============================================================
