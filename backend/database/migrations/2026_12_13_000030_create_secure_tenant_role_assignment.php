
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

CREATE FUNCTION public.aprm_assign_tenant_role(
    p_tenant_id uuid,
    p_actor_membership_id uuid,
    p_target_membership_id uuid,
    p_target_role_code text
)
RETURNS jsonb
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = pg_catalog, public
AS $function$
DECLARE
    v_context_user_id uuid;
    v_context_tenant_id uuid;

    v_actor_membership public.tenant_user_memberships%ROWTYPE;
    v_target_membership public.tenant_user_memberships%ROWTYPE;

    v_actor_role_id uuid;
    v_target_role_id uuid;

    v_previous_role_code text;
    v_new_role_code text;

    v_target_has_user_manage boolean;
    v_another_admin_exists boolean;
BEGIN
    /*
     * 1. Validate arguments.
     */

    IF p_tenant_id IS NULL
       OR p_actor_membership_id IS NULL
       OR p_target_membership_id IS NULL
       OR p_target_role_code IS NULL
    THEN
        RAISE EXCEPTION 'Invalid role assignment arguments.'
            USING ERRCODE = '22023';
    END IF;

    IF p_target_role_code !~ '^[A-Z][A-Z0-9_]{1,49}$' THEN
        RAISE EXCEPTION 'Invalid target role code.'
            USING ERRCODE = '22023';
    END IF;

    IF p_target_role_code = 'OWNER' THEN
        RAISE EXCEPTION 'OWNER role cannot be assigned.'
            USING ERRCODE = '42501';
    END IF;

    /*
     * 2. Validate signed tenant context.
     *
     * The context function validates signature,
     * transaction binding and expiry.
     */

    IF NOT public.aprm_is_valid_tenant_context() THEN
        RAISE EXCEPTION 'Invalid tenant context.'
            USING ERRCODE = '42501';
    END IF;

    v_context_user_id :=
        NULLIF(
            pg_catalog.current_setting('app.user_id', true),
            ''
        )::uuid;

    v_context_tenant_id :=
        NULLIF(
            pg_catalog.current_setting('app.tenant_id', true),
            ''
        )::uuid;

    IF v_context_user_id IS NULL
       OR v_context_tenant_id IS NULL
       OR v_context_tenant_id <> p_tenant_id
    THEN
        RAISE EXCEPTION 'Tenant context mismatch.'
            USING ERRCODE = '42501';
    END IF;

    /*
     * 3. Serialize RBAC changes within this tenant.
     *
     * Must match GrantRolePermissions,
     * RevokeRolePermissions and AssignTenantRole.
     */

    PERFORM pg_catalog.pg_advisory_xact_lock(
        pg_catalog.hashtextextended(p_tenant_id::text, 0)
    );

    /*
     * 4. Lock and validate actor membership.
     */

    SELECT *
    INTO v_actor_membership
    FROM public.tenant_user_memberships
    WHERE tenant_id = p_tenant_id
      AND id = p_actor_membership_id
      AND user_id = v_context_user_id
      AND status = 'ACTIVE'
      AND (
          expires_at IS NULL
          OR expires_at > CURRENT_TIMESTAMP
      )
    FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Active actor membership not found.'
            USING ERRCODE = '42501';
    END IF;

    /*
     * 5. Validate actor account.
     */

    IF NOT EXISTS (
        SELECT 1
        FROM public.users
        WHERE id = v_actor_membership.user_id
          AND is_active = TRUE
    ) THEN
        RAISE EXCEPTION 'Actor account is inactive.'
            USING ERRCODE = '42501';
    END IF;

    /*
     * 6. Resolve and lock actor role.
     */

    SELECT id
    INTO v_actor_role_id
    FROM public.tenant_roles
    WHERE tenant_id = p_tenant_id
      AND role_code = v_actor_membership.role_code
      AND is_active = TRUE
    FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Active actor role not found.'
            USING ERRCODE = '42501';
    END IF;

    /*
     * 7. Require user.manage.
     */

    IF NOT EXISTS (
        SELECT 1
        FROM public.role_permissions rp
        JOIN public.permissions p
          ON p.id = rp.permission_id
        WHERE rp.tenant_id = p_tenant_id
          AND rp.role_id = v_actor_role_id
          AND p.code = 'user.manage'
    ) THEN
        RAISE EXCEPTION 'User management permission required.'
            USING ERRCODE = '42501';
    END IF;

    /*
     * 8. Lock and validate target membership.
     */

    SELECT *
    INTO v_target_membership
    FROM public.tenant_user_memberships
    WHERE tenant_id = p_tenant_id
      AND id = p_target_membership_id
      AND status = 'ACTIVE'
      AND (
          expires_at IS NULL
          OR expires_at > CURRENT_TIMESTAMP
      )
    FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Active target membership not found.'
            USING ERRCODE = 'P0002';
    END IF;

    /*
     * 9. Prevent self-role changes.
     */

    IF v_target_membership.id = v_actor_membership.id THEN
        RAISE EXCEPTION 'Self role modification is forbidden.'
            USING ERRCODE = '42501';
    END IF;

    /*
     * 10. Validate target account.
     */

    IF NOT EXISTS (
        SELECT 1
        FROM public.users
        WHERE id = v_target_membership.user_id
          AND is_active = TRUE
    ) THEN
        RAISE EXCEPTION 'Target account is inactive.'
            USING ERRCODE = '23514';
    END IF;

    /*
     * 11. Resolve and lock target role.
     */

    SELECT id, role_code
    INTO v_target_role_id, v_new_role_code
    FROM public.tenant_roles
    WHERE tenant_id = p_tenant_id
      AND role_code = p_target_role_code
      AND is_active = TRUE
    FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Target role not found.'
            USING ERRCODE = 'P0002';
    END IF;

    /*
     * 12. Prevent privilege escalation.
     *
     * Target role must not contain permissions
     * that the actor role does not possess.
     */

    IF EXISTS (
        SELECT 1
        FROM public.role_permissions target_rp
        JOIN public.permissions target_p
          ON target_p.id = target_rp.permission_id
        WHERE target_rp.tenant_id = p_tenant_id
          AND target_rp.role_id = v_target_role_id
          AND NOT EXISTS (
              SELECT 1
              FROM public.role_permissions actor_rp
              JOIN public.permissions actor_p
                ON actor_p.id = actor_rp.permission_id
              WHERE actor_rp.tenant_id = p_tenant_id
                AND actor_rp.role_id = v_actor_role_id
                AND actor_p.code = target_p.code
          )
    ) THEN
        RAISE EXCEPTION 'Target role exceeds actor permissions.'
            USING ERRCODE = '42501';
    END IF;

    /*
     * 13. Protect the last active user.manage administrator.
     */

    v_target_has_user_manage := EXISTS (
        SELECT 1
        FROM public.tenant_roles tr
        JOIN public.role_permissions rp
          ON rp.tenant_id = tr.tenant_id
         AND rp.role_id = tr.id
        JOIN public.permissions p
          ON p.id = rp.permission_id
        WHERE tr.tenant_id = p_tenant_id
          AND tr.role_code = v_target_membership.role_code
          AND tr.is_active = TRUE
          AND p.code = 'user.manage'
    );

    IF v_target_has_user_manage
       AND NOT EXISTS (
           SELECT 1
           FROM public.tenant_roles tr
           JOIN public.role_permissions rp
             ON rp.tenant_id = tr.tenant_id
            AND rp.role_id = tr.id
           JOIN public.permissions p
             ON p.id = rp.permission_id
           WHERE tr.tenant_id = p_tenant_id
             AND tr.role_code = v_new_role_code
             AND tr.is_active = TRUE
             AND p.code = 'user.manage'
       )
    THEN
        SELECT EXISTS (
            SELECT 1
            FROM public.tenant_user_memberships m
            JOIN public.tenant_roles tr
              ON tr.tenant_id = m.tenant_id
             AND tr.role_code = m.role_code
            JOIN public.role_permissions rp
              ON rp.tenant_id = tr.tenant_id
             AND rp.role_id = tr.id
            JOIN public.permissions p
              ON p.id = rp.permission_id
            JOIN public.users u
              ON u.id = m.user_id
            WHERE m.tenant_id = p_tenant_id
              AND m.id <> p_target_membership_id
              AND m.status = 'ACTIVE'
              AND (
                  m.expires_at IS NULL
                  OR m.expires_at > CURRENT_TIMESTAMP
              )
              AND u.is_active = TRUE
              AND tr.is_active = TRUE
              AND p.code = 'user.manage'
        )
        INTO v_another_admin_exists;

        IF NOT v_another_admin_exists THEN
            RAISE EXCEPTION
                'Cannot remove the last active user management administrator.'
                USING ERRCODE = '23514';
        END IF;
    END IF;

    /*
     * 14. Update membership role.
     *
     * This update is executed by the SECURITY DEFINER owner.
     */

    v_previous_role_code := v_target_membership.role_code;

    UPDATE public.tenant_user_memberships
    SET role_code = v_new_role_code,
        updated_at = CURRENT_TIMESTAMP
    WHERE tenant_id = p_tenant_id
      AND id = p_target_membership_id;

    /*
     * 15. Return operation result.
     */

    RETURN pg_catalog.jsonb_build_object(
        'membership_id', p_target_membership_id,
        'user_id', v_target_membership.user_id,
        'previous_role_code', v_previous_role_code,
        'new_role_code', v_new_role_code
    );
END;
$function$;

ALTER FUNCTION public.aprm_assign_tenant_role(
    uuid,
    uuid,
    uuid,
    text
) OWNER TO aprm_rls_validator;

REVOKE ALL ON FUNCTION public.aprm_assign_tenant_role(
    uuid,
    uuid,
    uuid,
    text
) FROM PUBLIC;

GRANT EXECUTE ON FUNCTION public.aprm_assign_tenant_role(
    uuid,
    uuid,
    uuid,
    text
) TO risk_raymand;

SQL
        );
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

REVOKE ALL ON FUNCTION public.aprm_assign_tenant_role(
    uuid,
    uuid,
    uuid,
    text
) FROM PUBLIC;

REVOKE ALL ON FUNCTION public.aprm_assign_tenant_role(
    uuid,
    uuid,
    uuid,
    text
) FROM risk_raymand;

DROP FUNCTION public.aprm_assign_tenant_role(
    uuid,
    uuid,
    uuid,
    text
);

SQL
        );
    }
};
