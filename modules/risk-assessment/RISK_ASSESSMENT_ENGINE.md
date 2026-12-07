
# Risk Assessment Engine
## AI-Powered Risk Management System

**Document Version:** 1.0  
**Status:** Initial Technical Design  
**Product Owner:** Alireza Piltan  
**Architecture:** Configurable Hybrid Risk Assessment Engine  
**Database:** PostgreSQL  
**Backend:** Laravel / PHP  
**Advanced Analytics:** Python / FastAPI

---

# 1. Purpose

This document defines the functional and technical design of the Risk Assessment Engine.

The engine provides a configurable framework for assessing organizational risks using qualitative, semi-quantitative, quantitative and hybrid methodologies.

The system must allow each organization to:

- Define its own risk assessment models.
- Configure risk dimensions and evaluation criteria.
- Define custom scoring scales.
- Configure calculation formulas.
- Define risk classification thresholds.
- Perform inherent, residual and target risk assessments.
- Perform financial and quantitative risk calculations.
- Maintain historical assessment records.
- Review and approve assessment results.
- Integrate AI-powered risk analysis.

The engine must support multiple assessment methodologies without requiring changes to application source code.

# 2. Design Principles

The following principles guide the engine design:

1. Configurability: Organizations can define their own assessment methodologies.
2. Versioning: Every published assessment model has an immutable version.
3. Reproducibility: Historical calculations must be reproducible.
4. Traceability: Every result must be traceable to its inputs and formula.
5. Extensibility: New dimensions and calculation methods can be introduced.
6. Tenant Isolation: Assessment configurations and results are tenant-scoped.
7. Human Oversight: Final approval remains under authorized human control.
8. Separation of Concerns: Configuration, calculation, storage and approval are separate responsibilities.
9. Data Integrity: Numerical values, units and currencies must be validated.
10. AI Governance: AI recommendations must remain distinguishable from approved assessment results.

# 3. Supported Assessment Methodologies

The engine supports four primary methodologies.

## 3.1 Qualitative Risk Assessment

Uses descriptive categories rather than numerical calculations.

Examples:

- Very Low
- Low
- Medium
- High
- Very High

Suitable for initial risk identification and organizations with limited quantitative data.

## 3.2 Semi-Quantitative Risk Assessment

Converts qualitative assessments into numerical scores.

Example:

Risk Score = Likelihood × Impact

A 5×5 matrix is the default example, but organizations can configure other scales.

## 3.3 Quantitative Risk Assessment

Uses numerical data, financial estimates and probability calculations.

Examples:

- Expected Annual Loss
- Single Loss Expectancy
- Annual Rate of Occurrence
- Scenario-based loss estimation
- Financial impact analysis

## 3.4 Hybrid Risk Assessment

Combines qualitative and quantitative methods.

A hybrid assessment may include:

- Likelihood score
- Financial impact
- Operational impact
- Legal impact
- Reputational impact
- Control effectiveness
- Expected annual loss
- Risk classification
- Confidence and uncertainty indicators

The organization defines which dimensions and calculations are relevant to its methodology.

Important: Scores with different units must not be aggregated without an explicitly configured and validated normalization methodology.

# 4. Engine Architecture

The engine consists of the following logical components:

1. Assessment Model Manager
2. Model Version Manager
3. Assessment Dimension Manager
4. Scale and Criteria Manager
5. Formula Definition Manager
6. Assessment Input Manager
7. Calculation Engine
8. Risk Classification Engine
9. Results Manager
10. Review and Approval Manager
11. Historical Snapshot Manager
12. AI Integration Interface

## 4.1 Logical Architecture

```mermaid
flowchart TD
    A[Assessment Model Configuration] --> B[Model Version Manager]
    B --> C[Assessment Input Layer]
    C --> D[Input Validation]
    D --> E[Calculation Engine]
    E --> F[Risk Classification Engine]
    F --> G[Assessment Results]
    G --> H[Human Review]
    H --> I[Approval Workflow]
    I --> J[Historical Snapshot]
    G --> K[AI Risk Intelligence]
    K --> H
```

# 5. Assessment Model Management

Each organization can define multiple assessment models.

Examples:

- Enterprise Risk Assessment Model
- Cybersecurity Risk Model
- Operational Risk Model
- Financial Risk Model
- Third-Party Risk Model
- Project Risk Model

Each model contains:

- Model name and description
- Assessment methodology
- Assessment dimensions
- Scoring scales
- Formula definitions
- Classification thresholds
- Configuration parameters
- Version history

