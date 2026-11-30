# Ako Memo – Nextcloud App: Specification

> **Status:** Draft
> **Target platform:** Nextcloud 34 (PHP ≥ 8.2)
> **License:** to be decided (open source)

---

## 1. Product

Ako Memo is a free flashcard app (spaced repetition) as a native Nextcloud app.
Users create flashcards and templates, organize content by topics and tags,
and practice with adaptive review algorithms. All data stays on your own
Nextcloud infrastructure – no telemetry, no external sync servers.

### 1.1 Scope

- **Subject of this project:** the Ako Memo Nextcloud app – server
  (PHP/OCP), REST API, review algorithms, and web client.
- **To be developed:** REST API, review algorithms,
  web client, import/export, analytics dashboard, accessibility,
  sharing of card sets, and hardening of the sync protocol
  (load tests, network interruptions, timeouts).
- **Context (separate project):** An Ako Memo desktop app (Tauri)
  exists as a standalone project with a flashcards module and serves
  here only as a reference for the domain and the sync protocol. It is
  not part of this project.

### 1.2 Architecture Paradigm: API-Driven Fat Client

- The web client is a **fat client with server-side pagination**.
- The UI **never talks directly** to the database, exclusively
  through the REST API.
- Training sessions load only the due cards, run the rating
  locally in the browser, and persist every rating action immediately
  (write-through, no batching – learning state must not be lost
  on connection interruption).
- No in-memory dump of large datasets at boot; all lists are
  cursor-based paginated.

---

## 2. Data Model

### 2.1 Relational Core

```mermaid
erDiagram
    TOPICS ||--o{ KNOWLEDGES : "contains"
    TOPICS ||--o{ TRAINING_TOPICS : ""
    TAGS ||--o{ KNOWLEDGE_TAGS : ""
    TAGS ||--o{ TRAINING_TAGS : ""
    TEMPLATES ||--o{ KNOWLEDGES : "templateA/B"
    KNOWLEDGES ||--o{ KNOWLEDGE_TAGS : ""
    TRAININGS ||--o{ TRAINING_TOPICS : ""
    TRAININGS ||--o{ TRAINING_TAGS : ""
    KNOWLEDGES ||--o| SM2_RECORDS : "0..1"
    KNOWLEDGES ||--o| FSRS_RECORDS : "0..1"
    KNOWLEDGES ||--o| LEITNER_RECORDS : "0..1"
    SM2_RECORDS ||--o{ SM2_RECORD_TRAININGS : ""
    FSRS_RECORDS ||--o{ FSRS_RECORD_TRAININGS : ""
    LEITNER_RECORDS ||--o{ LEITNER_RECORD_TRAININGS : ""
    TRAININGS ||--o{ SM2_RECORD_TRAININGS : ""
    TRAININGS ||--o{ FSRS_RECORD_TRAININGS : ""
    TRAININGS ||--o{ LEITNER_RECORD_TRAININGS : ""
    SM2_RECORDS ||--o{ SM2_LOGS : "append-only"
    FSRS_RECORDS ||--o{ FSRS_LOGS : "append-only"
    LEITNER_RECORDS ||--o{ LEITNER_LOGS : "append-only"

    TOPICS {
        uuid id PK
        string user_id
        string label
        string attributes
        string modified_at
    }
    TAGS {
        uuid id PK
        string user_id
        string label
        string attributes
        string modified_at
    }
    TEMPLATES {
        uuid id PK
        string user_id
        string title
        text body
        int typeCode
        string modified_at
    }
    KNOWLEDGES {
        uuid id PK
        string user_id
        string title
        text sideA
        text sideB
        uuid topicId FK
        uuid templateAId FK
        uuid templateBId FK
        int typeCode
        int statusCode
        string modified_at
    }
    TRAININGS {
        uuid id PK
        string user_id
        string title
        string moduleOptions
        int statusCode
        string modified_at
    }
    KNOWLEDGE_TAGS {
        uuid knowledgeId PK, FK
        uuid tagId PK, FK
    }
    TRAINING_TOPICS {
        uuid trainingId PK, FK
        uuid topicId PK, FK
    }
    TRAINING_TAGS {
        uuid trainingId PK, FK
        uuid tagId PK, FK
    }
```

**Table overview (prefix `akomemo_`):**

