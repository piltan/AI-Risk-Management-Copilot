
# Assessment Data Model
## AI-Powered Risk Management System

**Document:** ASSESSMENT_DATA_MODEL.md  
**Version:** 1.0  
**Status:** Initial Design  
**Module:** Risk Assessment Engine

---

# 1. Purpose

This document defines the logical data model for the Risk Assessment Engine.

It translates the requirements defined in:

- RISK_ASSESSMENT_ENGINE.md
- CALCULATION_METHODS.md

into a structured data model.

The model covers:

- Assessment model management
- Model versioning
- Assessment dimensions
- Scoring scales
- Formula definitions
- Risk assessment executions
- Assessment inputs
- Quantitative inputs
- Calculation results
- Review and approval
- Historical snapshots
- Calculation execution logs
- AI-generated recommendations

This document is the logical foundation for the physical PostgreSQL schema.

# 2. Data Modeling Principles

The data model follows these principles:

1. Multi-tenant data isolation.
2. Configurable assessment methodologies.
3. Immutable model versions after publication.
4. Independent assessment executions.
5. Separation of inputs and calculated outputs.
6. Reproducible calculations.
7. Historical traceability.
8. Explicit measurement units.
9. Human approval and accountability.
10. Secure AI integration.

# 3. Core Domain Model

The assessment domain consists of the following entities:

| Entity | Purpose |
|---|---|
| Assessment Model | Defines an organization's assessment methodology |
| Assessment Model Version | Defines a specific version of a model |
| Assessment Dimension | Defines an assessment dimension |
| Assessment Scale Level | Defines available scoring levels |
| Assessment Formula Definition | Stores configurable calculation formulas |
| Risk Assessment | Represents an assessment execution |
| Risk Assessment Value | Stores dimension-level input values |
| Risk Quantitative Input | Stores financial and statistical inputs |
| Risk Assessment Scenario | Stores scenario-specific assessment data |
| Risk Assessment Result | Stores calculated outputs |
| Risk Assessment Review | Stores review history |
| Risk Assessment Approval | Stores approval decisions |
| Risk Assessment Snapshot | Stores immutable assessment states |
| Risk Assessment Calculation Log | Stores calculation execution history |

# 4. Assessment Model

## 4.1 assessment_models

Represents a configurable assessment methodology.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| tenant_id | UUID nullable | Owning organization; null for system templates |
| name | VARCHAR(150) | Model name |
| code | VARCHAR(100) | Unique model code within its scope |
| description | TEXT | Model description |
| methodology_type | VARCHAR(30) | Qualitative, Semi-Quantitative, Quantitative, Hybrid |
| ownership_scope | VARCHAR(20) | SYSTEM or TENANT |
| status | VARCHAR(20) | ACTIVE, INACTIVE, ARCHIVED |
| created_by | UUID | Creator |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

Business rules:

- System templates are owned by the platform.
- Tenant models belong to exactly one tenant.
- A tenant may create a model based on a system template.
- System templates must not be directly modified by tenants.
- A model can have multiple versions.
- Published model versions cannot be modified.

# 5. Assessment Model Version

## 5.1 assessment_model_versions

Represents an immutable version of an assessment model.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| model_id | UUID | Parent model |
| version_number | INTEGER | Version sequence |
| methodology_config | JSONB | Methodology configuration |
| aggregation_config | JSONB | Aggregation rules |
| classification_config | JSONB | Risk classification configuration |
| rounding_config | JSONB | Precision and rounding rules |
| status | VARCHAR(20) | DRAFT, PUBLISHED, RETIRED |
| effective_from | DATE | Effective date |
| effective_until | DATE nullable | Expiration date |
| published_by | UUID nullable | Publisher |
| published_at | TIMESTAMP nullable | Publication timestamp |
| created_at | TIMESTAMP | Creation timestamp |

Business rules:

- Version numbers must be unique within a model.
- Only DRAFT versions can be edited.
- PUBLISHED versions are immutable.
- Historical assessments retain their original model version.
- New calculation rules require a new model version.

## 5.2 methodology_config

Example:

{
  "methodology": "HYBRID",
  "primary_method": "SEMI_QUANTITATIVE",
  "supports_qualitative": true,
  "supports_quantitative": true,
  "default_assessment_stages": [
    "INHERENT",
    "RESIDUAL",
    "TARGET"
  ]
}

The JSON structure must be validated against a versioned application schema.

# 6. Assessment Dimensions

## 6.1 assessment_dimensions

