# ALfA Teacher Platform — documentation

The same `docs/` folder is kept in both repos: [alfafln-frontend](https://github.com/GETI-EDU/alfafln-frontend) (React, every login) and [alfafln-admin](https://github.com/GETI-EDU/alfafln-admin) (CodeIgniter API).

| Doc | What it covers |
|---|---|
| [MEMORY.md](MEMORY.md) | Project memory: current state, decisions, conventions, what to do next. Read first. |
| [01-feature-inventory.md](01-feature-inventory.md) | Everything the 3.4 prototype does, and what is faked |
| [02-architecture.md](02-architecture.md) | Stack, AWS layout, offline/sync design, security, environments |
| [03-api.md](03-api.md) | REST endpoint outline and server-side rules |
| [04-roadmap.md](04-roadmap.md) | Phases with checklists and status |
| [05-decisions.md](05-decisions.md) | Decision log and open questions |
| [06-content-migration.md](06-content-migration.md) | How prototype content and the school list get into S3 and MySQL |
| [database/schema.sql](database/schema.sql) | MySQL schema (design source of truth) |
| [database/er-diagram.md](database/er-diagram.md) | ER diagram (Mermaid, renders on GitHub) |
| [database/er-diagram.html](database/er-diagram.html) | Interactive ER page, published at https://claude.ai/artifact/Lv7yw1zfmeNoBKLEJmqhm4 |
| [08-teaching-engine.md](08-teaching-engine.md) | How the prototype runs inside the app for teachers and students |
| [07-deployment.md](07-deployment.md) | Amplify, EC2, RDS, S3 set-up and release steps |
| [CHANGELOG.md](CHANGELOG.md) | What changed, by date |

## Rule: every change updates the docs
When anything is built or changed: update the relevant doc, tick the roadmap, add a CHANGELOG line, update `MEMORY.md`, and if the schema changed, edit `database/schema.sql`, run `python3 tools/er/build_er.py`, and republish the ER page.