| Table | Description |
|---|---|
| `akomemo_topics` | Learning areas/subjects |
| `akomemo_tags` | Tags |
| `akomemo_templates` | HTML/Markdown templates (side A/B) |
| `akomemo_knowledges` | Knowledge cards (side A/B, status, type) |
| `akomemo_trainings` | Learning sessions (filter by topics/tags) |
| `akomemo_knowledge_tags` | Knowledge ↔ Tag (M:N) |
| `akomemo_training_topics` | Training ↔ Topic (M:N) |
| `akomemo_training_tags` | Training ↔ Tag (M:N) |

### 2.2 Algorithm Records and Logs

Each card has **at most one** record per algorithm; each record
belongs via a junction table to zero or more trainings.
Logs are append-only (review history, basis for statistics).

```mermaid
erDiagram
    KNOWLEDGES ||--o| SM2_RECORDS : "0..1"
    KNOWLEDGES ||--o| FSRS_RECORDS : "0..1"
    KNOWLEDGES ||--o| LEITNER_RECORDS : "0..1"
    SM2_RECORDS ||--o{ SM2_RECORD_TRAININGS : ""
    FSRS_RECORDS ||--o{ FSRS_RECORD_TRAININGS : ""
    LEITNER_RECORDS ||--o{ LEITNER_RECORD_TRAININGS : ""
    TRAININGS ||--o{ SM2_RECORD_TRAININGS : ""
    TRAININGS ||--o{ FSRS_RECORD_TRAININGS : ""
    TRAININGS ||--o{ LEITNER_RECORD_TRAININGS : ""
    SM2_RECORDS ||--o{ SM2_LOGS : "append-only"
    FSRS_RECORDS ||--o{ FSRS_LOGS : "append-only"
    LEITNER_RECORDS ||--o{ LEITNER_LOGS : "append-only"

    SM2_RECORDS {
        uuid id PK
        string user_id
        uuid knowledgeId FK
        int mode
        float interval
        int repetition
        float factor
        string lastReview
        string nextDue
    }
    FSRS_RECORDS {
        uuid id PK
        string user_id
        uuid knowledgeId FK
        int mode
        string due
        float stability
        float difficulty
        int state
        int reps
        int lapses
        bool suspended
    }
    LEITNER_RECORDS {
        uuid id PK
        string user_id
        uuid knowledgeId FK
        int mode
        int boxNo
        string lastReviewed
        string nextDue
    }
    SM2_LOGS {
        uuid id PK
        uuid sm2RecordId FK
        int grade
        string startTime
        string stopTime
    }
    FSRS_LOGS {
        uuid id PK
        uuid fsrsRecordId FK
        int rating
        string due
        float stability
        float difficulty
        int scheduled_days
        string review
        int duration
        string startTime
        string stopTime
    }
    LEITNER_LOGS {
        uuid id PK
        uuid leitnerRecordId FK
        int knew
        string startTime
        string stopTime
    }
    SM2_RECORD_TRAININGS {
        uuid recordId PK, FK
        uuid trainingId PK, FK
    }
    FSRS_RECORD_TRAININGS {
        uuid recordId PK, FK
        uuid trainingId PK, FK
    }
    LEITNER_RECORD_TRAININGS {
        uuid recordId PK, FK
        uuid trainingId PK, FK
    }
```

### 2.3 Sync Tables

```mermaid
erDiagram
    SYNC_ENTITIES }o--|| TOMBSTONES : "deleted"
    SYNC_DEVICES ||--o{ SYNC_SESSIONS : "runs"

    SYNC_ENTITIES {
        string id PK "UUID of the entity"
        string user_id PK
        string entity_type "topic|tag|template|training|knowledge|…record|…log"
        text data "JSON, null for tombstone"
        bigint last_modified "ms epoch (client)"
        string last_modified_by "device ID"
        string checksum "SHA-256 canonical JSON"
        smallint deleted "tombstone marker"
        bigint server_timestamp "monotonic pull cursor"
    }
    SYNC_DEVICES {
        string id PK
        string user_id
        string device_id
        string label
        string last_seen_at
    }
    SYNC_SESSIONS {
        uuid id PK
        string user_id
        string device_id FK
        string status "running|completed|failed"
        string created_at
        string completed_at
        int pushed_count
        int pulled_count
        int applied_upserts
        int applied_deletes
        int applied_skipped
        int conflicts
        text error
    }
    TOMBSTONES {
        string entity_id PK
        string entity_type PK
        bigint modified_at
    }
```

> The sync tables are a **transfer store**, not a source of truth.
> The relational database remains the source of truth; the sync table is
> only populated on explicit sync (details: [`SPEC-Sync.md`](./SPEC-Sync.md)).

### 2.4 Identities

