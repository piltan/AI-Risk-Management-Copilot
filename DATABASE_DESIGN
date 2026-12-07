
# Database Design
## AI-Powered Risk Management System

**Document Version:** 1.0  
**Status:** Initial Design  
**Product Owner:** Alireza Piltan  
**Database Engine:** PostgreSQL  
**Architecture:** Modular Monolith + AI Microservice  
**Deployment Models:** Cloud / On-Premise

---

# 1. Purpose

This document defines the logical and physical database design for the AI-Powered Risk Management System.

The database must support:

- Enterprise Risk Management (ERM)
- Governance, Risk and Compliance (GRC)
- Risk Identification and Assessment
- Risk Treatment and Monitoring
- Compliance Management
- Internal Controls Management
- Audit Management
- AI-powered Risk Intelligence
- Multi-tenancy and organizational hierarchy
- Cloud and On-Premise deployment

The data model is designed to support the initial MVP while allowing future expansion without major structural changes.

# 2. Database Design Principles

The following principles guide the database architecture:

1. **Multi-Tenancy:** Tenant-level data isolation.
2. **Modularity:** Database entities should align with business modules.
3. **Scalability:** Support growing data volumes and organizations.
4. **Configurability:** Risk models, scoring scales and compliance frameworks must be configurable.
5. **Traceability:** Important business decisions must be auditable.
6. **Security:** Sensitive information must be protected at database and application levels.
7. **Versioning:** Frameworks, scoring models and assessments must preserve historical versions.
8. **AI Governance:** AI-generated recommendations must be traceable and subject to human review.

# 3. Database Technology

| Component | Technology |
|---|---|
| Primary Database | PostgreSQL |
| Vector Search | pgvector (planned) |
| Cache | Redis |
| File Storage | S3 / MinIO |
| Database Access | Laravel Eloquent |
| Database Migrations | Laravel Migrations |
| AI Data Access | Through Laravel APIs only |

PostgreSQL is the system of record.

The AI Engine must not directly access the main application database.

# 4. Database Architecture Overview

The database is divided into the following logical domains:

| Domain | Description | MVP |
|---|---|---|
| Tenant & Organization | Customer and organizational structure | Yes |
| Identity & Access | Users, roles and permissions | Yes |
| Risk Management | Risk register and ownership | Yes |
| Risk Assessment | Assessment models and scoring | Yes |
| Risk Treatment | Treatment plans and actions | Yes |
| Compliance | Frameworks and requirements | Basic |
| Controls | Control library and control records | Basic |
| Evidence | Supporting documents and evidence | Basic |
| Reporting | Reporting data and metrics | Yes |
| Audit Management | Audit engagements and findings | Later |
| AI Intelligence | AI runs and recommendations | Basic |
| Workflow | Approvals and business processes | Later |
| Audit Trail | Immutable business activity history | Yes |

# 5. Entity Relationship Overview

The following diagram illustrates the main relationships.

```mermaid
erDiagram
    TENANTS ||--o{ TENANT_MEMBERSHIPS : has
    USERS ||--o{ TENANT_MEMBERSHIPS : joins

    TENANTS ||--o{ ORGANIZATION_UNITS : contains
    ORGANIZATION_UNITS ||--o{ ORGANIZATION_UNITS : parent_of

    TENANTS ||--o{ RISKS : owns
    ORGANIZATION_UNITS ||--o{ RISKS : responsible_for
    USERS ||--o{ RISKS : owns

    RISKS ||--o{ RISK_ASSESSMENTS : assessed_through
    RISK_ASSESSMENTS ||--o{ RISK_TREATMENT_PLANS : produces
    RISK_TREATMENT_PLANS ||--o{ TREATMENT_ACTIONS : contains

    TENANTS ||--o{ TENANT_FRAMEWORKS : adopts
    TENANT_FRAMEWORKS ||--o{ COMPLIANCE_ASSESSMENTS : assessed_through

    FRAMEWORK_VERSIONS ||--o{ FRAMEWORK_REQUIREMENTS : contains
    FRAMEWORK_REQUIREMENTS ||--o{ REQUIREMENT_CONTROL_MAPPINGS : maps
    CONTROLS ||--o{ REQUIREMENT_CONTROL_MAPPINGS : satisfies

    TENANTS ||--o{ CONTROL_INSTANCES : manages
    CONTROL_LIBRARY ||--o{ CONTROL_INSTANCES : instantiates

    RISKS ||--o{ RISK_CONTROL_MAPPINGS : mitigated_by
    CONTROL_INSTANCES ||--o{ RISK_CONTROL_MAPPINGS : mitigates

    TENANTS ||--o{ EVIDENCE : stores
    TENANTS ||--o{ AI_RUNS : requests
    AI_RUNS ||--o{ AI_RECOMMENDATIONS : generates
```

