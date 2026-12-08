
# Tenant Isolation Security Test Plan

## 1. Document Information

| Attribute | Value |
|---|---|
| Document | Tenant Isolation Security Test Plan |
| Product | AI-Powered Risk Management System |
| Security Mechanism | PostgreSQL Row-Level Security |
| Application | Laravel |
| Database | PostgreSQL |
| Status | Draft |
| Version | 1.0 |

---

## 2. Objectives

The purpose of this test plan is to verify that:

1. Each tenant can access only its own data.
2. Users can access only tenants where they have active memberships.
3. PostgreSQL RLS policies enforce tenant isolation.
4. Application-level authorization and database-level isolation work together.
5. Tenant context does not leak between requests or database transactions.
6. Unauthorized cross-tenant operations are rejected.

---

## 3. Test Environment

The tests must run against PostgreSQL.

SQLite is not an acceptable substitute for RLS integration tests.

Required components:

- PostgreSQL database
- Laravel application
- Tenant management module
- Tenant membership module
- SetTenantContext middleware
- ResolveTenant middleware
- PostgreSQL RLS policies
- Dedicated test database role

The database role used by the application must not have:

- SUPERUSER privilege
- BYPASSRLS privilege
- Unrestricted table ownership privileges

---

## 4. Test Actors

| Actor | Description |
|---|---|
| User A | Active member of Tenant A |
| User B | Active member of Tenant B |
| User AB | Active member of both tenants |
| User C | Has no active tenant membership |
| User D | Has a suspended membership |

Test tenants:

- Tenant A
- Tenant B

---

## 5. Authentication and Membership Tests

### TMI-001: Active Membership

Given:
- User A has an ACTIVE membership in Tenant A.

When:
- User A requests access to Tenant A.

Expected:
- Access is granted.

### TMI-002: Missing Membership

Given:
- User A has no membership in Tenant B.

When:
- User A requests access to Tenant B.

Expected:
- Access is denied.

### TMI-003: Suspended Membership

Given:
- User D has a SUSPENDED membership in Tenant A.

When:
- User D requests access to Tenant A.

Expected:
- Access is denied.

### TMI-004: Expired Membership

Given:
- User A has an expired membership in Tenant A.

When:
- User A requests access to Tenant A.

Expected:
- Access is denied.

### TMI-005: Membership Revocation

Given:
- User A has an active membership in Tenant A.

When:
- The membership is revoked.

Expected:
- Subsequent requests are denied.

---

## 6. Row-Level Security Tests

### RLS-001: Own Tenant Data Access

Given:
- User A is authenticated.
- Tenant A is active.

When:
- User A queries tenant-scoped records.

Expected:
- Only Tenant A records are returned.

### RLS-002: Cross-Tenant Read Protection

Given:
- User A belongs to Tenant A.
- Tenant B contains records.

When:
- User A queries records belonging to Tenant B.

Expected:
- No Tenant B records are returned.

### RLS-003: Cross-Tenant Insert Protection

Given:
- User A has Tenant A context.

When:
- User A attempts to insert a record with Tenant B ID.

Expected:
- PostgreSQL rejects the operation.

### RLS-004: Cross-Tenant Update Protection

Given:
- User A has Tenant A context.

When:
- User A attempts to update a Tenant B record.

Expected:
- The record remains unchanged.

### RLS-005: Cross-Tenant Delete Protection

Given:
- User A has Tenant A context.

When:
- User A attempts to delete a Tenant B record.

Expected:
- The record remains unchanged.

### RLS-006: Missing Tenant Context

Given:
- No tenant context is configured.

When:
- The application queries tenant-scoped records.

Expected:
- No tenant records are accessible.

### RLS-007: Membership Bootstrap

Given:
- User A is authenticated.
- No tenant context is configured.
- User A has memberships in Tenant A.

When:
- User A queries tenant_user_memberships.

Expected:
- Only User A's membership records are returned.

### RLS-008: Membership Data Protection

Given:
- User A is authenticated.

When:
- User A attempts to read another user's membership records.

Expected:
- No other user's membership records are returned.

### RLS-009: Membership Write Restriction

Given:
- User A is authenticated.

When:
- User A attempts to insert, update, or delete membership records without an authorized management policy.

Expected:
- PostgreSQL rejects the operation.

---

## 7. Tenant Context Tests

### CTX-001: Context Initialization

Verify that:

- app.user_id is initialized correctly.
- app.tenant_id is initialized correctly.
- Both values are transaction-local.

### CTX-002: Context Isolation

Given:
- A transaction uses Tenant A context.

When:
- The transaction ends.

Expected:
- Tenant A context is not retained by the next transaction.

### CTX-003: Tenant Switching

Given:
- User AB has active memberships in Tenant A and Tenant B.

When:
- User AB switches from Tenant A to Tenant B.

Expected:
- The next transaction can access Tenant B only.

### CTX-004: Invalid Tenant ID

When:
- An invalid tenant identifier is submitted.

Expected:
- The request is rejected before database access.

### CTX-005: Membership Revocation Race

Given:
- A membership is revoked between initial tenant resolution and final tenant context validation.

When:
- The request proceeds to SetTenantContext.

Expected:
- The second membership validation rejects the request.

---

## 8. Database Role Security Tests

### DBR-001: Application Role Privileges

Verify that the application database role:

- Is not SUPERUSER.
- Does not have BYPASSRLS.
- Does not own tenant-scoped tables.

### DBR-002: RLS Enabled

Verify that all tenant-scoped tables have:

- relrowsecurity = true
- relforcerowsecurity = true

### DBR-003: Policy Coverage

Verify that every tenant-scoped table has the expected RLS policy.

### DBR-004: Unrestricted Role Protection

Verify that application requests cannot bypass RLS using database role changes or privileged SQL operations.

---

## 9. Test Execution Requirements

- Run tests against a dedicated PostgreSQL test database.
- Use the actual application database role.
- Do not use database superuser for RLS assertions.
- Use separate transactions for tenant context tests.
- Create isolated test fixtures.
- Clean up test data after execution.
- Test both successful and rejected operations.
- Include regression tests after every security-related migration.

---

## 10. Acceptance Criteria

The tenant isolation implementation is accepted only when:

1. All critical RLS tests pass.
2. Cross-tenant reads are prevented.
3. Cross-tenant writes are rejected.
4. Membership bootstrap works without tenant context.
5. Suspended and revoked memberships cannot access tenants.
6. Tenant context is transaction-local.
7. Application database role cannot bypass RLS.
8. All tenant-scoped tables are covered by RLS.
9. Automated regression tests are available.

---

## 11. Test Deliverables

| Deliverable | Path |
|---|---|
| Test Plan | docs/security/TENANT_ISOLATION_TEST_PLAN.md |
| Laravel Feature Tests | backend/tests/Feature/Security/TenantIsolationTest.php |
| Database Security Tests | backend/tests/Feature/Security/PostgreSQLRlsTest.php |
| Test Fixtures | backend/tests/Fixtures/TenantIsolation/ |
| Test Execution Report | docs/security/TENANT_ISOLATION_TEST_REPORT.md |