- All entity IDs are **UUID v4**, generated **client-side** (offline-first).
- IDs are never generated server-side.
- All timestamps: **UTC ISO-8601** (`YYYY-MM-DDTHH:mm:ss.sssZ`);
  in the sync table as **milliseconds (integer)** for deterministic
  comparison. Timestamps are never compared as strings.

---

## 3. REST API

Base path: `/index.php/apps/akomemo/`
Authentication: Nextcloud session (web) or app password (external clients).
All responses are JSON: `{"ok": true, "data": …}` or
`{"ok": false, "error": "…"}` with the matching HTTP status.

### 3.1 Entity CRUD (Web Client)

```
GET    /v1/entities?type={type}&topics={ids}&tags={ids}&search={q}
                 &limit={n}&cursor={id}
GET    /v1/entities/{id}?type={type}
POST   /v1/entities                     # Create/Update: { "type": "…", "data": {…} }
DELETE /v1/entities/{id}?type={type}
POST   /v1/entities/link                # M:N link
POST   /v1/entities/unlink              # M:N unlink
```

- `type` is a **required parameter** (`topic`, `tag`, `template`, `training`,
  `knowledge`); a missing or unknown `type` results in `400`.
- **Pagination:** cursor-based (`?cursor={id}&limit=50`, max 1000),
  the response contains `has_more` and `next_cursor`. No OFFSET/LIMIT.

**Example – knowledge list:**

```json
GET /v1/entities?type=knowledge&limit=50

{
  "ok": true,
  "data": [
    {
      "id": "3f2c…",
      "title": "Photosynthesis",
      "sideA": "What is the light phase?",
      "sideB": "…",
      "topicId": "…",
      "tagIds": ["…"],
      "statusCode": 1,
      "modifiedAt": "2026-11-30T08:00:00.000Z"
    }
  ],
  "has_more": false,
  "next_cursor": null
}
```

### 3.2 Sync API (Desktop + Web)

```
GET    /v1/sync/status                  # Server status, devices, last timestamp
GET    /v1/sync/entities                # Pull (cursor-based, entity_types filter)
POST   /v1/sync/entities                # Bulk push (max 1000, session_id optional)
POST   /v1/sync/now                     # Server-side sync (web client)
POST   /v1/sync/sessions                # Create session
POST   /v1/sync/sessions/complete       # Close session
GET    /v1/sync/sessions                # Session history
POST   /v1/sync/devices/register        # Register device
```

**Example – bulk push:**

```json
POST /v1/sync/entities

{
  "session_id": "…",
  "entities": [
    {
      "id": "3f2c…",
      "entity_type": "knowledge",
      "data": { "title": "…", "sideA": "…", "sideB": "…" },
      "last_modified": 1796004702959,
      "last_modified_by": "device-abc",
      "checksum": "9f2c…"
    }
  ]
}

Response: 200
{
  "ok": true,
  "data": { "accepted": 1, "conflicts": 0, "skipped": 0 }
}
```

### 3.3 Dashboard API

```
GET /v1/dashboard/overview   # Counts per entity type
GET /v1/dashboard/devices    # Registered devices
GET /v1/dashboard/entities   # Due dates, success rates (planned: extension)
```

### 3.4 Error Model

| Status | Meaning |
|---|---|
| `400` | Missing/invalid parameter (e.g. `type`) |
| `401` | Not authenticated |
| `403` | Not authorized (planned: sharing permissions) |
| `404` | Entity not found |
| `409` | Sync conflict that must be resolved client-side |
| `500` | Unexpected server error (logged) |

---

## 4. Sync Protocol (LMW)

> Detailed specification: [`SPEC-Sync.md`](./SPEC-Sync.md)

### 4.1 Fundamental Principles

- **Last-Modified-Wins (LMW)** as conflict resolution. No event sourcing,
  no vector clocks.
- **Manual sync** on explicit user action; no automatic sync.
- **Bulk operations:** up to 1000 entities per request.
- **Sync sessions:** every sync run is tracked as a session
  (diagnostics: pushed/pulled/applied/conflicts).
- **Tombstones** for deletion propagation; deletions win over upserts
  with the same timestamp.

### 4.2 Session Lifecycle

```mermaid
sequenceDiagram
    participant C as Client
    participant S as Server
    C->>S: POST /sync/sessions
    S-->>C: session_id
    C->>S: POST /sync/entities (bulk push)
    S-->>C: accepted, conflicts (LMW resolution)
    C->>S: GET /sync/entities?since= (pull, cursor-based)
    S-->>C: entities, has_more
    Note over C: apply locally
    C->>S: POST /sync/sessions/complete
    S-->>C: ok (diagnostics)
```