# 6. Database Naming Conventions

The following conventions should be used consistently.

- Table names: plural snake_case.
- Column names: snake_case.
- Primary keys: UUID.
- Foreign keys: `{entity}_id`.
- Timestamps: `created_at`, `updated_at`.
- Soft deletion: `deleted_at`, only where business requirements justify it.
- Tenant-scoped records: include `tenant_id`.
- Boolean columns: use `is_` or `has_` prefixes.
- Status columns: use controlled values or reference tables where appropriate.

Example:

```sql
CREATE TABLE risks (
    id UUID PRIMARY KEY,
    tenant_id UUID NOT NULL,
    risk_code VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    status VARCHAR(30) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
```

# 7. Core Database Entities

## 7.1 Tenant Management

### tenants

Represents each customer environment.

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| name | VARCHAR(255) | Tenant name |
| slug | VARCHAR(100) | Unique identifier |
| status | VARCHAR(30) | Active / Suspended |
| subscription_plan | VARCHAR(50) | Subscription plan |
| deployment_type | VARCHAR(20) | Cloud / On-Premise |
| settings | JSONB | Tenant configuration |
| created_at | TIMESTAMPTZ | Creation date |
| updated_at | TIMESTAMPTZ | Last update |

### organization_units

Represents the internal organizational hierarchy.

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| tenant_id | UUID | Tenant reference |
| parent_id | UUID | Parent organization unit |
| name | VARCHAR(255) | Unit name |
| code | VARCHAR(50) | Organizational code |
| unit_type | VARCHAR(50) | Company / Department / Division |
| manager_user_id | UUID | Responsible manager |
| is_active | BOOLEAN | Active status |

The parent_id column enables hierarchical structures.

# 8. Identity and Access Management

## 8.1 users

Stores user accounts.

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| name | VARCHAR(255) | Full name |
| email | VARCHAR(255) | Email address |
| password | VARCHAR(255) | Password hash |
| status | VARCHAR(30) | Account status |
| last_login_at | TIMESTAMPTZ | Last login |
| created_at | TIMESTAMPTZ | Creation date |

Email uniqueness should be enforced according to the selected identity model.

## 8.2 tenant_memberships

Connects users to tenants.

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| tenant_id | UUID | Tenant reference |
| user_id | UUID | User reference |
| status | VARCHAR(30) | Membership status |
| joined_at | TIMESTAMPTZ | Membership date |

Unique constraint:

`UNIQUE (tenant_id, user_id)`

## 8.3 roles

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| tenant_id | UUID | Tenant reference; nullable for system roles |
| name | VARCHAR(100) | Role name |
| description | TEXT | Role description |
| is_system | BOOLEAN | System-defined role |

## 8.4 permissions

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| code | VARCHAR(150) | Permission identifier |
| module | VARCHAR(100) | Business module |
| description | TEXT | Description |

## 8.5 role_permissions

| Column | Type |
|---|---|
| role_id | UUID |
| permission_id | UUID |

## 8.6 membership_roles

| Column | Type |
|---|---|
| membership_id | UUID |
| role_id | UUID |

