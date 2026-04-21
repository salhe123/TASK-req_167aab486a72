# Docker secrets

These files are mounted into containers at `/run/secrets/<name>`.

For **local development**, create them yourself before `docker compose up`:

```
printf '%s' 'my_local_db_password' > docker/secrets/db_password
head -c 32 /dev/urandom | base64 > docker/secrets/kek
```

For **tests**, `kek.test` is checked in as a deterministic fixture and is used only by
`docker/compose.test.yml`. It is not used in production or local dev.

Production secrets must be mounted from a secret manager at deploy time, not from this
directory. `.gitignore` in this folder only admits `kek.test`, this README, and itself.
