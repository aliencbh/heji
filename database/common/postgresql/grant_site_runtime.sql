-- Run after the selected site's migrations in the administrator transaction.
SET LOCAL search_path TO pg_catalog, pg_temp;

DO $site_permissions$
DECLARE
    runtime_role name := current_database();
    runtime_oid oid;
    table_name name;
    table_permissions text;
    site_table regclass;
    table_sequence regclass;
    audit_partition regclass;
BEGIN
    SELECT oid INTO runtime_oid
    FROM pg_roles
    WHERE rolname = runtime_role
        AND NOT (rolsuper OR rolcreaterole OR rolcreatedb OR rolreplication OR rolbypassrls);

    IF runtime_oid IS NULL OR pg_has_role(runtime_role, current_user, 'MEMBER') THEN
        RAISE SQLSTATE 'HD001' USING MESSAGE = 'Missing or elevated site runtime role';
    END IF;

    IF EXISTS (SELECT 1 FROM pg_database WHERE datname = runtime_role AND datdba = runtime_oid) THEN
        EXECUTE format('ALTER DATABASE %I OWNER TO %I', runtime_role, current_user);
    END IF;

    EXECUTE format('GRANT CONNECT ON DATABASE %I TO %I', runtime_role, runtime_role);
    EXECUTE format('REVOKE CREATE ON DATABASE %I FROM %I', runtime_role, runtime_role);

    IF EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'public' AND nspowner = runtime_oid) THEN
        EXECUTE format('ALTER SCHEMA public OWNER TO %I', current_user);
    END IF;

    IF EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'heji_audit' AND nspowner = runtime_oid) THEN
        EXECUTE format('ALTER SCHEMA heji_audit OWNER TO %I', current_user);
    END IF;

    EXECUTE format('REVOKE CREATE ON SCHEMA public FROM PUBLIC, %I', runtime_role);
    EXECUTE format('REVOKE ALL ON SCHEMA heji_audit FROM PUBLIC, %I', runtime_role);
    EXECUTE format('GRANT USAGE ON SCHEMA public, heji_audit TO %I', runtime_role);

    FOR table_name, table_permissions IN
        SELECT * FROM (VALUES
            ('users', 'SELECT, INSERT, UPDATE, DELETE'),
            ('passkeys', 'SELECT, INSERT, UPDATE, DELETE'),
            ('password_reset_tokens', 'SELECT, INSERT, DELETE'),
            ('sessions', 'SELECT, INSERT, UPDATE, DELETE'),
            ('cache', 'SELECT, INSERT, UPDATE, DELETE'),
            ('cache_locks', 'SELECT, INSERT, UPDATE, DELETE'),
            ('jobs', 'SELECT, INSERT, UPDATE, DELETE'),
            ('job_batches', 'SELECT, INSERT, UPDATE, DELETE'),
            ('failed_jobs', 'SELECT, INSERT, DELETE'),
            ('backend_categories', 'SELECT, INSERT, UPDATE, DELETE'),
            ('backend_roles', 'SELECT, INSERT, UPDATE, DELETE'),
            ('backend_error_logs', 'SELECT, INSERT, UPDATE, DELETE'),
            ('backend_test_logs', 'SELECT, INSERT, DELETE'),
            ('backend_database_backups', 'SELECT, INSERT, UPDATE, DELETE'),
            ('backend_backup_settings', 'SELECT, INSERT, UPDATE'),
            ('heji_database_audit', 'SELECT, DELETE'),
            ('heji_database_audit_purges', 'SELECT, INSERT, UPDATE'),
            ('migrations', 'SELECT')
        ) AS policy(relation, privileges)
    LOOP
        site_table := format('public.%I', table_name)::regclass;
        IF EXISTS (SELECT 1 FROM pg_class WHERE oid = site_table AND relowner = runtime_oid) THEN
            EXECUTE format('ALTER TABLE %s OWNER TO %I', site_table, current_user);
        END IF;

        EXECUTE format('REVOKE ALL ON TABLE %s FROM %I', site_table, runtime_role);
        EXECUTE format('GRANT %s ON TABLE %s TO %I', table_permissions, site_table, runtime_role);

        SELECT pg_get_serial_sequence(format('public.%I', table_name), 'id')::regclass
        INTO table_sequence
        FROM pg_attribute
        WHERE attrelid = site_table AND attname = 'id' AND NOT attisdropped;
        IF table_sequence IS NOT NULL THEN
            EXECUTE format('REVOKE ALL ON SEQUENCE %s FROM %I', table_sequence, runtime_role);
            EXECUTE format('GRANT SELECT ON SEQUENCE %s TO %I', table_sequence, runtime_role);
            IF strpos(table_permissions, 'INSERT') > 0 THEN
                EXECUTE format('GRANT USAGE ON SEQUENCE %s TO %I', table_sequence, runtime_role);
            END IF;
        END IF;
    END LOOP;

    -- pg_dump reads each audit partition. The application uses the parent table.
    FOR audit_partition IN
        SELECT child.oid::regclass
        FROM pg_inherits AS inheritance
        JOIN pg_class AS child ON child.oid = inheritance.inhrelid
        WHERE inheritance.inhparent = 'public.heji_database_audit'::regclass
          AND child.relnamespace = 'heji_audit'::regnamespace
    LOOP
        IF EXISTS (SELECT 1 FROM pg_class WHERE oid = audit_partition AND relowner = runtime_oid) THEN
            EXECUTE format('ALTER TABLE %s OWNER TO %I', audit_partition, current_user);
        END IF;

        EXECUTE format('REVOKE ALL ON TABLE %s FROM %I', audit_partition, runtime_role);
        EXECUTE format('GRANT SELECT ON TABLE %s TO %I', audit_partition, runtime_role);

        IF has_any_column_privilege(runtime_role, audit_partition, 'INSERT') THEN
            RAISE SQLSTATE 'HA002' USING MESSAGE = 'The application role can insert into an audit partition';
        END IF;
    END LOOP;
END;
$site_permissions$;