This model allows a user to have different roles in different tenants.

# 9. Risk Management Module

## 9.1 risks

The central Risk Register.

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| tenant_id | UUID | Tenant reference |
| organization_unit_id | UUID | Responsible unit |
| risk_code | VARCHAR(50) | Unique risk identifier |
| title | VARCHAR(255) | Risk title |
| description | TEXT | Risk description |
| category_id | UUID | Risk category |
| risk_source | VARCHAR(100) | Risk source |
| owner_user_id | UUID | Risk owner |
| status | VARCHAR(30) | Current status |
| created_by | UUID | Creator |
| created_at | TIMESTAMPTZ | Creation date |
| updated_at | TIMESTAMPTZ | Update date |
| deleted_at | TIMESTAMPTZ | Optional soft deletion |

## 9.2 risk_categories

Supports configurable risk taxonomies.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| parent_id | UUID |
| name | VARCHAR(150) |
| description | TEXT |
| is_active | BOOLEAN |

Examples:

- Strategic Risk
- Operational Risk
- Financial Risk
- Legal Risk
- Compliance Risk
- Technology Risk
- Cybersecurity Risk
- Third-Party Risk
- Reputational Risk

The taxonomy must not be hardcoded.

## 9.3 risk_assessments

Stores individual risk assessments.

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| tenant_id | UUID | Tenant reference |
| risk_id | UUID | Risk reference |
| scoring_profile_id | UUID | Scoring model |
| assessment_type | VARCHAR(30) | Inherent / Residual |
| likelihood_score | NUMERIC(8,2) | Likelihood |
| impact_score | NUMERIC(8,2) | Impact |
| calculated_score | NUMERIC(12,2) | Calculated result |
| risk_level | VARCHAR(30) | Low / Medium / High / Critical |
| assessment_date | DATE | Assessment date |
| assessed_by | UUID | Assessor |
| methodology_snapshot | JSONB | Model snapshot |
| notes | TEXT | Assessment notes |
| created_at | TIMESTAMPTZ | Creation date |

Important:

Every assessment must preserve the scoring methodology used at the time of assessment.

Changing the scoring model must not silently change historical assessment results.

## 9.4 risk_scoring_profiles

Defines configurable scoring methodologies.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| name | VARCHAR(150) |
| version | INTEGER |
| methodology | VARCHAR(50) |
| formula | JSONB |
| is_active | BOOLEAN |
| created_at | TIMESTAMPTZ |

## 9.5 risk_scoring_levels

Defines risk rating thresholds.

| Column | Type |
|---|---|
| id | UUID |
| scoring_profile_id | UUID |
| level_name | VARCHAR(50) |
| minimum_score | NUMERIC(12,2) |
| maximum_score | NUMERIC(12,2) |
| priority | INTEGER |

This enables different scoring models for different organizations.

# 10. Risk Treatment Module

## 10.1 risk_treatment_plans

| Column | Type | Description |
|---|---|---|
| id | UUID | Primary key |
| tenant_id | UUID | Tenant reference |
| risk_id | UUID | Risk reference |
| treatment_strategy | VARCHAR(30) | Mitigate / Accept / Transfer / Avoid |
| description | TEXT | Treatment description |
| owner_user_id | UUID | Plan owner |
| status | VARCHAR(30) | Plan status |
| target_residual_score | NUMERIC(12,2) | Target score |
| planned_start_date | DATE | Start date |
| planned_end_date | DATE | Target completion |

## 10.2 treatment_actions

Individual actions within a treatment plan.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| treatment_plan_id | UUID |
| title | VARCHAR(255) |
| description | TEXT |
| assigned_to | UUID |
| priority | VARCHAR(20) |
| status | VARCHAR(30) |
| due_date | DATE |
| completed_at | TIMESTAMPTZ |
| completion_notes | TEXT |

# 11. Compliance Management

The compliance model must support different standards and regulatory frameworks without hardcoding their requirements.

Examples:

