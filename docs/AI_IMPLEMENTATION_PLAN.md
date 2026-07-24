# AI Recognition Implementation Plan

> **For Hermes:** Implement task-by-task with strict TDD.

**Goal:** Convert saved SMS into parcel records using each user's selected OpenAI-compatible model while retaining every original SMS.

**Architecture:** `api/ingest.php` performs durable source insert before calling a reusable AI client. The AI client receives recent user stations, requests strict JSON, validates every critical field, and transactionally creates parcels. User-scoped encrypted provider settings and station history are exposed through authenticated JSON APIs and iOS-style sheets.

**Tech Stack:** PHP 8.3, PDO/MySQL 8, cURL, Vanilla JavaScript, AES-256-GCM.

---

### Task 1: Schema migration

- Modify `database/install.sql`
- Create `database/migrate_ai.sql`
- Add `ai_providers`, AI lifecycle columns, station address/usage columns, parcel pickup time.
- Test idempotent migration and foreign keys.

### Task 2: OpenAI client contract

- Create failing `tests/ai_client_test.php` using a local mock HTTP server.
- Create `includes/ai_client.php`.
- Test endpoint normalization, `/models`, chat JSON extraction, fenced JSON fallback, timeout/error handling, SSRF guard, fixed prompt fields and station context.

### Task 3: AI result validation and station matching

- Add failing tests for required schema and source-grounded pickup codes.
- Reject invented codes and foreign station IDs.
- Prefer `matched_station_id` when it belongs to the current user.
- Create/update station usage and address.

### Task 4: Durable ingest workflow

- Add an integration test proving source row exists when AI fails.
- Refactor `api/ingest.php`: insert `ai_pending`, commit, invoke selected model, persist result/status, create parcels only on valid pickup output.
- Preserve race-safe duplicate handling.

### Task 5: Provider settings API

- Create `api/ai_settings.php` with list/create/update/select/delete/fetch_models/test actions.
- Encrypt API Keys, mask list responses, scope every query by user ID.
- Test two-user isolation and only one active provider.

### Task 6: My stations API

- Create `api/my_stations.php`.
- Return recent stations ordered by last use with count/address.
- Test user isolation.

### Task 7: UI

- Modify `index.php`, `assets/js/app.js`, `assets/css/app.css`.
- Add “大模型设置” and “我的驿站” settings rows and sheets.
- Add provider form, model fetch/manual entry, test button, saved provider list and select-use control.
- Add compact home AI status line and source-message recognition state in records.
- Ensure all inputs are 16px and touch targets at least 44px.

### Task 8: Verification

- Run all PHP and JS syntax checks and existing tests.
- Run mock OpenAI E2E for successful pickup, not-pickup, invalid JSON, timeout and no configuration.
- Verify original message retained in every case.
- Verify valid pickup appears on home; failures/non-pickup do not.
- Verify API Key never appears in JSON/HTML/log output.
- Browser-check settings, stations and 375px responsive layout.
