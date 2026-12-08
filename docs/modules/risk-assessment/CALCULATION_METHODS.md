
# Calculation Methods
## AI-Powered Risk Management System

**Document:** CALCULATION_METHODS.md  
**Version:** 1.0  
**Status:** Initial Design  
**Module:** Risk Assessment Engine  
**Product:** AI-Powered Risk Management System

---

# 1. Purpose

This document defines the mathematical methods, calculation rules, scoring models, aggregation mechanisms, and validation requirements used by the Risk Assessment Engine.

The engine supports three primary assessment methodologies:

1. Qualitative Risk Assessment
2. Semi-Quantitative Risk Assessment
3. Quantitative Risk Assessment

A configurable hybrid methodology combines these approaches when appropriate.

The calculation methods must be configurable at the organization level and version-controlled.

# 2. Calculation Design Principles

The calculation engine shall follow these principles:

- Configurable calculation models.
- Organization-specific scoring methodologies.
- Version-controlled formulas and thresholds.
- Deterministic and reproducible calculations.
- Separation of input values and calculated results.
- Explicit distinction between inherent, residual, and target risk.
- No implicit conversion between qualitative scores and monetary values.
- Support for multiple currencies and valuation dates.
- Human review and approval of assessment results.
- Safe execution of custom formulas.

All calculations must be performed using the exact formula and model version assigned to the assessment.

# 3. Risk Assessment Methodologies

## 3.1 Qualitative Assessment

Qualitative assessment uses descriptive levels instead of numerical measurements.

Example:

| Dimension | Levels |
|---|---|
| Likelihood | Rare, Unlikely, Possible, Likely, Almost Certain |
| Impact | Insignificant, Minor, Moderate, Major, Severe |

Each level has an organization-defined ordering and description.

The engine may internally map these levels to ordinal values for classification or matrix lookup.

Important:

Ordinal values do not automatically represent measurable quantities. Arithmetic operations on them must only be performed when the selected assessment model explicitly defines that operation.

## 3.2 Semi-Quantitative Assessment

Semi-quantitative assessment assigns numerical scores to qualitative categories.

Default example:

| Score | Likelihood | Impact |
|---:|---|---|
| 1 | Rare | Insignificant |
| 2 | Unlikely | Minor |
| 3 | Possible | Moderate |
| 4 | Likely | Major |
| 5 | Almost Certain | Severe |

### Basic Risk Score

Formula:

Risk Score = Likelihood × Impact

Example:

Likelihood = 4  
Impact = 5

Risk Score = 4 × 5 = 20

Maximum score = 25.

### Default Risk Classification

| Score Range | Risk Level |
|---|---|
| 1–4 | Low |
| 5–9 | Medium |
| 10–16 | High |
| 17–25 | Critical |

These thresholds are examples only.

Each organization must be able to configure its own classification thresholds.

The engine must validate that classification ranges do not overlap and cover the intended score domain.

## 3.3 Qualitative Matrix-Based Assessment

Organizations may define a risk matrix without using multiplication.

For example:

- Likelihood: Rare to Almost Certain
- Impact: Insignificant to Severe
- Matrix cell: predefined risk level

The engine must support a configurable matrix lookup.

This is useful when an organization wants a non-linear relationship between likelihood and impact.

The matrix definition must be versioned.

# 4. Likelihood Calculation

Likelihood represents the probability or frequency of a risk event occurring within a defined period.

Supported methods:

1. Qualitative likelihood
2. Semi-quantitative likelihood
3. Probability-based likelihood
4. Frequency-based likelihood

## 4.1 Probability-Based Likelihood

Probability is represented as a decimal between 0 and 1.

Example:

P(Event) = 0.25

This means a 25% probability within the explicitly defined assessment period.

Validation:

0 <= Probability <= 1

The assessment period must be stored with the probability.

## 4.2 Frequency-Based Likelihood

Frequency represents the expected number of events within a specified period.

Example:

Expected occurrences = 3 events/year.

The engine must distinguish frequency from probability.

Frequency can exceed 1, whereas probability cannot.

## 4.3 Mapping Probability to Qualitative Levels

An organization may define probability bands.

Example:

