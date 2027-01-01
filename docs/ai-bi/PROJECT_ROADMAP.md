# Project Roadmap — AI Business Intelligence

*Seven phases, each split into small sessions. One session at a time; a phase is never collapsed into a single session.*

Legend: ☐ not started · ◐ in progress · ✔ complete

| Phase | Objective | Sessions | Deliverable | Status |
|---|---|---|---|---|
| **1. Existing System Discovery & Architecture Audit** | Understand the ERP application and its business database | 1.1 Repository & application discovery · 1.2 Database architecture discovery · 1.3 Sales module discovery · 1.4 Inventory module discovery · 1.5 Existing business-logic documentation | Architecture and database discovery package (`ARCHITECTURE/`, `DATABASE/`, `BUSINESS_LOGIC/`) | ◐ 2/5 complete (1.3 in progress) |
| **2. Business Knowledge & Database Intelligence Engine** | Build a structured knowledge layer the AI can reason over | Schema extraction · table classification · relationship mapping · business terminology catalogue · KPI definition catalogue · verified SQL library · business-rules documentation · schema metadata storage | Reusable Database Intelligence Engine | ☐ |
| **3. AI Infrastructure & SQL Intelligence** | First AI-powered analytical service | Python project setup · FastAPI service · LLM integration (provider-independent) · schema retrieval · NL question processing · SQL generation · SQL validation · read-only execution · result interpretation · error handling | Working natural-language-to-SQL service | ☐ |
| **4. Specialised Business Intelligence Tools** | Reliable analytical capabilities | Sales · inventory · product performance · branch performance · customer analysis · comparative analysis · trend analysis | Verified BI tool collection | ☐ |
| **5. Agentic AI Orchestration** | Turn tools into an intelligent agent | Agent architecture · tool selection · planning & execution · multi-step analysis · context management · memory strategy · human approval · source-backed responses | Functional AI BI Agent | ☐ |
| **6. ERP Integration & User Interface** | Deliver the intelligence inside the ERP without destabilising it | API integration · authentication · user permissions · branch-level data access · AI chat interface · interactive charts · query history · management dashboards | Integrated AI-powered ERP experience | ☐ |
| **7. Production Readiness** | Make it safe for real client usage | Security assessment · performance testing · SQL cost controls · query monitoring · audit logging · AI response validation · failure recovery · deployment · production monitoring | Secure, maintainable production platform | ☐ |

## Phase 1 — session detail

| Session | Scope | Key outputs |
|---|---|---|
| **1.1** ✔ *approved & pushed* | Git state, Laravel version, directory structure, modules, models/controllers/services, reporting modules, sales & inventory component locations, existing docs | `ARCHITECTURE/EXISTING_ERP_ARCHITECTURE.md`, `SESSIONS/SESSION_001_1_…` (`6ae4829`) |
| **1.2** ✔ *complete* | Connectivity config (no secrets), schemas, tables/columns/PKs/FKs/indexes, views & functions, trigger-enforced relationships, RLS live state, partitions, role privileges. **Part A** = repository-derived catalog + relationships + inspection scripts (`f3073dc`); **Part B** = owner-run read-only inspection reconciled, U1–U17 resolved, production catalog generated | `DATABASE/DATABASE_OVERVIEW.md`, `DATABASE_SCHEMA.md`, `DATABASE_RELATIONSHIPS.md`, `SCHEMA_CATALOG_REPO_BASELINE.md`, `SCHEMA_CATALOG_PRODUCTION.md`, `LIVE_VS_REPO_RECONCILIATION.md`, `ELOQUENT_RELATIONSHIPS_REPO.md`, `scripts/`, `SESSIONS/SESSION_001_2_…` |
| **1.3** ◐ *investigation complete — draft pushed, awaiting owner review (Q14–Q17)* | Sales invoices & items, customers, products, discounts, returns, payments, branches, statuses — the real transaction lifecycle | `DATABASE/SALES_DATA_MODEL.md`, `SESSIONS/SESSION_001_3_…` |
| **1.4** | Products, warehouses, stock movements, opening stock, purchases, sales deductions, returns, damage, adjustments, transfers — how stock balance is actually computed | `DATABASE/INVENTORY_DATA_MODEL.md`, `SESSIONS/SESSION_001_4_…` |
| **1.5** | Actual formulas: gross/net sales, returns, customer dues, product & warehouse stock balance, inventory valuation | `BUSINESS_LOGIC/BUSINESS_GLOSSARY.md`, `SALES_RULES.md`, `INVENTORY_RULES.md`, `KPI_DEFINITIONS.md`, `SESSIONS/SESSION_001_5_…` |

## Gates between phases

- **Phase 1 → 2:** owner accepts the discovery package; KPI definitions carry no unresolved `[Unknown]` items in initial scope; dedicated read-only DB role approved.
- **Phase 2 → 3:** every KPI has a verified SQL that reconciles with an ERP report; metadata store reviewable.
- **Phase 3 → 4:** generated SQL passes validation (read-only, statement timeout, row cap) 100% of the time on a test set; zero write statements possible by construction.
- **Phase 4 → 5:** each tool has tests with expected outputs against known data.
- **Phase 5 → 6:** agent answers cite SQL and are reproducible; branch isolation verified with the ERP's own `sales:pen-test` style checks.
- **Phase 6 → 7:** security assessment and performance baseline signed off by the owner.
