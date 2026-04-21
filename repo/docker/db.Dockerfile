FROM postgres:16-bookworm

COPY docker/postgres/00-init.sql /docker-entrypoint-initdb.d/00-init.sql