| Probability | Likelihood |
|---|---|
| 0–5% | Rare |
| >5–20% | Unlikely |
| >20–50% | Possible |
| >50–80% | Likely |
| >80–100% | Almost Certain |

These boundaries must be configurable.

# 5. Impact Calculation

Impact represents the consequences of a risk event.

An organization may define multiple impact dimensions.

Examples:

- Financial Impact
- Operational Impact
- Regulatory Impact
- Reputational Impact
- Legal Impact
- Customer Impact
- Health and Safety Impact
- Environmental Impact
- Information Security Impact

Each dimension may have its own scale.

## 5.1 Multi-Dimensional Impact

Example:

| Impact Dimension | Score |
|---|---:|
| Financial | 4 |
| Operational | 3 |
| Regulatory | 5 |
| Reputational | 4 |

The engine must support configurable aggregation methods:

- Maximum
- Weighted Average
- Weighted Sum
- Custom Formula
- Matrix Lookup

Example weighted average:

Impact Score = Σ(Weight × Dimension Score) / Σ(Weights)

Assuming:

Financial Weight = 0.30  
Operational Weight = 0.25  
Regulatory Weight = 0.30  
Reputational Weight = 0.15

Impact Score:

= (0.30 × 4) + (0.25 × 3) + (0.30 × 5) + (0.15 × 4)

= 4.05

The resulting score may be classified using the organization's configured scale.

Weights must be non-negative. If the selected model requires normalized weights, their sum must equal 1 within the configured precision tolerance.

# 6. Inherent Risk Calculation

Inherent risk represents the level of risk before considering the effect of existing controls.

It must be calculated using the selected assessment model.

## 6.1 Semi-Quantitative Method

Inherent Risk Score = Inherent Likelihood × Inherent Impact

Example:

Likelihood = 4  
Impact = 5

Inherent Risk = 20

## 6.2 Quantitative Method

Inherent risk may be calculated using financial exposure.

The calculation depends on the selected quantitative model.

Existing controls must not be used to reduce inherent risk.

# 7. Quantitative Risk Calculation

Quantitative assessment estimates risk using measurable financial or statistical values.

The engine supports the following concepts:

- Asset Value
- Exposure Factor
- Single Loss Expectancy
- Annual Rate of Occurrence
- Annual Loss Expectancy
- Loss Distribution (future capability)

## 7.1 Single Loss Expectancy (SLE)

Formula:

SLE = Asset Value × Exposure Factor

Where:

- Asset Value: Monetary value exposed to the risk.
- Exposure Factor: Estimated proportion of asset value lost during an event.

Example:

Asset Value = 1,000,000,000 IRR  
Exposure Factor = 0.50

SLE = 1,000,000,000 × 0.50

SLE = 500,000,000 IRR

Validation:

- Asset Value >= 0
- 0 <= Exposure Factor <= 1

## 7.2 Annual Rate of Occurrence (ARO)

ARO represents the expected number of occurrences per year.

Example:

ARO = 0.4

This represents an expected frequency of 0.4 events per year.

ARO must be non-negative.

ARO is not a probability and must not be validated using a maximum value of 1.

## 7.3 Annual Loss Expectancy (ALE)

Formula:

ALE = SLE × ARO

Example:

SLE = 500,000,000 IRR  
ARO = 0.4

ALE = 500,000,000 × 0.4

ALE = 200,000,000 IRR/year

The output must include:

- Amount
- Currency
- Annual period
- Valuation date
- Calculation model version

## 7.4 Quantitative Calculation Limitations

The initial release supports basic deterministic quantitative calculations.

The following capabilities are reserved for later versions:

- Monte Carlo Simulation
- Probability Distributions
- Loss Event Frequency Modeling
- Sensitivity Analysis
- Scenario-Based Financial Modeling
- Value at Risk
- Advanced Expected Loss Modeling

# 8. Residual Risk Calculation

Residual risk represents the remaining risk after considering existing controls.

Two calculation approaches are supported.

## 8.1 Direct Assessment

The assessor independently evaluates residual likelihood and impact.

Formula:

Residual Risk Score =
Residual Likelihood × Residual Impact

Example:

Residual Likelihood = 2  
Residual Impact = 4

Residual Risk = 8

This method is preferred when the organization can assess the remaining exposure directly.