- ISO 27001
- ISO 31000
- ISO 22301
- NIST CSF
- COBIT
- PCI DSS
- GDPR
- Local regulatory frameworks

## 11.1 frameworks

| Column | Type |
|---|---|
| id | UUID |
| name | VARCHAR(255) |
| code | VARCHAR(100) |
| publisher | VARCHAR(255) |
| description | TEXT |
| framework_type | VARCHAR(50) |
| is_system | BOOLEAN |

System frameworks are shared catalogs. Tenant-created frameworks should be owned by their tenant.

## 11.2 framework_versions

| Column | Type |
|---|---|
| id | UUID |
| framework_id | UUID |
| version_number | VARCHAR(50) |
| publication_date | DATE |
| effective_date | DATE |
| status | VARCHAR(30) |

Framework versions must remain available for historical assessments.

## 11.3 framework_requirements

Stores individual requirements or clauses.

| Column | Type |
|---|---|
| id | UUID |
| framework_version_id | UUID |
| parent_id | UUID |
| requirement_code | VARCHAR(100) |
| title | VARCHAR(255) |
| description | TEXT |
| requirement_type | VARCHAR(50) |
| sort_order | INTEGER |

## 11.4 tenant_frameworks

Represents frameworks adopted by a tenant.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| framework_version_id | UUID |
| adoption_date | DATE |
| scope_description | TEXT |
| status | VARCHAR(30) |
| applicability_settings | JSONB |

## 11.5 compliance_assessments

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| tenant_framework_id | UUID |
| assessment_name | VARCHAR(255) |
| assessment_date | DATE |
| status | VARCHAR(30) |
| assessed_by | UUID |
| notes | TEXT |

## 11.6 compliance_requirement_assessments

Stores the tenant's assessment of individual requirements.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| compliance_assessment_id | UUID |
| framework_requirement_id | UUID |
| implementation_status | VARCHAR(30) |
| maturity_level | VARCHAR(30) |
| gap_description | TEXT |
| owner_user_id | UUID |
| assessed_at | TIMESTAMPTZ |

Suggested implementation statuses:

- Not Assessed
- Not Applicable
- Not Implemented
- Partially Implemented
- Implemented
- Needs Improvement

# 12. Control Management

## 12.1 control_library

A reusable control catalog.

| Column | Type |
|---|---|
| id | UUID |
| code | VARCHAR(100) |
| title | VARCHAR(255) |
| description | TEXT |
| control_type | VARCHAR(50) |
| control_nature | VARCHAR(30) |
| is_system | BOOLEAN |

Examples:

- Access Control
- Backup Management
- Change Management
- Incident Management
- Security Awareness
- Business Continuity

## 12.2 control_instances

Represents controls implemented by a tenant.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| control_library_id | UUID |
| organization_unit_id | UUID |
| control_code | VARCHAR(100) |
| title | VARCHAR(255) |
| description | TEXT |
| owner_user_id | UUID |
| implementation_status | VARCHAR(30) |
| design_effectiveness | VARCHAR(30) |
| operating_effectiveness | VARCHAR(30) |
| review_date | DATE |

## 12.3 requirement_control_mappings

Maps compliance requirements to controls.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| framework_requirement_id | UUID |
| control_instance_id | UUID |
| mapping_type | VARCHAR(30) |
| notes | TEXT |

## 12.4 risk_control_mappings

Maps controls to risks.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| risk_id | UUID |
| control_instance_id | UUID |
| relationship_type | VARCHAR(30) |
| effectiveness_notes | TEXT |

These mappings enable the system to identify:

- Risks without controls
- Requirements without supporting controls
- Controls that address multiple risks
- Opportunities to reuse existing controls

# 13. Evidence and Document Management

## 13.1 evidence

Stores evidence metadata, not necessarily the actual file content.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| title | VARCHAR(255) |
| description | TEXT |
| file_name | VARCHAR(255) |
| storage_provider | VARCHAR(50) |
| storage_path | TEXT |
| mime_type | VARCHAR(100) |
| file_size | BIGINT |
| checksum | VARCHAR(128) |
| uploaded_by | UUID |
| uploaded_at | TIMESTAMPTZ |
| retention_until | DATE |

