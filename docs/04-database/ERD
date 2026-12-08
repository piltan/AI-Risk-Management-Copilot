
# Entity Relationship Diagram (ERD)
## AI-Powered Risk Management System

**Version:** 1.0  
**Database:** PostgreSQL  
**Primary Key Strategy:** UUID  
**Architecture:** Modular Monolith + AI Microservice

---

# 1. ERD Scope

The ERD covers the following domains:

1. Tenant and Organization Management
2. Identity and Access Management
3. Risk Management
4. Risk Assessment
5. Risk Treatment
6. Compliance Management
7. Control Management
8. Evidence Management
9. AI Intelligence
10. Activity Logging

---

# 2. Complete MVP ERD

```mermaid
erDiagram

    TENANTS {
        uuid id PK
        varchar name
        varchar slug UK
        varchar status
        jsonb settings
        timestamptz created_at
    }

    USERS {
        uuid id PK
        varchar name
        varchar email UK
        varchar password
        varchar status
        timestamptz created_at
    }

    TENANT_MEMBERSHIPS {
        uuid id PK
        uuid tenant_id FK
        uuid user_id FK
        varchar status
        timestamptz joined_at
    }

    ORGANIZATION_UNITS {
        uuid id PK
        uuid tenant_id FK
        uuid parent_id FK
        uuid manager_user_id FK
        varchar name
        varchar code
        varchar unit_type
    }

    ROLES {
        uuid id PK
        uuid tenant_id FK
        varchar name
        boolean is_system
    }

    PERMISSIONS {
        uuid id PK
        varchar code UK
        varchar module
        varchar description
    }

    MEMBERSHIP_ROLES {
        uuid membership_id PK, FK
        uuid role_id PK, FK
    }

    ROLE_PERMISSIONS {
        uuid role_id PK, FK
        uuid permission_id PK, FK
    }

    RISK_CATEGORIES {
        uuid id PK
        uuid tenant_id FK
        uuid parent_id FK
        varchar name
        boolean is_active
    }

    RISKS {
        uuid id PK
        uuid tenant_id FK
        uuid organization_unit_id FK
        uuid category_id FK
        uuid owner_user_id FK
        varchar risk_code
        varchar title
        text description
        varchar status
        timestamptz created_at
    }

    RISK_SCORING_PROFILES {
        uuid id PK
        uuid tenant_id FK
        varchar name
        integer version
        jsonb formula
        boolean is_active
    }

    RISK_SCORING_LEVELS {
        uuid id PK
        uuid scoring_profile_id FK
        varchar level_name
        numeric minimum_score
        numeric maximum_score
        integer priority
    }

    RISK_ASSESSMENTS {
        uuid id PK
        uuid tenant_id FK
        uuid risk_id FK
        uuid scoring_profile_id FK
        uuid assessed_by FK
        varchar assessment_type
        numeric likelihood_score
        numeric impact_score
        numeric calculated_score
        varchar risk_level
        jsonb methodology_snapshot
        date assessment_date
    }

    RISK_TREATMENT_PLANS {
        uuid id PK
        uuid tenant_id FK
        uuid risk_id FK
        uuid owner_user_id FK
        varchar treatment_strategy
        varchar status
        date planned_start_date
        date planned_end_date
    }

    TREATMENT_ACTIONS {
        uuid id PK
        uuid tenant_id FK
        uuid treatment_plan_id FK
        uuid assigned_to FK
        varchar title
        varchar status
        date due_date
        timestamptz completed_at
    }

    FRAMEWORKS {
        uuid id PK
        varchar code
        varchar name
        varchar publisher
        boolean is_system
    }

    FRAMEWORK_VERSIONS {
        uuid id PK
        uuid framework_id FK
        varchar version_number
        date publication_date
        varchar status
    }

    FRAMEWORK_REQUIREMENTS {
        uuid id PK
        uuid framework_version_id FK
        uuid parent_id FK
        varchar requirement_code
        varchar title
        text description
    }

    TENANT_FRAMEWORKS {
        uuid id PK
        uuid tenant_id FK
        uuid framework_version_id FK
        varchar status
        date adoption_date
    }

    COMPLIANCE_ASSESSMENTS {
        uuid id PK
        uuid tenant_id FK
        uuid tenant_framework_id FK
        uuid assessed_by FK
        varchar assessment_name
        varchar status
        date assessment_date
    }

    REQUIREMENT_ASSESSMENTS {
        uuid id PK
        uuid tenant_id FK
        uuid compliance_assessment_id FK
        uuid framework_requirement_id FK
        varchar implementation_status
        text gap_description
    }

    CONTROL_LIBRARY {
        uuid id PK
        varchar code
        varchar title
        text description
        varchar control_type
        boolean is_system
    }

    CONTROL_INSTANCES {
        uuid id PK
        uuid tenant_id FK
        uuid control_library_id FK
        uuid organization_unit_id FK
        uuid owner_user_id FK
        varchar control_code
        varchar title
        varchar implementation_status
    }

    REQUIREMENT_CONTROL_MAPPINGS {
        uuid id PK
        uuid tenant_id FK
        uuid framework_requirement_id FK
        uuid control_instance_id FK
    }

    RISK_CONTROL_MAPPINGS {
        uuid id PK
        uuid tenant_id FK
        uuid risk_id FK
        uuid control_instance_id FK
        varchar relationship_type
    }

    EVIDENCE {
        uuid id PK
        uuid tenant_id FK
        uuid uploaded_by FK
        varchar title
        varchar storage_path
        varchar checksum
        bigint file_size
        timestamptz uploaded_at
    }

    EVIDENCE_LINKS {
        uuid id PK
        uuid tenant_id FK
        uuid evidence_id FK
        varchar entity_type
        uuid entity_id
        varchar relationship_type
    }

    AI_RUNS {
        uuid id PK
        uuid tenant_id FK
        uuid requested_by FK
        varchar run_type
        varchar provider
        varchar model_name
        varchar model_version
        varchar prompt_version
        varchar status
        jsonb input_reference
    }

    AI_RECOMMENDATIONS {
        uuid id PK
        uuid tenant_id FK
        uuid ai_run_id FK
        varchar recommendation_type
        varchar entity_type
        uuid entity_id
        jsonb recommendation
        numeric confidence_score
        varchar review_status
        uuid reviewed_by FK
    }

    AI_SOURCES {
        uuid id PK
        uuid tenant_id FK
        uuid ai_recommendation_id FK
        varchar source_type
        jsonb source_reference
        text excerpt
    }

    ACTIVITY_LOGS {
        uuid id PK
        uuid tenant_id FK
        uuid actor_user_id FK
        varchar action
        varchar entity_type
        uuid entity_id
        jsonb old_values
        jsonb new_values
        timestamptz occurred_at
    }

    TENANTS ||--o{ TENANT_MEMBERSHIPS : has
    USERS ||--o{ TENANT_MEMBERSHIPS : joins

    TENANTS ||--o{ ORGANIZATION_UNITS : contains
    ORGANIZATION_UNITS o|--o{ ORGANIZATION_UNITS : parent_of

    TENANTS ||--o{ ROLES : defines
    TENANT_MEMBERSHIPS ||--o{ MEMBERSHIP_ROLES : assigned
    ROLES ||--o{ MEMBERSHIP_ROLES : includes
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : defines

    TENANTS ||--o{ RISK_CATEGORIES : defines
    RISK_CATEGORIES o|--o{ RISK_CATEGORIES : parent_of
    TENANTS ||--o{ RISKS : owns
    ORGANIZATION_UNITS o|--o{ RISKS : responsible_for
    USERS o|--o{ RISKS : owns
    RISK_CATEGORIES o|--o{ RISKS : classifies

    TENANTS ||--o{ RISK_SCORING_PROFILES : configures
    RISK_SCORING_PROFILES ||--o{ RISK_SCORING_LEVELS : defines
    RISKS ||--o{ RISK_ASSESSMENTS : assessed
    RISK_SCORING_PROFILES ||--o{ RISK_ASSESSMENTS : evaluates
    USERS ||--o{ RISK_ASSESSMENTS : performs

    RISKS ||--o{ RISK_TREATMENT_PLANS : treated_by
    RISK_TREATMENT_PLANS ||--o{ TREATMENT_ACTIONS : contains
    USERS ||--o{ TREATMENT_ACTIONS : assigned

    FRAMEWORKS ||--o{ FRAMEWORK_VERSIONS : versions
    FRAMEWORK_VERSIONS ||--o{ FRAMEWORK_REQUIREMENTS : contains
    FRAMEWORK_REQUIREMENTS o|--o{ FRAMEWORK_REQUIREMENTS : parent_of

    TENANTS ||--o{ TENANT_FRAMEWORKS : adopts
    FRAMEWORK_VERSIONS ||--o{ TENANT_FRAMEWORKS : selected
    TENANT_FRAMEWORKS ||--o{ COMPLIANCE_ASSESSMENTS : assessed
    COMPLIANCE_ASSESSMENTS ||--o{ REQUIREMENT_ASSESSMENTS : contains
    FRAMEWORK_REQUIREMENTS ||--o{ REQUIREMENT_ASSESSMENTS : evaluated

    CONTROL_LIBRARY ||--o{ CONTROL_INSTANCES : instantiates
    TENANTS ||--o{ CONTROL_INSTANCES : manages
    FRAMEWORK_REQUIREMENTS ||--o{ REQUIREMENT_CONTROL_MAPPINGS : maps
    CONTROL_INSTANCES ||--o{ REQUIREMENT_CONTROL_MAPPINGS : satisfies

    RISKS ||--o{ RISK_CONTROL_MAPPINGS : mitigated_by
    CONTROL_INSTANCES ||--o{ RISK_CONTROL_MAPPINGS : mitigates

    TENANTS ||--o{ EVIDENCE : stores
    EVIDENCE ||--o{ EVIDENCE_LINKS : linked

    TENANTS ||--o{ AI_RUNS : requests
    AI_RUNS ||--o{ AI_RECOMMENDATIONS : generates
    AI_RECOMMENDATIONS ||--o{ AI_SOURCES : supported_by

    TENANTS ||--o{ ACTIVITY_LOGS : records
```

