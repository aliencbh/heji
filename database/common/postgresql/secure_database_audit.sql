-- Run as a database administrator after migrations, inside a transaction.
SET LOCAL search_path TO pg_catalog, pg_temp;
SET LOCAL lock_timeout TO '5s';
SELECT pg_advisory_xact_lock(hashtext('heji:audit:secure'));

DO $audit_permissions$
DECLARE
    runtime_role name := current_database();
    writer_role text := runtime_role || '_audit_writer';
    writer_comment text := 'Heji database audit writer for ' || runtime_role;
    audit_table regclass := 'public.heji_database_audit'::regclass;
    capture_function regprocedure := 'heji_audit.capture_row()'::regprocedure;
    capture_owner oid;
    writer_oid oid;
BEGIN
    IF has_any_column_privilege(runtime_role, audit_table, 'INSERT') THEN
        RAISE SQLSTATE 'HA002' USING MESSAGE = 'The application role can insert into the audit table directly';
    END IF;

    SELECT proowner INTO STRICT capture_owner FROM pg_proc WHERE oid = capture_function;
    SELECT oid INTO writer_oid FROM pg_roles WHERE rolname = writer_role;

    IF writer_oid IS NULL THEN
        EXECUTE format('CREATE ROLE %I NOLOGIN NOINHERIT', writer_role);
        SELECT oid INTO STRICT writer_oid FROM pg_roles WHERE rolname = writer_role;
    ELSIF writer_oid <> capture_owner
        AND shobj_description(writer_oid, 'pg_authid') IS DISTINCT FROM writer_comment THEN
        RAISE SQLSTATE 'HA001' USING MESSAGE = 'The audit writer role is already in use';
    END IF;

    IF EXISTS (
        SELECT 1 FROM pg_roles WHERE oid = writer_oid
            AND (rolcanlogin OR rolsuper OR rolinherit OR rolcreaterole OR rolcreatedb OR rolreplication OR rolbypassrls)
    ) OR EXISTS (
        SELECT 1 FROM pg_auth_members WHERE member = writer_oid OR roleid = writer_oid
    ) THEN
        RAISE SQLSTATE 'HA001' USING MESSAGE = 'The audit writer role has unsafe privileges';
    END IF;

    EXECUTE format('COMMENT ON ROLE %I IS %L', writer_role, writer_comment);
    EXECUTE format('GRANT USAGE ON SCHEMA public TO %I', writer_role);
    EXECUTE format(
        'GRANT INSERT (source_table, operation, actor_id, record_key, before_data, after_data)
         ON public.heji_database_audit TO %I', writer_role
    );

    EXECUTE format('ALTER FUNCTION heji_audit.capture_row() OWNER TO %I', writer_role);
    ALTER FUNCTION heji_audit.capture_row() SECURITY DEFINER SET search_path TO pg_catalog, pg_temp;
    REVOKE ALL ON FUNCTION heji_audit.capture_row() FROM PUBLIC;
    EXECUTE format('REVOKE ALL ON FUNCTION heji_audit.capture_row() FROM %I', runtime_role);

    IF has_function_privilege(runtime_role, capture_function, 'EXECUTE') THEN
        RAISE SQLSTATE 'HA002' USING MESSAGE = 'The application role inherits execute permission on the audit trigger';
    END IF;
END;
$audit_permissions$;