Actual files should be stored in S3 or MinIO, with tenant-aware storage isolation.

## 13.2 evidence_links

Connects evidence to business records.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| evidence_id | UUID |
| entity_type | VARCHAR(100) |
| entity_id | UUID |
| relationship_type | VARCHAR(50) |

Examples:

- Risk assessment evidence
- Compliance evidence
- Control testing evidence
- Audit finding evidence

The application must validate entity types and ownership. Generic entity references do not provide database-level foreign-key enforcement.

# 14. AI Intelligence Layer

AI outputs must be stored with sufficient information for traceability, evaluation and human review.

## 14.1 ai_runs

Represents each AI execution.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| requested_by | UUID |
| run_type | VARCHAR(100) |
| provider | VARCHAR(100) |
| model_name | VARCHAR(150) |
| model_version | VARCHAR(100) |
| prompt_version | VARCHAR(100) |
| input_reference | JSONB |
| status | VARCHAR(30) |
| started_at | TIMESTAMPTZ |
| completed_at | TIMESTAMPTZ |
| error_message | TEXT |

## 14.2 ai_recommendations

Stores AI-generated recommendations.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| ai_run_id | UUID |
| recommendation_type | VARCHAR(100) |
| entity_type | VARCHAR(100) |
| entity_id | UUID |
| recommendation | JSONB |
| confidence_score | NUMERIC(5,4) |
| explanation | TEXT |
| review_status | VARCHAR(30) |
| reviewed_by | UUID |
| reviewed_at | TIMESTAMPTZ |
| review_comment | TEXT |

## 14.3 ai_sources

Stores source references supporting AI results.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| ai_recommendation_id | UUID |
| source_type | VARCHAR(50) |
| source_reference | JSONB |
| excerpt | TEXT |
| relevance_score | NUMERIC(5,4) |

AI recommendations must never automatically:

- Approve a risk assessment
- Change an approved risk level
- Close a treatment action
- Approve compliance status
- Replace a responsible human decision

Human approval and rejection must be recorded.

# 15. Audit Management (Future Phase)

The following entities support future audit capabilities.

## 15.1 audit_engagements

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| audit_code | VARCHAR(50) |
| title | VARCHAR(255) |
| audit_type | VARCHAR(50) |
| scope | TEXT |
| lead_auditor_id | UUID |
| start_date | DATE |
| end_date | DATE |
| status | VARCHAR(30) |

## 15.2 audit_findings

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| audit_engagement_id | UUID |
| finding_code | VARCHAR(50) |
| title | VARCHAR(255) |
| description | TEXT |
| severity | VARCHAR(30) |
| root_cause | TEXT |
| recommendation | TEXT |
| owner_user_id | UUID |
| status | VARCHAR(30) |

## 15.3 audit_followups

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| audit_finding_id | UUID |
| action_description | TEXT |
| assigned_to | UUID |
| due_date | DATE |
| status | VARCHAR(30) |
| verified_at | TIMESTAMPTZ |

# 16. Workflow and Approval Management (Future Phase)

A configurable workflow engine can be introduced as the platform expands.

Suggested entities:

- workflow_definitions
- workflow_versions
- workflow_instances
- workflow_steps
- approval_requests
- approval_decisions

For the MVP, basic approval status fields and recorded human decisions are sufficient.

# 17. Audit Trail and Activity Logging

## 17.1 activity_logs

Records important user and system activities.

| Column | Type |
|---|---|
| id | UUID |
| tenant_id | UUID |
| actor_user_id | UUID |
| action | VARCHAR(100) |
| entity_type | VARCHAR(100) |
| entity_id | UUID |
| old_values | JSONB |
| new_values | JSONB |
| ip_address | INET |
| user_agent | TEXT |
| occurred_at | TIMESTAMPTZ |

