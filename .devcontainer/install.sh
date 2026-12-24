#!/usr/bin/env bash
# Runs once, when the codespace is made: database, packages, front end and the sample agency.
set -euo pipefail
cd "$(dirname "$0")/.."

sudo service postgresql start
until pg_isready --quiet; do sleep 1; done

as_postgres() { sudo runuser --user postgres -- "$@"; }

if [[ -z "$(as_postgres psql -tAc "select 1 from pg_roles where rolname = 'travelsetu'")" ]]; then
    as_postgres psql --quiet --set ON_ERROR_STOP=1 <<'SQL'
create role travelsetu login password 'travelsetu' createdb;
create database travelsetu owner travelsetu;
create database travelsetu_test owner travelsetu;
SQL
fi

composer setup
php artisan db:seed --force
