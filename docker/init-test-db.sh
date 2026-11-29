#!/bin/bash
set -e

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<-EOSQL
    CREATE USER heji_app WITH PASSWORD 'test_password';
    CREATE DATABASE heji_test OWNER heji_owner;
    GRANT ALL PRIVILEGES ON DATABASE heji_test TO heji_owner;
    GRANT ALL PRIVILEGES ON DATABASE heji_test TO heji_app;
EOSQL