Important requirements:

- Activity logs should be append-only.
- Normal application users must not be able to modify historical records.
- Sensitive information must be excluded or masked.
- Retention policies must be configurable.
- Security-relevant events must be logged separately where necessary.

# 18. Multi-Tenancy and Data Isolation

The platform supports two deployment models.

## 18.1 Cloud Deployment

Recommended initial model:

**Shared PostgreSQL database with tenant_id isolation.**

Every tenant-scoped record must contain tenant_id.

Isolation must be enforced at multiple levels:

1. Laravel application authorization.
2. Tenant-aware repository and query layers.
3. PostgreSQL Row-Level Security (RLS).
4. Tenant-aware file storage.
5. Tenant-aware cache keys and background jobs.

Example RLS policy:

```sql
ALTER TABLE risks ENABLE ROW LEVEL SECURITY;

CREATE POLICY tenant_isolation_policy
ON risks
USING (
    tenant_id = current_setting('app.tenant_id', true)::uuid
)
WITH CHECK (
    tenant_id = current_setting('app.tenant_id', true)::uuid
);
```

The application must establish tenant context securely for each database transaction.

The runtime database role must not have privileges that bypass RLS. Table ownership, superuser access and `BYPASSRLS` must be handled carefully. Consider `FORCE ROW LEVEL SECURITY` where appropriate.

## 18.2 On-Premise Deployment

Recommended model:

- Dedicated application deployment.
- Dedicated PostgreSQL database.
- Independent storage.
- Optional local AI models.
- Optional internal identity provider.
- Independent backup and recovery configuration.

# 19. Indexing Strategy

Indexes should be designed around common business queries.

Recommended initial indexes:

```sql
CREATE INDEX idx_risks_tenant
ON risks (tenant_id);

CREATE INDEX idx_risks_tenant_status
ON risks (tenant_id, status);

CREATE INDEX idx_risks_tenant_owner
ON risks (tenant_id, owner_user_id);

CREATE INDEX idx_risk_assessments_risk
ON risk_assessments (tenant_id, risk_id);

CREATE INDEX idx_treatment_actions_due
ON treatment_actions (tenant_id, due_date, status);

CREATE INDEX idx_controls_tenant_status
ON control_instances (tenant_id, implementation_status);

CREATE INDEX idx_activity_logs_entity
ON activity_logs (tenant_id, entity_type, entity_id);

CREATE INDEX idx_ai_runs_tenant_date
ON ai_runs (tenant_id, started_at);
```

Additional indexes should be added based on actual query patterns and performance testing.

For tenant-scoped unique identifiers, use composite constraints such as:

`UNIQUE (tenant_id, risk_code)`

# 20. Data Integrity and Constraints

The following rules are mandatory:

- Every tenant-scoped foreign-key relationship must prevent cross-tenant references.
- Risk codes must be unique within a tenant.
- Assessment scores must be validated against the applicable scoring profile.
- Treatment actions must belong to a valid treatment plan.
- Framework requirements must belong to a valid framework version.
- AI recommendations must reference valid AI runs.
- Evidence access must be checked against tenant ownership.
- Important business records must preserve historical references.

For stronger tenant integrity, use composite foreign keys where appropriate.

Example:

```sql
ALTER TABLE risks
ADD CONSTRAINT uq_risks_tenant_id
UNIQUE (tenant_id, id);

ALTER TABLE risk_assessments
ADD CONSTRAINT fk_assessment_risk_tenant
FOREIGN KEY (tenant_id, risk_id)
REFERENCES risks (tenant_id, id);
```

# 21. Data Types and Implementation Notes

- Use UUID for primary keys and external identifiers.
- Use TIMESTAMPTZ for timestamps.
- Use DATE for business dates.
- Use NUMERIC rather than floating-point types for risk scores where reproducibility matters.
- Use JSONB for flexible configuration and snapshots, not as a substitute for relational modeling.
- Use CHECK constraints for simple controlled values.
- Use reference tables or controlled application enums for more complex business classifications.
- Avoid cascading deletes on important business records.
- Use explicit archival and retention policies.

