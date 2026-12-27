#!/usr/bin/env bash
# Runs once, when the codespace is made: database, packages, front end and the sample agency.
set -euo pipefail
cd "$(dirname "$0")/.."

sudo service mysql start
until sudo mysqladmin ping --silent; do sleep 1; done
sudo mysql <<'SQL'
CREATE DATABASE IF NOT EXISTS travelsetu;
CREATE DATABASE IF NOT EXISTS travelsetu_test;
CREATE USER IF NOT EXISTS 'travelsetu'@'localhost' IDENTIFIED BY 'travelsetu';
GRANT ALL ON travelsetu.* TO 'travelsetu'@'localhost';
GRANT ALL ON `travelsetu\_test%`.* TO 'travelsetu'@'localhost';
SQL

composer setup
php artisan db:seed --force