Defines the dimensions used by a model version.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| model_version_id | UUID | Assessment model version |
| code | VARCHAR(100) | Dimension code |
| name | VARCHAR(150) | Dimension name |
| description | TEXT | Description |
| dimension_type | VARCHAR(30) | LIKELIHOOD, IMPACT, CUSTOM |
| measurement_type | VARCHAR(30) | ORDINAL, NUMERIC, MONETARY, PROBABILITY, FREQUENCY |
| unit_code | VARCHAR(30) nullable | Measurement unit |
| is_required | BOOLEAN | Required input |
| is_aggregatable | BOOLEAN | Eligible for aggregation |
| aggregation_weight | NUMERIC(12,8) nullable | Aggregation weight |
| display_order | INTEGER | Display sequence |
| configuration | JSONB | Additional settings |

Examples:

- Likelihood
- Financial Impact
- Operational Impact
- Regulatory Impact
- Reputational Impact
- Probability
- Asset Exposure
- Control Effectiveness

Business rules:

- A dimension belongs to exactly one model version.
- Dimension codes must be unique within that version.
- Dimensions must declare their measurement type.
- Incompatible measurement types must not be aggregated implicitly.
- Dimension definitions are immutable after model publication.

# 7. Assessment Scale Levels

## 7.1 assessment_scale_levels

Defines possible values for ordinal and semi-quantitative dimensions.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| dimension_id | UUID | Parent dimension |
| level_code | VARCHAR(50) | Level identifier |
| level_name | VARCHAR(100) | Display name |
| numeric_value | NUMERIC(18,6) | Internal score |
| description | TEXT | Level description |
| display_order | INTEGER | Ordering |
| metadata | JSONB | Additional configuration |

Example:

| Code | Name | Value |
|---|---|---:|
| RARE | Rare | 1 |
| UNLIKELY | Unlikely | 2 |
| POSSIBLE | Possible | 3 |
| LIKELY | Likely | 4 |
| ALMOST_CERTAIN | Almost Certain | 5 |

The engine must distinguish ordinal values from actual measurable quantities.

# 8. Assessment Formula Definitions

## 8.1 assessment_formula_definitions

Stores calculation formulas associated with a model version.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| model_version_id | UUID | Model version |
| code | VARCHAR(100) | Formula identifier |
| name | VARCHAR(150) | Formula name |
| formula_type | VARCHAR(30) | SCORING, AGGREGATION, CLASSIFICATION, QUANTITATIVE |
| expression | TEXT | Restricted DSL expression |
| input_schema | JSONB | Input definitions |
| output_schema | JSONB | Output definition |
| validation_rules | JSONB | Validation configuration |
| version_number | INTEGER | Formula version |
| status | VARCHAR(20) | DRAFT, ACTIVE, RETIRED |
| created_at | TIMESTAMP | Creation timestamp |

Example:

{
  "code": "BASIC_RISK_SCORE",
  "formula_type": "SCORING",
  "expression": "LIKELIHOOD * IMPACT",
  "input_schema": {
    "LIKELIHOOD": "DECIMAL",
    "IMPACT": "DECIMAL"
  },
  "output_schema": {
    "type": "DECIMAL",
    "unit": "RISK_SCORE"
  }
}

Formula execution must use a restricted interpreter.

# 9. Risk Assessment

## 9.1 risk_assessments

Represents one assessment execution for a specific risk and assessment stage.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| tenant_id | UUID | Tenant identifier |
| risk_id | UUID | Assessed risk |
| model_version_id | UUID | Model version used |
| baseline_assessment_id | UUID nullable | Related preceding assessment |
| assessment_type | VARCHAR(20) | INHERENT, RESIDUAL, TARGET |
| assessment_number | INTEGER | Revision number for this risk and stage |
| title | VARCHAR(200) | Assessment title |
| status | VARCHAR(30) | DRAFT, IN_PROGRESS, UNDER_REVIEW, APPROVED, REJECTED, FINALIZED |
| assessment_date | DATE | Assessment date |
| assessment_period_start | DATE nullable | Assessment period start |
| assessment_period_end | DATE nullable | Assessment period end |
| assessed_by | UUID | Assessor |
| finalized_at | TIMESTAMP nullable | Finalization time |
| created_at | TIMESTAMP | Creation timestamp |
| updated_at | TIMESTAMP | Last update |

Business rules:

- Each assessment belongs to one risk.
- Each assessment uses exactly one published model version.
- Each assessment represents exactly one assessment stage.
- INHERENT, RESIDUAL, and TARGET are independent assessment records.
- RESIDUAL assessments may reference an INHERENT baseline.
- TARGET assessments may reference a RESIDUAL baseline.
- A new assessment revision must not overwrite an approved historical assessment.
- Assessment revisions must have an explicit relationship to their preceding assessment where applicable.

Recommended lifecycle:

DRAFT
→ IN_PROGRESS
→ UNDER_REVIEW
→ APPROVED
→ FINALIZED

A rejected assessment may return to DRAFT or IN_PROGRESS according to workflow policy.

# 10. Assessment Values

## 10.1 risk_assessment_values

Stores dimension-level inputs.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Assessment |
| dimension_id | UUID | Assessment dimension |
| scale_level_id | UUID nullable | Selected scale level |
| numeric_value | NUMERIC(24,8) nullable | Numeric input |
| text_value | TEXT nullable | Qualitative input |
| boolean_value | BOOLEAN nullable | Boolean input |
| measurement_unit | VARCHAR(30) nullable | Unit |
| input_source | VARCHAR(30) | MANUAL, IMPORT, AI_SUGGESTION, SYSTEM |
| entered_by | UUID nullable | Input creator |
| created_at | TIMESTAMP | Creation time |

Business rules:

- An input must match the measurement type of its dimension.
- Only one applicable value representation should be populated for a given input.
- Scale-based inputs must reference a valid scale level.
- AI suggestions must not silently overwrite approved manual values.
- Required dimensions must be completed before calculation.

# 11. Quantitative Inputs

## 11.1 risk_quantitative_inputs

Stores quantitative calculation inputs.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Assessment |
| input_code | VARCHAR(100) | Input identifier |
| input_type | VARCHAR(30) | ASSET_VALUE, EXPOSURE_FACTOR, ARO, PROBABILITY, SLE, OTHER |
| numeric_value | NUMERIC(24,8) | Input value |
| unit_code | VARCHAR(30) nullable | Measurement unit |
| currency_code | CHAR(3) nullable | ISO 4217 currency |
| valuation_date | DATE nullable | Valuation date |
| period_unit | VARCHAR(20) nullable | YEAR, MONTH, DAY |
| source_reference | TEXT nullable | Source or evidence reference |
| metadata | JSONB | Additional details |
| created_at | TIMESTAMP | Creation timestamp |

Example:

{
  "input_code": "ASSET_VALUE",
  "input_type": "ASSET_VALUE",
  "numeric_value": 1000000000,
  "currency_code": "IRR",
  "valuation_date": "2026-12-01"
}

Business rules:

- Currency is mandatory for monetary inputs.
- ARO must be non-negative.
- Probability must be between 0 and 1.
- Exposure factor must be between 0 and 1 when using the SLE model.
- Financial calculations must preserve currency and valuation date.
- Currency conversion must use an explicit exchange rate and source.

# 12. Assessment Scenarios

## 12.1 risk_assessment_scenarios

Stores alternative scenarios within an assessment.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Parent assessment |
| scenario_code | VARCHAR(100) | Scenario identifier |
| name | VARCHAR(150) | Scenario name |
| description | TEXT | Scenario description |
| probability | NUMERIC(12,8) nullable | Scenario probability |
| scenario_type | VARCHAR(30) | BEST_CASE, BASE_CASE, WORST_CASE, CUSTOM |
| input_overrides | JSONB | Scenario-specific inputs |
| created_at | TIMESTAMP | Creation timestamp |

Business rules:

- Scenario probability must be between 0 and 1 when used.
- Scenario probability aggregation rules must be defined by the model.
- Scenario inputs must not overwrite the baseline assessment inputs.
- Scenario calculations must preserve the model version.

# 13. Assessment Results

## 13.1 risk_assessment_results

Stores calculation outputs.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Parent assessment |
| result_code | VARCHAR(100) | Result identifier |
| result_type | VARCHAR(30) | SCORE, RISK_LEVEL, SLE, ALE, PROBABILITY, OTHER |
| numeric_value | NUMERIC(24,8) nullable | Numeric result |
| text_value | TEXT nullable | Text result |
| currency_code | CHAR(3) nullable | Currency |
| measurement_unit | VARCHAR(30) nullable | Result unit |
| classification | VARCHAR(30) nullable | LOW, MEDIUM, HIGH, CRITICAL |
| calculation_metadata | JSONB | Calculation details |
| calculated_at | TIMESTAMP | Calculation time |

Examples:

| Result Code | Type | Value |
|---|---|---:|
| RISK_SCORE | SCORE | 20 |
| RISK_LEVEL | RISK_LEVEL | Critical |
| SLE | SLE | 500000000 |
| ALE | ALE | 200000000 |

