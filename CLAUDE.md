# CLAUDE.md

Read `docs/MEMORY.md` first: it holds the project's current state, decisions and conventions.

After any change in this repo:
1. Update the affected docs in `docs/`, tick `docs/04-roadmap.md`, add a line to `docs/CHANGELOG.md`.
2. If the database changed: edit `docs/database/schema.sql`, add the CI4 migration, run `python3 tools/er/build_er.py`, republish the ER page, bump the schema version.
3. Update `docs/MEMORY.md` ("Current state", "Gotchas").
4. Keep `docs/` identical in `alfafln-frontend` and `alfafln-admin`.