## 5.1 Model Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Validation
    Validation --> Published
    Validation --> Draft
    Published --> Active
    Active --> Retired
    Retired --> [*]
```

Published model versions must be immutable.

Any change to a published model requires a new version.

# 6. Assessment Dimensions

Dimensions represent the factors used to evaluate a risk.

The platform must support standard and custom dimensions.

## 6.1 Standard Dimensions

| Dimension | Description |
|---|---|
| Likelihood | Probability of occurrence |
| Financial Impact | Financial consequences |
| Operational Impact | Impact on operations |
| Legal Impact | Legal and regulatory consequences |
| Reputational Impact | Reputation damage |
| Safety Impact | Health and safety consequences |
| Detectability | Ability to detect the risk event |
| Control Effectiveness | Effectiveness of existing controls |
| Recovery Impact | Recovery time and cost |

Organizations can define additional dimensions.

## 6.2 Dimension Configuration

Each dimension supports:

- Name
- Code
- Description
- Data type
- Scoring scale
- Weight
- Required or optional status
- Validation rules
- Display order

Supported data types:

- Ordinal
- Numeric
- Boolean
- Text

# 7. Scoring Scale Management

Each dimension may have its own scoring scale.

Example: Likelihood Scale

| Level | Score | Description |
|---|---:|---|
| Rare | 1 | Very unlikely |
| Unlikely | 2 | Unlikely |
| Possible | 3 | Could occur |
| Likely | 4 | Expected to occur |
| Almost Certain | 5 | Highly probable |

Example: Financial Impact Scale

| Level | Score | Description |
|---|---:|---|
| Insignificant | 1 | Negligible financial impact |
| Minor | 2 | Limited financial impact |
| Moderate | 3 | Manageable financial impact |
| Major | 4 | Significant financial impact |
| Severe | 5 | Critical financial impact |

The numerical thresholds and descriptions must be configurable by each tenant.

# 8. Calculation Engine

The calculation engine executes configured formulas using validated assessment inputs.

It must support:

- Arithmetic operations
- Comparison operations
- Conditional classification
- Weighted calculations
- Aggregation
- Range-based classification
- Scenario calculations
- Financial calculations

The formula execution environment must use a restricted and validated expression language.

Arbitrary SQL, PHP, Python or JavaScript execution is prohibited.

## 8.1 Formula Configuration

Example:

```json
{
  "formula_code": "INHERENT_RISK_SCORE",
  "operator": "multiply",
  "inputs": [
    "likelihood",
    "impact"
  ]
}
```

## 8.2 Supported Operators

Initial operators:

- add
- subtract
- multiply
- divide
- minimum
- maximum
- average
- weighted_average
- greater_than
- less_than
- equal
- conditional
- range_lookup

Division by zero, invalid inputs, incompatible units and out-of-range values must be rejected or handled through explicit validation rules.

# 9. Qualitative and Semi-Quantitative Calculations

The default semi-quantitative formula is:

Risk Score = Likelihood × Impact

Example:

Likelihood = 4  
Impact = 5

Risk Score = 20

## 9.1 Risk Classification

Example classification:

| Score | Level |
|---|---|
| 1–4 | Low |
| 5–9 | Medium |
| 10–16 | High |
| 17–25 | Critical |

These thresholds are illustrative and must be configurable.

## 9.2 Configurable Risk Matrix

Organizations must be able to configure:

- Number of likelihood levels
- Number of impact levels
- Score calculation formula
- Risk classification thresholds
- Color and display preferences
- Risk appetite boundaries

# 10. Quantitative Risk Assessment

Quantitative assessment supports financial and probabilistic calculations.

## 10.1 Single Loss Expectancy

SLE = Asset Value × Exposure Factor

Where:

- Asset Value represents the relevant financial value.
- Exposure Factor represents the estimated proportion of loss.

## 10.2 Annualized Rate of Occurrence

ARO represents the expected annual frequency of an event.

## 10.3 Annualized Loss Expectancy

ALE = SLE × ARO

Example:

Asset Value = 1,000,000,000 IRR  
Exposure Factor = 0.5  
ARO = 0.4

SLE = 500,000,000 IRR

ALE = 200,000,000 IRR per year

The currency and valuation date must be recorded.

## 10.4 Scenario-Based Expected Loss

Expected Loss = Sum(Probability × Loss)

Example:

| Scenario | Probability | Loss |
|---|---:|---:|
| Best Case | 0.20 | 100,000,000 |
| Expected Case | 0.60 | 300,000,000 |
| Worst Case | 0.20 | 800,000,000 |

Expected Loss = 360,000,000

Scenario probabilities must be validated when scenarios are defined as mutually exclusive and collectively exhaustive.

# 11. Hybrid Risk Assessment

Hybrid assessment combines qualitative ratings and quantitative estimates.

A typical model may include:

- Likelihood score
- Financial impact score
- Operational impact score
- Legal impact score
- Reputational impact score
- Expected annual loss
- Control effectiveness
- Confidence level

The model may generate several independent outputs.

Example:

| Result | Value |
|---|---:|
| Likelihood | 4/5 |
| Financial Impact | 5/5 |
| Operational Impact | 4/5 |
| Inherent Score | 20/25 |
| Expected Annual Loss | 200,000,000 IRR |
| Risk Level | Critical |

The system must preserve the original measurements alongside calculated results.

# 12. Inherent, Residual and Target Risk

The platform must distinguish three risk states.

## 12.1 Inherent Risk

Risk before considering existing controls.

## 12.2 Residual Risk

Risk remaining after considering existing controls.

Residual risk can be assessed directly or calculated using an explicitly configured control-effectiveness methodology.

The system must not assume that a percentage of control effectiveness automatically translates into an equivalent percentage reduction in risk.

## 12.3 Target Risk

The expected risk level after planned treatment actions.

Target risk is a planning objective, not an actual measurement of current risk.

# 13. Control Effectiveness

Control effectiveness may be assessed through:

- Design Effectiveness
- Operating Effectiveness
- Control Testing Results
- Evidence Quality
- Review Frequency

A tenant may define a calculation methodology for control effectiveness.

Any impact on residual risk must be explicitly configured and documented.

# 14. Risk Appetite Integration

The engine must support configurable risk appetite and tolerance thresholds.

Potential outputs:

- Within Appetite
- Near Tolerance
- Above Tolerance
- Outside Appetite

Risk appetite can be configured by:

- Risk category
- Organization unit
- Financial exposure
- Risk score
- Specific assessment dimension

Risk appetite thresholds must be versioned and preserved with the assessment snapshot.

# 15. Assessment Workflow

```mermaid
flowchart TD
    A[Select Risk] --> B[Select Assessment Model]
    B --> C[Create Assessment]
    C --> D[Enter Assessment Inputs]
    D --> E[Validate Inputs]
    E --> F[Execute Calculations]
    F --> G[Generate Results]
    G --> H[Review Assessment]
    H --> I{Approved?}
    I -->|Yes| J[Publish Assessment]
    I -->|No| K[Request Changes]
    K --> D
    J --> L[Create Immutable Snapshot]