---

# 3. Critical Relationship Rules

## 3.1 Tenant Relationships

Every tenant-owned record must be associated with exactly one tenant.

Examples:

- One tenant has many risks.
- One tenant has many users through memberships.
- One tenant has many compliance assessments.
- One tenant has many control instances.

Users may belong to multiple tenants.

## 3.2 Risk Relationships

A risk can have:

- Multiple assessments over time.
- Multiple treatment plans.
- Multiple associated controls.
- Multiple evidence records.
- Multiple AI recommendations.

Historical assessments must not be overwritten when a new assessment is created.

## 3.3 Compliance Relationships

A tenant may adopt multiple framework versions.

Each framework version contains multiple requirements.

A requirement may be mapped to multiple controls, and a control may satisfy multiple requirements.

## 3.4 Control Relationships

A control can mitigate multiple risks.

A risk can be mitigated by multiple controls.

Controls should be reusable within the tenant's organizational structure.

## 3.5 AI Relationships

Each AI run can generate multiple recommendations.

Each recommendation can reference multiple supporting sources.

AI output must be traceable to:

- Model and model version
- Prompt version
- Input references
- Supporting sources
- Human reviewer
- Review decision

---

# 4. Important Database Constraints

The following constraints should be implemented in PostgreSQL.

## 4.1 Tenant-scoped uniqueness