Business rules:

- Results must be associated with the exact assessment.
- Each result must have a defined unit or classification domain.
- Monetary results must include currency.
- Results must identify the formula and model version used.
- Recalculation must be traceable.

# 14. Assessment Reviews

## 14.1 risk_assessment_reviews

Stores review history.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Assessment |
| reviewer_id | UUID | Reviewer |
| review_status | VARCHAR(20) | APPROVED, REJECTED, NEEDS_CHANGES |
| comments | TEXT nullable | Review comments |
| reviewed_at | TIMESTAMP | Review timestamp |

Review records should be append-only.

# 15. Assessment Approvals

## 15.1 risk_assessment_approvals

Stores formal approval decisions.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Assessment |
| approver_id | UUID | Approver |
| approval_status | VARCHAR(20) | APPROVED, REJECTED |
| comments | TEXT nullable | Approval comments |
| approval_level | INTEGER | Approval sequence |
| decided_at | TIMESTAMP | Decision timestamp |

Business rules:

- Approval permissions must be checked server-side.
- Segregation of duties may prevent an assessor from approving their own assessment.
- Approval history must be immutable.
- Finalization requires all mandatory approvals.

# 16. Assessment Snapshots

## 16.1 risk_assessment_snapshots

Stores immutable historical assessment states.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Parent assessment |
| snapshot_number | INTEGER | Snapshot sequence |
| snapshot_type | VARCHAR(30) | REVIEW, APPROVAL, FINALIZATION |
| model_version_id | UUID | Model version |
| snapshot_data | JSONB | Complete assessment state |
| content_hash | VARCHAR(128) | Integrity hash |
| created_by | UUID | Snapshot creator |
| created_at | TIMESTAMP | Creation time |

Business rules:

- Snapshots are append-only.
- Finalized assessment snapshots cannot be modified.
- A new revision creates a new assessment or a new controlled revision.
- Snapshot content must include inputs, outputs, formula references, model version, and relevant approval history.
- Hash verification must be supported.

# 17. Calculation Logs

## 17.1 risk_assessment_calculation_logs

Stores calculation execution history.

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Assessment |
| formula_definition_id | UUID nullable | Formula used |
| execution_id | UUID | Calculation execution identifier |
| engine_version | VARCHAR(50) | Calculation engine version |
| execution_status | VARCHAR(20) | SUCCESS, FAILED |
| input_snapshot | JSONB | Execution inputs |
| output_snapshot | JSONB | Execution outputs |
| error_code | VARCHAR(100) nullable | Error code |
| error_message | TEXT nullable | Error description |
| execution_duration_ms | INTEGER nullable | Duration |
| executed_at | TIMESTAMP | Execution time |

Business rules:

- Every calculation execution must be traceable.
- Failed executions must also be logged.
- Logs must not contain secrets or unnecessary personal data.
- Calculation logs should be append-only.

# 18. AI Assessment Recommendations

AI recommendations are stored separately from official assessment values.

Recommended entity:

## 18.1 risk_assessment_ai_suggestions

Attributes:

| Attribute | Type | Description |
|---|---|---|
| id | UUID | Primary identifier |
| assessment_id | UUID | Assessment |
| dimension_id | UUID nullable | Related dimension |
| suggestion_type | VARCHAR(50) | LIKELIHOOD, IMPACT, FORMULA, OTHER |
| suggested_value | JSONB | Proposed value |
| explanation | TEXT | AI explanation |
| confidence_score | NUMERIC(5,4) nullable | Model confidence |
| model_provider | VARCHAR(100) | AI provider |
| model_identifier | VARCHAR(150) | AI model |
| review_status | VARCHAR(20) | PENDING, ACCEPTED, REJECTED |
| reviewed_by | UUID nullable | Human reviewer |
| reviewed_at | TIMESTAMP nullable | Review time |
| created_at | TIMESTAMP | Creation time |

AI suggestions must never be treated as approved assessment inputs without explicit human acceptance.

# 19. Entity Relationships

The main relationships are:

- One assessment model has many model versions.
- One model version has many assessment dimensions.
- One dimension has many scale levels.
- One model version has many formula definitions.
- One risk has many assessment executions.
- One model version can be used by many assessments.
- One assessment has many assessment values.
- One assessment has many quantitative inputs.
- One assessment has many scenarios.
- One assessment has many results.
- One assessment has many reviews and approvals.
- One assessment has many snapshots.
- One assessment has many calculation logs.
- One assessment may have many AI suggestions.
- One assessment may reference a preceding baseline assessment.