## 8.2 Control Effectiveness-Based Calculation

An organization may define a formula that adjusts risk based on control effectiveness.

However, control effectiveness must not automatically be treated as an equivalent percentage reduction in risk.

For example:

Control Effectiveness = 80%

This does not necessarily mean:

Residual Risk = Inherent Risk × 20%

A reduction factor must be explicitly defined and validated for the selected methodology.

Example of an explicitly configured model:

Residual Likelihood =
Inherent Likelihood × (1 - Likelihood Reduction Factor)

If:

Inherent Likelihood = 4  
Likelihood Reduction Factor = 0.50

Residual Likelihood = 2

The formula and its assumptions must be documented in the assessment model.

# 9. Control Effectiveness Calculation

Control effectiveness represents how effectively a control reduces the likelihood or impact of a risk.

Possible evaluation dimensions:

- Design Effectiveness
- Operating Effectiveness
- Coverage
- Implementation Status
- Testing Results
- Evidence Quality

## 9.1 Weighted Control Effectiveness

An organization may define:

Control Effectiveness =
Σ(Weight × Control Evaluation Score) / Σ(Weights)

Example:

| Dimension | Score | Weight |
|---|---:|---:|
| Design Effectiveness | 4 | 0.30 |
| Operating Effectiveness | 3 | 0.40 |
| Coverage | 5 | 0.30 |

Calculation:

(4 × 0.30) + (3 × 0.40) + (5 × 0.30)

= 3.9

If the scale is 1–5, normalized effectiveness can be:

Effectiveness Percentage =
((Score - Minimum Score) / (Maximum Score - Minimum Score)) × 100

For a score of 3.9:

((3.9 - 1) / (5 - 1)) × 100

= 72.5%

This percentage is an evaluation index, not automatically a risk reduction percentage.

The model must explicitly define how control effectiveness affects likelihood, impact, or exposure.

# 10. Target Risk Calculation

Target risk represents the expected risk level after planned risk treatment actions have been implemented.

Target risk must be distinguished from current residual risk.

Example:

| Risk Type | Likelihood | Impact | Score |
|---|---:|---:|---:|
| Inherent | 4 | 5 | 20 |
| Residual | 3 | 4 | 12 |
| Target | 2 | 3 | 6 |

Target risk is a planned or forecast value.

It must not be presented as the current risk state until the relevant treatment actions have been implemented and verified.

# 11. Hybrid Risk Calculation

The hybrid model supports the combination of qualitative, semi-quantitative, and quantitative inputs.

The engine must preserve the original measurement units.

Monetary values, probability values, ordinal scores, and normalized indexes must not be added together without a defined normalization and aggregation methodology.

## 11.1 Hybrid Assessment Example

An organization may define the following dimensions:

| Dimension | Method | Result |
|---|---|---:|
| Likelihood | Semi-Quantitative | 4 |
| Financial Impact | Quantitative | 500M IRR SLE |
| Operational Impact | Qualitative | Major |
| Regulatory Impact | Qualitative | Severe |

The model may use:

- A semi-quantitative score for the primary risk classification.
- ALE for financial exposure reporting.
- Qualitative classifications for operational and regulatory consequences.

The result is a multi-dimensional risk profile.

## 11.2 Hybrid Aggregation Options

Supported configurable strategies:

1. Primary Dimension
2. Weighted Normalized Score
3. Maximum Dimension
4. Risk Matrix Lookup
5. Custom Formula
6. Independent Dimension Reporting

The recommended default for the MVP is independent dimension reporting with an explicitly configured primary classification method.

This avoids misleading aggregation across incompatible measurement units.

# 12. Risk Level Classification

Risk levels are defined by the organization.

Example:

| Level | Minimum | Maximum |
|---|---:|---:|
| Low | 1 | 4 |
| Medium | 5 | 9 |
| High | 10 | 16 |
| Critical | 17 | 25 |

The classification engine must support:

- Configurable levels
- Configurable boundaries
- Labels and descriptions
- Colors and display metadata
- Model version association
- Boundary validation

The classification result must be stored with the assessment result.

# 13. Risk Appetite and Tolerance

Risk appetite defines the level and type of risk an organization is willing to accept.

Risk tolerance defines acceptable variation around the appetite.