```

## 15.1 Assessment Statuses

- Draft
- Calculated
- Submitted
- Under Review
- Changes Requested
- Approved
- Rejected
- Superseded

Only authorized users can submit or approve assessments.

An approved assessment must not be silently edited.

Changes require a new assessment or a controlled revision process.

# 16. Database Design

The following database tables support the engine.

| Table | Purpose |
|---|---|
| assessment_models | Assessment model definitions |
| assessment_model_versions | Model version history |
| assessment_dimensions | Assessment dimensions |
| assessment_scale_levels | Scoring scales |
| assessment_formula_definitions | Calculation formulas |
| risk_assessments | Assessment executions |
| risk_assessment_values | Assessment inputs |
| risk_assessment_scenarios | Risk scenarios |
| risk_quantitative_inputs | Quantitative input values |
| risk_assessment_results | Calculation outputs |
| risk_assessment_reviews | Review decisions |
| risk_assessment_approvals | Approval decisions |
| risk_assessment_snapshots | Immutable assessment snapshots |
| risk_assessment_calculation_logs | Calculation execution history |

All tenant-owned records must have tenant_id.

Tenant-safe foreign keys must prevent cross-tenant references.

# 17. Calculation Execution Lifecycle

Every calculation execution must follow these steps:

1. Load the published model version.
2. Load assessment inputs.
3. Validate input data types and ranges.
4. Validate required dimensions.
5. Resolve formula dependencies.
6. Execute formulas in a deterministic order.
7. Validate output types and units.
8. Apply classification thresholds.
9. Store calculation results.
10. Store calculation trace and engine version.
11. Return results for review.

A failed calculation must not produce an approved result.

# 18. Historical Reproducibility

Every finalized assessment must preserve:

- Assessment model ID
- Model version
- Model configuration snapshot
- Dimension definitions
- Scale definitions
- Formula definitions
- Input values
- Calculation engine version
- Calculation outputs
- Currency and units
- Approval history

A model change must never silently alter historical assessment results.

Snapshots should be immutable after finalization.

# 19. AI Integration

The Risk Assessment Engine may integrate with the AI Intelligence Layer.

AI capabilities may include:

- Risk identification suggestions
- Risk description improvement
- Assessment input recommendations
- Scenario generation
- Impact analysis
- Historical risk comparison
- Control gap identification
- Risk trend analysis
- Treatment recommendations

AI recommendations must be stored separately from approved assessment values.

The AI service communicates through application APIs and must not directly access the primary PostgreSQL database.

Human users remain responsible for accepting or rejecting AI recommendations.

# 20. Security Requirements

The engine must implement:

1. Tenant isolation.
2. Role-based access control.
3. Permission-based assessment operations.
4. Model publication permissions.
5. Assessment approval permissions.
6. Segregation of duties where required.
7. Immutable historical snapshots.
8. Audit logging.
9. Input validation.
10. Safe formula execution.
11. Protection of sensitive financial information.
12. Secure API communication.

# 21. Performance and Scalability

The engine should support:

- Multiple concurrent assessments.
- Configurable assessment models.
- Large organizational risk registers.
- Asynchronous advanced calculations.
- Caching of immutable published model configurations.
- Background processing for computationally intensive analyses.

Basic calculations should execute synchronously when practical.

Advanced simulations may be executed asynchronously.

# 22. MVP Scope

## Phase 1 – MVP

- Tenant-specific assessment models.
- Model versioning.
- Qualitative assessment.
- Semi-quantitative assessment.
- Configurable 5×5 risk matrix.
- Custom dimensions.
- Configurable scoring thresholds.
- Inherent risk assessment.
- Residual risk assessment.
- Basic quantitative inputs.
- ALE calculation.
- Assessment result storage.
- Review and approval.
- Immutable historical snapshots.
- Basic AI-assisted recommendations.

## Phase 2

- Advanced scenario analysis.
- Control effectiveness calculations.
- Risk appetite integration.
- Monte Carlo simulation.
- Probability distributions.
- Sensitivity analysis.
- Advanced financial modeling.
- Multiple currency conversion support.

## Phase 3

- Predictive risk analytics.
- Risk correlation modeling.
- Enterprise risk aggregation.
- Automated risk signals.
- Advanced AI-based risk forecasting.
- Cross-organizational benchmarking where legally and contractually permitted.

# 23. Technology Implementation

| Component | Technology |
|---|---|
| Backend | Laravel / PHP |
| Database | PostgreSQL |
| ORM | Laravel Eloquent |
| Formula Engine | Restricted expression evaluator |
| Advanced Analytics | Python / FastAPI |
| Background Jobs | Laravel Queue / Redis |
| API | REST / OpenAPI |
| Deployment | Docker |
| Monitoring | Prometheus / Grafana (planned) |

The MVP calculation engine should initially run within the Laravel application.

Advanced statistical calculations can be delegated to the Python service in later phases.

# 24. Acceptance Criteria

The initial engine will be considered ready when:

1. A tenant can create its own assessment model.
2. A tenant can configure model dimensions.
3. A tenant can define custom scoring scales.
4. A tenant can publish and version its model.
5. A user can assess a risk using a selected model version.
6. The system can calculate inherent and residual risk.
7. The system can perform basic quantitative calculations.
8. The system can classify risk based on configured thresholds.
9. The system preserves historical assessment snapshots.
10. Authorized users can review and approve assessments.
11. Tenant isolation is verified through automated tests.
12. Calculation results can be reproduced from stored inputs and model snapshots.

# 25. Future Development

The Risk Assessment Engine is a core platform capability.

Its future development should support:

- Enterprise risk aggregation
- Risk appetite and tolerance management
- Key Risk Indicators (KRIs)
- Advanced quantitative analysis
- Scenario simulation
- AI-powered risk intelligence
- Risk interdependency analysis
- Predictive risk analytics
- Business impact analysis

# 26. Conclusion

The Configurable Hybrid Risk Assessment Engine provides a flexible and extensible foundation for enterprise risk management.

By separating assessment configuration, calculation logic, risk classification, results and approval workflows, the platform can support different organizational methodologies without requiring source-code modifications.

The design supports both the initial MVP and future enterprise-level risk analytics capabilities.