# 20. Tenant Isolation

All tenant-owned records must be isolated.

The following records must carry tenant context directly or through an enforceable parent relationship:

- Assessment Models
- Risk Assessments
- Assessment Values
- Quantitative Inputs
- Scenarios
- Results
- Reviews
- Approvals
- Snapshots
- Calculation Logs
- AI Suggestions

Tenant isolation must be enforced in:

1. Application authorization.
2. Database query scopes.
3. PostgreSQL Row-Level Security.
4. Foreign key relationships where applicable.
5. API authorization middleware.

System templates must be read-only for tenant users.

# 21. Data Integrity and Constraints

The physical database implementation must enforce:

- Primary keys.
- Foreign keys.
- Tenant-safe composite foreign keys.
- Unique model version numbers.
- Unique dimension codes per model version.
- Unique assessment revision numbers per risk and stage.
- Valid assessment stage values.
- Valid assessment lifecycle states.
- Numeric range constraints.
- Required measurement units.
- Valid currency codes.
- Unique snapshot numbers per assessment.
- Unique calculation execution identifiers.

Application-level validation must complement database constraints.

# 22. Physical Database Design Considerations

The following data types are recommended for PostgreSQL:

| Data Category | PostgreSQL Type |
|---|---|
| Identifiers | UUID |
| Financial Values | NUMERIC(24,8) |
| Probability | NUMERIC(12,8) |
| Scores | NUMERIC(18,6) |
| Weights | NUMERIC(12,8) |
| Configuration | JSONB |
| Currency | CHAR(3) |
| Dates | DATE |
| Timestamps | TIMESTAMPTZ |
| Hashes | VARCHAR(128) |

Use composite foreign keys to ensure tenant-safe relationships.

For system templates, use a clearly defined ownership scope and separate uniqueness rules for system-owned and tenant-owned models.

# 23. Migration from Legacy Risk Scoring

The earlier simplified scoring structure may contain:

- risk_scoring_profiles
- risk_scoring_levels
- scoring_profile_id
- likelihood_score
- impact_score
- calculated_score
- risk_level
- methodology_snapshot

The new assessment model replaces the legacy scoring profile design.

Recommended migration strategy:

1. Create assessment_models.
2. Create assessment_model_versions.
3. Convert legacy scoring profiles into assessment models.
4. Convert scoring levels into assessment dimensions and scale levels.
5. Create a model version for each migrated profile.
6. Map existing risk assessments to the new model versions.
7. Migrate existing likelihood and impact values into risk_assessment_values.
8. Preserve historical calculated scores and classifications.
9. Validate migrated records.
10. Deprecate legacy scoring tables after successful verification.

Do not maintain two independent sources of truth for assessment scoring.

# 24. MVP Data Model Scope

The initial implementation should include:

- assessment_models
- assessment_model_versions
- assessment_dimensions
- assessment_scale_levels
- assessment_formula_definitions
- risk_assessments
- risk_assessment_values
- risk_quantitative_inputs
- risk_assessment_results
- risk_assessment_reviews
- risk_assessment_approvals
- risk_assessment_snapshots
- risk_assessment_calculation_logs

The following may be implemented in a later iteration:

- Advanced scenario analysis
- Advanced AI recommendation history
- Advanced risk appetite management
- Monte Carlo simulation
- Currency conversion management
- Complex statistical distributions

# 25. Acceptance Criteria

The data model is ready for physical database design when:

1. Every assessment is associated with a risk and model version.
2. Each assessment has an explicit stage.
3. Model versions are immutable after publication.
4. Assessment dimensions support multiple measurement types.
5. Inputs and outputs are stored separately.
6. Quantitative values preserve units and currencies.
7. Assessment revisions preserve historical traceability.
8. Inherent, residual, and target assessments can be linked.
9. Reviews and approvals are auditable.
10. Snapshots preserve reproducible historical states.
11. AI suggestions remain separate from approved values.
12. Tenant isolation is enforceable at database and application levels.

# 26. Next Design Artifact

The next document is:

PHYSICAL_DATABASE_SCHEMA.md

It will define:

- PostgreSQL table definitions
- Column data types
- Primary keys
- Foreign keys
- Composite tenant-safe relationships
- Unique constraints
- Check constraints
- Indexes
- JSONB validation strategy
- Row-Level Security policies
- Data retention and deletion rules

After approval of the physical schema, Laravel migrations will be implemented.