The engine should support:

- Maximum acceptable risk score
- Maximum financial exposure
- Maximum probability
- Maximum impact
- Category-specific thresholds
- Business-unit-specific thresholds

Example:

Maximum acceptable ALE = 100,000,000 IRR/year.

Calculated ALE = 200,000,000 IRR/year.

Result:

Risk Appetite Status = Exceeded.

Risk appetite rules must be versioned and associated with the relevant organization and assessment context.

The initial MVP may store the assessment's appetite evaluation as a configurable threshold comparison. Advanced appetite management can be implemented in a later module.

# 14. Custom Formula Engine

Organizations may define their own calculation formulas.

The formula engine must use a restricted Domain-Specific Language (DSL).

It must never execute arbitrary:

- PHP
- Python
- JavaScript
- SQL
- Shell Commands

## 14.1 Supported Operators

- Addition (+)
- Subtraction (-)
- Multiplication (*)
- Division (/)
- Comparison operators
- Parentheses
- Approved mathematical functions
- Conditional expressions from an approved expression set

## 14.2 Example Formula

LIKELIHOOD * IMPACT

Another example:

(WEIGHT_FINANCIAL * FINANCIAL_IMPACT +
 WEIGHT_OPERATIONAL * OPERATIONAL_IMPACT) /
(WEIGHT_FINANCIAL + WEIGHT_OPERATIONAL)

## 14.3 Formula Definition

Each formula must include:

- Formula identifier
- Formula name
- Formula version
- Input variable definitions
- Input data types
- Output data type
- Unit or measurement domain
- Formula expression
- Validation rules
- Rounding policy
- Test cases
- Activation status

## 14.4 Formula Execution Rules

The execution engine must:

1. Parse the formula.
2. Validate its syntax.
3. Validate allowed variables.
4. Validate input types.
5. Check division by zero.
6. Apply execution limits.
7. Execute using a safe interpreter.
8. Validate the output.
9. Store calculation metadata.

Formula definitions must be immutable after activation. Changes require a new version.

# 15. Calculation Precision and Rounding

The engine must use decimal arithmetic for financial and risk calculations.

Binary floating-point arithmetic should not be used for financial calculations where exact decimal behavior is required.

Recommended database types:

- Monetary values: NUMERIC(24,6)
- Probabilities: NUMERIC(12,8)
- Scores: NUMERIC(18,6)
- Weights: NUMERIC(12,8)
- Exposure factors: NUMERIC(12,8)

Rounding rules must be configurable at the model level.

Supported policies:

- ROUND_HALF_UP
- ROUND_HALF_EVEN
- ROUND_DOWN
- ROUND_UP

The calculation engine must retain sufficient intermediate precision and round only according to the defined calculation policy.

# 16. Calculation Validation Rules

The engine must validate all calculation inputs.

Examples:

| Input | Validation |
|---|---|
| Probability | Between 0 and 1 |
| ARO | Greater than or equal to 0 |
| Asset Value | Greater than or equal to 0 |
| Exposure Factor | Between 0 and 1 |
| Weight | Greater than or equal to 0 |
| Score | Within configured scale |
| Currency | Valid ISO 4217 code |
| Assessment Period | Valid and explicitly defined |

Additional validations:

- All required dimensions must have values.
- Formula variables must exist.
- Formula output must match the declared output type.
- Classification ranges must be valid.
- Model version must be active or explicitly permitted for historical execution.
- Cross-currency aggregation requires an approved conversion rate and valuation date.

# 17. Calculation Execution and Reproducibility

Every calculation execution must preserve:

- Assessment ID
- Model ID
- Model version ID
- Formula version ID
- Input values
- Normalized input values, where applicable
- Calculation output
- Measurement units
- Currency
- Calculation timestamp
- Engine version
- Rounding policy
- Execution status

The engine must support historical recalculation for verification purposes without modifying finalized historical snapshots.

A recalculation using a new model version must create a new result or assessment revision.

# 18. Calculation Test Cases

The following test cases are required for the initial implementation.

## Test Case 1: Basic Semi-Quantitative

Input:

Likelihood = 4  
Impact = 5

Expected:

Risk Score = 20  
Risk Level = Critical (using the example thresholds)