# 22. MVP Database Scope

The initial database implementation should focus on the following tables.

| Module | Core Tables | Priority |
|---|---|---|
| Tenant | tenants, organization_units | MVP |
| Identity | users, tenant_memberships | MVP |
| Access Control | roles, permissions, role_permissions, membership_roles | MVP |
| Risk | risks, risk_categories | MVP |
| Assessment | risk_assessments, risk_scoring_profiles, risk_scoring_levels | MVP |
| Treatment | risk_treatment_plans, treatment_actions | MVP |
| Compliance | frameworks, framework_versions, framework_requirements, tenant_frameworks, compliance_assessments, compliance_requirement_assessments | Basic MVP |
| Controls | control_library, control_instances, requirement_control_mappings, risk_control_mappings | Basic MVP |
| Evidence | evidence, evidence_links | Basic MVP |
| AI | ai_runs, ai_recommendations, ai_sources | Basic MVP |
| Audit Trail | activity_logs | MVP |
| Audit Management | audit_engagements, audit_findings, audit_followups | Later |
| Workflow | workflow_definitions, workflow_instances, approval_requests | Later |

# 23. Migration and Seeding Strategy

Database changes must be managed through version-controlled Laravel migrations.

Recommended sequence:

1. Tenant and organization tables.
2. User and access-control tables.
3. Risk taxonomy and risk register.
4. Risk scoring configuration.
5. Risk assessments.
6. Risk treatment.
7. Framework and compliance tables.
8. Control management.
9. Evidence management.
10. AI integration tables.
11. Activity logging.

Seed data should include:

- Default system roles.
- Default permissions.
- Initial risk categories.
- Example risk scoring profile.
- Example risk levels.
- Sample control library.
- Selected framework catalog entries, subject to licensing and content-use rights.

System seed data must be separated from tenant-specific seed data.

# 24. Backup, Recovery and Retention

The production database must support:

- Automated daily backups.
- Point-in-time recovery where supported.
- Encrypted backup storage.
- Regular restore testing.
- Backup retention policies.
- Separate backup credentials.
- Documented recovery procedures.

For enterprise deployments, define Recovery Point Objective (RPO) and Recovery Time Objective (RTO) according to the customer's requirements.

# 25. Future Database Enhancements

The following capabilities can be introduced in later versions:

- Advanced audit management.
- Business continuity management.
- Third-party risk management.
- Operational resilience.
- ESG risk management.
- Advanced workflow and approval engine.
- Risk appetite and Key Risk Indicators (KRIs).
- Advanced control testing.
- AI knowledge base and vector search.
- Regulatory change management.
- Enterprise data warehouse and analytics.

# 26. Architecture Decisions Requiring Confirmation

The following decisions should be finalized before production implementation:

| Decision | Initial Recommendation | Status |
|---|---|---|
| Primary key | UUID | Proposed |
| Multi-tenancy | Shared DB + tenant_id + RLS | Proposed |
| Database | PostgreSQL | Selected |
| Vector search | pgvector | Proposed |
| File storage | S3 / MinIO | Proposed |
| ORM | Laravel Eloquent | Selected |
| Migration tool | Laravel Migrations | Selected |
| Audit logging | Append-only activity logs | Proposed |
| Framework catalogs | Versioned and data-driven | Proposed |
| AI data access | Laravel API only | Selected |

# 27. Conclusion

This database design establishes the foundation for a modular, scalable and configurable ERM/GRC platform.

The proposed structure supports the initial MVP while preserving the ability to expand into a comprehensive enterprise risk, compliance, control and audit management solution.

The next implementation stage should translate this logical model into:

1. PostgreSQL physical schema.
2. Laravel database migrations.
3. Entity Relationship Diagram (ERD).
4. Eloquent models and relationships.
5. Database seeders.
6. Tenant isolation and security tests.
