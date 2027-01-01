# Project Vision — AI Business Intelligence for Remote Center ERP

*Source: owner's master project instruction (2027-01-02). This document is a faithful distillation; the master instruction remains the governing text.*

## 1. What we are building

An **AI-powered Business Intelligence layer** on top of the existing, production Remote Center ERP and its PostgreSQL database (`rcerp`). Business owners, managers and authorised employees ask questions in natural language and receive accurate, data-driven answers.

We are **not building a chatbot**. We are engineering a production-grade, business-aware intelligence platform that understands real business processes, respects existing business rules, produces verifiable analytical results, and protects production data.

## 2. Initial scope

| Domain | Example questions the system must answer correctly |
|---|---|
| **Sales intelligence** | Total sales this month; month-over-month comparison; highest-revenue products; best-performing branches; customers who stopped purchasing; reasons for a sales decline; six-month trends |
| **Inventory intelligence** | Current stock of a product; low-stock products; high stock with low sales; warehouses with stock discrepancies; stock movement history; non-moving products; inventory problems worth investigating |

## 3. Future capabilities (not initial scope)

Financial intelligence · customer behaviour analysis · branch performance · employee performance · predictive analytics · business anomaly detection · automated management reporting · AI-generated recommendations · scheduled intelligence reports.

## 4. Guiding principles

| Principle | Meaning in practice |
|---|---|
| **Production safety first** | The ERP stays operational and unchanged during investigation. Any operation that could affect production stops for approval. |
| **Evidence over speculation** | No assumptions about relationships, calculations, statuses, or branch rules. Every rule is read from code/data before it is documented. |
| **Incremental delivery** | One phase, one session at a time. No session attempts the work of another. |
| **Documentation is implementation** | Every session leaves an evidence-tagged record; `PROJECT_STATUS.md` is always current. |
| **Verifiability** | Answers must be reproducible from SQL the owner can inspect. |
| **Minimal technology** | Python + FastAPI for the AI service; LangGraph only when justified; provider-independent LLM; SQLAlchemy for controlled SQL access; structured metadata before any vector store. No n8n / Redis / Qdrant / multi-agent infra without a concrete requirement. |
| **Access control inherited from the ERP** | Branch-level visibility and role restrictions must apply to AI answers exactly as they apply to screens. |

## 5. Existing context (initial references — to be verified)

| Item | Reference |
|---|---|
| Repository | `sajidchowdhury/remotecenter-erp` |
| Application | Laravel 12 / PHP 8.2+ / PostgreSQL 16 / Redis |
| Production database | `rcerp` |
| Application DB user | `rcerp_app` (**not** assumed read-only; never used for BI) |
| Deployment path (owner-stated) | `/var/www/remotecenter.com.bd/laravel_project/laravel` — three different paths appear in repo configs; to be confirmed on the server |
| Domain | `remotecenter.com.bd` |

## 6. Success criteria

1. A non-technical manager can ask any question in §2 and get a correct number, with the SQL and filters behind it available on demand.
2. The numbers reconcile with the ERP's own reports (differences are explained, never hidden).
3. A branch user can never see another branch's data through the AI, and no one can write to the database through it.
4. Nothing in the AI layer can degrade or alter the production ERP.
