# AI Business Intelligence — Documentation Package

This directory documents the **AI-powered Business Intelligence layer** being built on top of the existing Remote Center ERP (`sajidchowdhury/remotecenter-erp`). It is owned engineering documentation, not runtime code. Nothing here affects the Laravel application.

## Purpose

Turn the existing ERP into an intelligent business management platform — without replacing it — by letting owners, managers and authorised employees ask business questions in natural language and receive **accurate, verifiable, data-driven** answers grounded in the real database.

## Reading order

| Document | What it is |
|---|---|
| [`PROJECT_VISION.md`](PROJECT_VISION.md) | Why the project exists, what it must and must not do |
| [`PROJECT_ROADMAP.md`](PROJECT_ROADMAP.md) | The seven phases and their sessions |
| [`PROJECT_STATUS.md`](PROJECT_STATUS.md) | **Start here every session** — what is done, what is next, open questions, commit log |
| [`ARCHITECTURE/EXISTING_ERP_ARCHITECTURE.md`](ARCHITECTURE/EXISTING_ERP_ARCHITECTURE.md) | Verified map of the current application (Session 1.1) |
| [`SESSIONS/`](SESSIONS/) | One document per session — objective, findings, evidence, unknowns, next steps |
| [`DATABASE/DATABASE_OVERVIEW.md`](DATABASE/DATABASE_OVERVIEW.md) | Connectivity, schemas, extensions, roles, partitioning, RLS, MVs, security observations (Session 1.2) |
| [`DATABASE/DATABASE_SCHEMA.md`](DATABASE/DATABASE_SCHEMA.md) | Narrative schema summary + migration delta; full column-level catalog in `SCHEMA_CATALOG_REPO_BASELINE.md` (generated) |
| [`DATABASE/DATABASE_RELATIONSHIPS.md`](DATABASE/DATABASE_RELATIONSHIPS.md) | Three relationship layers (declarative FKs, trigger FKs, Eloquent), sales & inventory maps, join rules |
| [`DATABASE/ELOQUENT_RELATIONSHIPS_REPO.md`](DATABASE/ELOQUENT_RELATIONSHIPS_REPO.md) | All 234 application-level relationship edges (generated) |
| [`DATABASE/SCHEMA_CATALOG_PRODUCTION.md`](DATABASE/SCHEMA_CATALOG_PRODUCTION.md) | **Live** column-level catalog of the production database (generated from the owner-run read-only inspection, Session 1.2 part B) |
| [`DATABASE/LIVE_VS_REPO_RECONCILIATION.md`](DATABASE/LIVE_VS_REPO_RECONCILIATION.md) | Every difference between the live database and the repository baseline — tables, columns, FKs, RLS, partitions, functions, views, volumes (generated, Session 1.2 part B) |
| [`DATABASE/SALES_DATA_MODEL.md`](DATABASE/SALES_DATA_MODEL.md) | **Sales as the ERP actually does it** — state machine, the four recognition moments (revenue at draft, COGS at challan, returns, cash), money and COGS formulas, payments/allocations, five "customer due" definitions, the ERP's own 13 KPI filter patterns, probable report defects, candidate "sale" definitions *(Session 1.3 — draft, awaiting owner review)* |
| [`DATABASE/scripts/`](DATABASE/scripts/) | Read-only live-inspection SQL for the owner + the reproducible extractors (`extract/`) and the live-catalog parser/reconciler |
| `ARCHITECTURE/AI_BI_ARCHITECTURE.md`, `ARCHITECTURE/SYSTEM_ARCHITECTURE.md` | Target and combined architecture *(created in Phase 2/3 — not yet present)* |
| `BUSINESS_LOGIC/`, `IMPLEMENTATION/` | Rules, KPIs, decisions *(created in the session that first needs them)* |

Files for later phases are created in the session that first needs them; there are no empty placeholders.

## Directory structure

```
docs/ai-bi/
├── README.md
├── PROJECT_VISION.md
├── PROJECT_ROADMAP.md
├── PROJECT_STATUS.md
├── ARCHITECTURE/
│   ├── EXISTING_ERP_ARCHITECTURE.md      ← Session 1.1
│   ├── AI_BI_ARCHITECTURE.md             (Phase 2/3)
│   └── SYSTEM_ARCHITECTURE.md            (Phase 3)
├── DATABASE/                             (Session 1.2)
│   ├── DATABASE_OVERVIEW.md              ← Session 1.2
│   ├── DATABASE_SCHEMA.md                ← Session 1.2
│   ├── DATABASE_RELATIONSHIPS.md         ← Session 1.2
│   ├── SCHEMA_CATALOG_REPO_BASELINE.md   ← generated, repository-derived
│   ├── SCHEMA_CATALOG_PRODUCTION.md      ← generated, live (Session 1.2 part B)
│   ├── LIVE_VS_REPO_RECONCILIATION.md    ← generated diff, live vs repository
│   ├── SALES_DATA_MODEL.md              ← Session 1.3 (draft)
│   ├── INVENTORY_DATA_MODEL.md          (Session 1.4)
│   ├── ELOQUENT_RELATIONSHIPS_REPO.md    ← generated, repository-derived
│   └── scripts/                          ← read-only inspection SQL + extractors
│       ├── 01_readonly_catalog_inspection.sql
│       ├── 02_optional_runtime_metadata.sql
│       ├── README.md
│       └── extract/                      ← pure-stdlib parsers (no DB access); parse_catalog.py + reconcile_live.py turn an inspection dump into the two live documents
├── BUSINESS_LOGIC/                       (Session 1.5 → Phase 2)
│   ├── BUSINESS_GLOSSARY.md
│   ├── SALES_RULES.md
│   ├── INVENTORY_RULES.md
│   └── KPI_DEFINITIONS.md
├── IMPLEMENTATION/                       (Phase 2+)
│   ├── DEVELOPMENT_DECISIONS.md
│   ├── IMPLEMENTATION_LOG.md
│   └── TESTING_STRATEGY.md
└── SESSIONS/
    └── SESSION_001_1_REPOSITORY_DISCOVERY.md   ← naming: SESSION_<phase 3-digit>_<session>_<title>.md
```

## Conventions

### Evidence tags (mandatory in all technical documents)

| Tag | Meaning |
|---|---|
| **[Verified]** | Read directly from the repository or the live system; a `path:line` reference is given |
| **[Hypothesis]** | Inferred; not yet confirmed |
| **[Unknown]** | Not determinable from available evidence; owner or investigation needed |
| **[Decision]** | Requires owner approval |

Assumptions are never written as facts. Missing information is recorded as an explicit unknown with the session that will resolve it.

### Session protocol

1. Read `PROJECT_STATUS.md` and the previous session document.
2. Check `git status` / branch.
3. Investigate the session's scope only.
4. Present findings and proposed documentation for review.
5. On approval: finalise docs, update `PROJECT_STATUS.md`, run checks, `git diff --check`, review the diff, commit, push.
6. Record the commit hash in `PROJECT_STATUS.md` and the session document.

### Production safety (non-negotiable)

- No modification of Laravel application files, production data, schema, permissions, or configuration without explicit approval.
- Read-only inspection only; no write SQL; no expensive scans; no package installs on production.
- A dedicated **read-only** database role will be designed for the AI service; the application user `rcerp_app` is never used for BI.
- No credentials, tokens, or customer data in documentation or Git.

### Commit messages

`docs(ai-bi): …` for documentation, `feat(ai-bi): …` for code, `fix(ai-bi): …` for fixes — one commit per completed session, never force-push.