```sql
ALTER TABLE risks
ADD CONSTRAINT uq_risks_tenant_code
UNIQUE (tenant_id, risk_code);

ALTER TABLE organization_units
ADD CONSTRAINT uq_org_units_tenant_code
UNIQUE (tenant_id, code);
```

## 4.2 Tenant-safe foreign keys

Tenant-scoped relationships must prevent records from referencing another tenant's data.

Example:

```sql
ALTER TABLE risks
ADD CONSTRAINT uq_risks_tenant_id
UNIQUE (tenant_id, id);

ALTER TABLE risk_assessments
ADD CONSTRAINT fk_assessments_risks_tenant
FOREIGN KEY (tenant_id, risk_id)
REFERENCES risks (tenant_id, id);
```

The same pattern should be applied to other tenant-owned relationships.

## 4.3 Membership uniqueness

```sql
ALTER TABLE tenant_memberships
ADD CONSTRAINT uq_membership_tenant_user
UNIQUE (tenant_id, user_id);
```

## 4.4 Assessment integrity

- Scores must be within the configured scoring scale.
- Each assessment must reference a valid scoring profile.
- Historical scoring snapshots must be preserved.
- Assessment records should not be silently overwritten.

---

# 5. Design Decisions

| Area | Decision |
|---|---|
| Primary key | UUID |
| Tenant model | Shared database |
| Tenant isolation | tenant_id + RLS + application authorization |
| User model | Global users with tenant memberships |
| Risk scoring | Configurable and versioned |
| Framework model | Data-driven and versioned |
| Controls | Shared catalog + tenant instances |
| Evidence | Object storage + metadata |
| AI integration | API-based |
| Audit trail | Append-only |
| Historical data | Preserve assessment snapshots |

---

# 6. Important Implementation Notes

1. Use composite foreign keys to prevent cross-tenant references.
2. Use PostgreSQL Row-Level Security as an additional security layer.
3. Do not rely on frontend tenant filtering.
4. Use database transactions when creating related business records.
5. Avoid hard deletes for important risk and compliance records.
6. Keep AI execution independent from the primary database.
7. Validate polymorphic evidence links in the application layer.
8. Add indexes based on actual query patterns.
9. Maintain migrations under version control.
10. Test tenant isolation with automated integration tests.

---

# 7. Next Deliverables

After approval of this ERD:

1. Physical PostgreSQL schema.
2. Laravel migrations.
3. Eloquent models and relationships.
4. Database seeders.
5. Tenant isolation tests.
6. API data contracts.