## Test Case 2: Low Risk

Input:

Likelihood = 1  
Impact = 2

Expected:

Risk Score = 2  
Risk Level = Low

## Test Case 3: Quantitative SLE

Input:

Asset Value = 1,000,000,000 IRR  
Exposure Factor = 0.50

Expected:

SLE = 500,000,000 IRR

## Test Case 4: Quantitative ALE

Input:

SLE = 500,000,000 IRR  
ARO = 0.40

Expected:

ALE = 200,000,000 IRR/year

## Test Case 5: Weighted Impact

Input:

Financial = 4, Weight = 0.30  
Operational = 3, Weight = 0.25  
Regulatory = 5, Weight = 0.30  
Reputational = 4, Weight = 0.15

Expected:

Impact Score = 4.05

## Test Case 6: Residual Risk

Input:

Residual Likelihood = 2  
Residual Impact = 4

Expected:

Residual Risk Score = 8

## Test Case 7: Invalid Probability

Input:

Probability = 1.25

Expected:

Validation Error.

## Test Case 8: Division by Zero

Formula:

ASSET_VALUE / ARO

Input:

ARO = 0

Expected:

Calculation Error: Division by zero.

## Test Case 9: Model Version Reproducibility

Input:

An assessment executed with model version 1.

Action:

Create model version 2 and modify the classification thresholds.

Expected:

The original assessment retains its original model version and classification result.

# 19. AI-Assisted Calculation

AI may assist in the following activities:

- Suggesting likelihood values
- Suggesting impact levels
- Recommending assessment dimensions
- Identifying missing inputs
- Suggesting calculation models
- Explaining calculation results
- Detecting inconsistent assessment values

AI must not silently overwrite approved assessment inputs or calculation results.

AI-generated values must be stored separately from validated assessment values.

The assessment owner or authorized reviewer must approve AI suggestions before they become official assessment inputs.

# 20. MVP Implementation Scope

The initial release must implement:

| Capability | MVP |
|---|---|
| Qualitative Assessment | Yes |
| Semi-Quantitative Assessment | Yes |
| 5×5 Risk Matrix | Yes |
| Custom Scales | Yes |
| Custom Dimensions | Yes |
| Configurable Thresholds | Yes |
| Custom Formulas | Restricted DSL |
| Inherent Risk | Yes |
| Residual Risk | Yes |
| Target Risk | Yes |
| Basic SLE Calculation | Yes |
| Basic ARO Calculation | Yes |
| Basic ALE Calculation | Yes |
| Hybrid Assessment | Basic |
| Model Versioning | Yes |
| Historical Snapshots | Yes |
| AI Recommendations | Basic |
| Monte Carlo Simulation | Later |
| Advanced Statistical Modeling | Later |

# 21. Future Enhancements

Potential future capabilities:

- Monte Carlo Simulation
- Bayesian Risk Analysis
- Fault Tree Analysis
- Event Tree Analysis
- Bow-Tie Analysis
- Scenario-Based Analysis
- Sensitivity Analysis
- Predictive Risk Analytics
- Advanced Financial Risk Modeling
- Machine Learning-Based Probability Estimation

These capabilities should be introduced as additional calculation methods without breaking existing model versions.

# 22. Acceptance Criteria

The Calculation Engine is considered ready when:

1. It supports qualitative, semi-quantitative, and quantitative assessment.
2. Each organization can configure its own assessment models.
3. Each model supports version-controlled dimensions and formulas.
4. Inherent, residual, and target risk are calculated independently.
5. Quantitative calculations support financial values and explicit units.
6. Hybrid assessment does not combine incompatible measurement units implicitly.
7. Custom formulas execute through a secure restricted DSL.
8. Calculation results are reproducible.
9. All calculations have automated test coverage.
10. AI suggestions remain separate from approved assessment values.

# 23. Conclusion

The Calculation Methods component provides the mathematical foundation of the Risk Assessment Engine.

Its configurable and version-controlled design allows organizations to implement their own risk assessment methodologies while maintaining calculation consistency, traceability, security, and reproducibility.

The next design artifact is:

ASSESSMENT_DATA_MODEL.md

This document will translate the calculation concepts, inputs, outputs, model versions, and assessment relationships into a formal data model.