### 4.3 Conflict Resolution

1. `incoming.last_modified > existing.last_modified`: **Accept**
2. `incoming.last_modified < existing.last_modified`: **Reject** (conflict)
3. Tie:
   - Checksum identical: **Skip**
   - Checksum different: **Accept** (higher checksum wins)

### 4.4 Order

- **Upsert:** parents before children (topic, tag, template, training,
  knowledge, algorithm records, logs).
- **Delete:** children before parents (reverse order).
- **Logs** (sm2/fsrs/leitner) are append-only and are synchronized
  (learning history is required for statistics).

### 4.5 Status and Open Hardening

The protocol is specified and has been proven as a prototype in the
desktop app (separate project). The sync server is available in this
repository as a working prototype (sync services, sync API, device
registration, PHPUnit tests) and serves as a reference for the sync
concept.
**Still open:** hardening
(load tests, behavior on network interruptions and timeouts, conflict
load, device management in the web client).

---

## 5. Review Algorithms

Three interchangeable algorithms, client-side in TypeScript,
each with its own record and log tables. The algorithms are
**to be developed from scratch**:

| Algorithm | Model | Key parameters |
|---|---|---|
| **SM2** | SuperMemo-2 | interval, repetition, factor; rating 0–5 |
| **FSRS** | Free Spaced Repetition Scheduler | stability, difficulty, state; rating Again/Hard/Good/Easy |
| **Leitner** | Leitner boxes | boxNo, nextDue; rating knew/didn't know |

- The algorithm is selectable per card/training; records are stored
  separately per algorithm.
- Rating happens in the client (web or desktop); every rating action
  is persisted immediately (write-through).

---

## 6. Web Client

### 6.1 Views

| View | Content |
|---|---|
| **Memo** | Card list (sorting, search, filters), card editor |
| **Trainings** | Training list, training mode (due cards, rating) |
| **Template** | Template management (HTML/Markdown, side A/B) |
| **Stats** | Dashboard: time range filter (today/7d/30d/90d), topics/tags filter, KPIs (overview, daily reviews, retention, ratings, sessions) |

UI mocks: [`ui-mocks/`](./ui-mocks/)

### 6.2 Requirements

- **Tech:** Vue 3 + Vite (the standard of the official Nextcloud apps),
  embedded in Nextcloud, fat client against the REST API.
- **Accessibility:** keyboard navigation, sufficient contrast,
  screen reader compatibility, responsive layout.
- **Standalone client** without shared code with the desktop app
  (separate project).

### 6.3 Import/Export

| Format | Import | Export |
|---|---|---|
| JSON (own format) | yes | yes |
| CSV | yes | yes |
| Anki (`.apkg`) | yes | no |

- Import modes: `skip`, `overwrite`, `import-as-new`.
- Preview before import with conflict detection.

### 6.4 Sharing

- Card sets (knowledge + associated topics/tags/templates) can be
  shared with Nextcloud groups.
- Permissions via Nextcloud group management; shared content is
  read-only for recipients and sync-capable.

---

## 7. Security

- All endpoints require Nextcloud authentication.
- CSRF protection via Nextcloud request token (web) or app passwords
  (external clients).
- All data is bound to `user_id`; no cross-references between
  users without explicit sharing (section 6.4).
- No telemetry, no external requests at runtime.

---

## 8. Roadmap (6 Months)

| Month | Milestone |
|---|---|
| 1 | Standalone foundation (Vue 3 client, API versioning, permissions, error handling), card editor and templates in the web client |
| 2 | Sync hardening (load tests, conflict handling, network interruptions, device management), training mode in the web client |
| 3 | Import/export (JSON, CSV, Anki), analytics dashboard (success rates, due overview) |
| 4 | Accessibility (keyboard, contrast, screen reader), sharing of card sets in Nextcloud groups |
| 5 | Performance optimization, documentation, preparation of the public repository |
| 6 | User testing with a small cohort, onboarding and help texts, final version |

### 8.1 Status

| Component | Status |
|---|---|
| Data model (domain) | defined (this spec) |
| Sync protocol (LMW, bulk, sessions, tombstones) | specified, proven in prototype |
| Sync server (sync services, sync API, devices) | prototype (this repository), hardening open |
| REST API (entity CRUD, dashboard) | to be developed |
| Algorithms SM2/FSRS/Leitner | to be developed |
| Web client | to be developed |
| Import/export | to be developed |
| Analytics dashboard (charts) | to be developed |
| Accessibility | to be developed |
| Sharing in NC groups | to be developed |
| Sync hardening (load/interruptions/timeouts) | open |
