
-- Remove public access to tenant context validation.
REVOKE ALL
ON FUNCTION public.aprm_is_valid_tenant_context()
FROM PUBLIC;

-- Application role needs to validate its own tenant context.
GRANT EXECUTE
ON FUNCTION public.aprm_is_valid_tenant_context()
TO risk_raymand;


-- Remove public access to secure role assignment.
REVOKE ALL
ON FUNCTION public.aprm_assign_tenant_role(
    uuid,
    uuid,
    uuid,
    text
)
FROM PUBLIC;

-- Only the application database role can invoke this function.
GRANT EXECUTE
ON FUNCTION public.aprm_assign_tenant_role(
    uuid,
    uuid,
    uuid,
    text
)
TO risk_raymand;


-- Minimum privileges for the SECURITY DEFINER owner.
GRANT SELECT
ON TABLE
    public.users,
    public.tenant_user_memberships,
    public.tenant_roles,
    public.role_permissions,
    public.permissions
TO aprm_rls_validator;

-- The validator may update only role assignment fields.
GRANT UPDATE (
    role_code,
    updated_at
)
ON TABLE public.tenant_user_memberships
TO aprm_rls_validator;
