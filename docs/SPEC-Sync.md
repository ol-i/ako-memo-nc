# SPEC-Sync.md - Ako Memo Sync Specification

> **Status:** Binding (MUST)
> **Version:** 2.1.0
> **Date:** 2026-09-22
> **Applies to:** All sync implementations (Tauri, Web, Nextcloud server)

---

## 1. Fundamental Principles

### 1.1 Independent Clients, Manual Sync

- **The web app and the Tauri app work as standalone, independent apps.**
- The sync mechanism serves **exclusively** the synchronization between clients.
- **Sync only happens on explicit user action** (Sync-Now button/menu).
- **No automatic sync** - users can run learning sessions and discard them without synchronizing.

### 1.2 Source of Truth

| Client | Source of Truth | Transfer Store |
|--------|----------------|----------------|
| Tauri | Local SQLite (`ako-memo.db`) | `akomemo_sync_entities` |
| Web | Nextcloud database (`akomemo_*`) | `akomemo_sync_entities` |

### 1.3 Last-Modified-Wins (LMW)

- **Conflict resolution:** The entity with the **higher `last_modified` timestamp** wins.
- **Same timestamp:** The entity with the **higher checksum** wins (lexicographic).
- **Same timestamp and same checksum:** The entity is skipped (no update needed).
- **Deletions (tombstones)** always win over upserts with the same timestamp.

---

## 2. Timestamp Specification

### 2.1 Binding Standard

> **MUST:** All timestamps are stored and transmitted as **UTC ISO-8601**.

**Format:** `YYYY-MM-DDTHH:mm:ss.sssZ`

**Example:** `2026-09-22T14:30:45.123Z`

### 2.2 Timestamp Formats by Context

| Context | Format | Example |
|---------|--------|----------|
| **Database (SQLite)** | ISO-8601 UTC | `2026-09-22T14:30:45.123Z` |
| **Database (Nextcloud)** | ISO-8601 UTC | `2026-09-22T14:30:45.123Z` |
| **Sync protocol (JSON)** | ISO-8601 UTC | `2026-09-22T14:30:45.123Z` |
| **Sync table (`last_modified`)** | Milliseconds (integer) | `1726915230123` |
| **Sync table (`server_timestamp`)** | Milliseconds (integer) | `1726915230456` |

### 2.3 Timestamp Generation

| Platform | Method | Result |
|-----------|---------|----------|
| **JavaScript (Tauri/Web)** | `new Date().toISOString()` | UTC ISO-8601 |
| **PHP (Nextcloud)** | `(new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z')` | UTC ISO-8601 |
| **SQLite** | `strftime('%Y-%m-%dT%H:%M:%fZ', 'now')` | UTC ISO-8601 |

### 2.4 Timestamp Comparison

> **MUST:** Timestamps are **never compared as strings**.
> **MUST:** Timestamps are always compared as **integers (milliseconds)**.

**Conversion:**
```javascript
// JavaScript: ISO -> milliseconds
const ms = new Date(isoString).getTime();

// SQLite: ISO -> milliseconds
SELECT CAST(strftime('%s', modified_at) AS INTEGER) * 1000 AS ms FROM knowledge;
```

### 2.5 Timestamp Detection for Sync

> **MUST:** Sync detection is based on **integer comparison (milliseconds)**.
> **MUST:** Sync detection does **not** use string comparison.

**SQLite (Tauri):**
```sql
SELECT * FROM knowledge 
WHERE CAST(strftime('%s', modified_at) AS INTEGER) * 1000 > :lastPush;
```

**PHP (Nextcloud):**
```php
$qb->where($qb->expr()->gt('modified_at', $qb->createNamedParameter($sinceIso)));
```

> **IMPORTANT:** `$sinceIso` must be formatted as **ISO-8601 UTC** so that the string comparison in the database works.

---

## 3. Sync Protocol

### 3.1 Sync Entity

```typescript
interface SyncEntity {
  id: string;                    // UUID of the entity
  entity_type: string;           // Entity type (see section 6.1)
  data: Record<string, unknown> | null;  // null for tombstones
  last_modified: number;         // Client timestamp (ms epoch)
  last_modified_by?: string;     // Device ID of the author
  checksum?: string;             // SHA-256 (optional)
  deleted?: boolean;             // true for tombstones
  server_timestamp?: number;     // Server timestamp (ms, only in pull response)
}
```

### 3.2 Sync Endpoints

| Endpoint | Method | Description |
|----------|---------|--------------|
| `GET /v1/sync/status` | GET | Sync status and devices |
| `GET /v1/sync/entities?since={ts}&after_id={id}&limit={n}` | GET | Pull entities since timestamp |
| `POST /v1/sync/entities` | POST | Push entities |
| `POST /v1/sync/devices/register` | POST | Register device |
| `POST /v1/sync/now` | POST | Web: server-side sync (push+pull) |

---

## 4. Sync Flows

### 4.1 Web Client Sync Flow

The web client triggers the sync via `POST /v1/sync/now`;
steps 1-4 run server-side.

```mermaid
graph TD
    A["Web client: POST /v1/sync/now"] --> B["1. Collect: changed entities from relational tables (modified_at > last_sync)"]
    B --> C["2. Push: write to sync table"]
    C --> D["3. Pull: load changes from other clients from sync table"]
    D --> E["4. Apply: apply to relational tables"]
```

### 4.2 Tauri Client Sync Flow

The Tauri client performs the steps itself and talks to the
server's sync API.

```mermaid
graph TD
    A["1. Collect: changed entities from local SQLite (modified_at > lastPush)"] --> B["2. Push: send to server (POST /v1/sync/entities)"]
    B --> C["3. Pull: load changes from server (GET /v1/sync/entities?since=)"]
    C --> D["4. Apply: apply to local SQLite"]
```

---

## 5. Sync Order

### 5.1 Upsert Order (Parents Before Children)

```
1. topic
2. tag
3. template
4. training
5. knowledge
6. sm2_record
7. fsrs_record
8. leitner_record
9. sm2_log
10. fsrs_log
11. leitner_log
```

### 5.2 Delete Order (Children Before Parents)

```
1. sm2_log
2. fsrs_log
3. leitner_log
4. sm2_record
5. fsrs_record
6. leitner_record
7. knowledge
8. training
9. template
10. tag
11. topic
```

---

## 6. Sync Entities

### 6.1 All Synchronized Entities

| Entity | Description | Dependencies |
|---------|--------------|----------------|
| `topic` | Learning area/subject | None |
| `tag` | Tag | None |
| `template` | HTML/Markdown template | None |
| `training` | Learning session | topic, tag |
| `knowledge` | Knowledge card (side A/B) | topic, tag, template |
| `sm2_record` | SM2 algorithm data | knowledge, training |
| `fsrs_record` | FSRS algorithm data | knowledge, training |
| `leitner_record` | Leitner box data | knowledge, training |
| `sm2_log` | SM2 review history | sm2_record |
| `fsrs_log` | FSRS review history | fsrs_record |
| `leitner_log` | Leitner review history | leitner_record |

### 6.2 Logs Are Synchronized

> **MUST:** Logs (sm2_log, fsrs_log, leitner_log) are synchronized.
> **Rationale:** Learning history is important for statistics. Without log sync, statistics would be inconsistent across clients.

> **IMPORTANT:** Logs are append-only. They are never modified, only added. Therefore no LMW conflict is possible.

---

## 7. Sync Data Formats

### 7.1 Topic

```typescript
{
  label: string;
  attributes: string;
}
```

### 7.2 Tag

```typescript
{
  label: string;
  attributes: string;
}
```

### 7.3 Template

```typescript
{
  title: string;
  body: string;
  typeCode: number;
}
```

### 7.4 Knowledge

```typescript
{
  title: string;
  sideA: string;
  sideB: string;
  topicId: string;
  templateAId: string | null;
  templateBId: string | null;
  typeCode: number;
  statusCode: number;
  tagIds: string[];
}
```

### 7.5 Training

```typescript
{
  title: string;
  moduleOptions: string;
  statusCode: number;
  topicIds: string[];
  tagIds: string[];
}
```

### 7.6 SM2 Record

```typescript
{
  mode: number;
  interval: number;
  repetition: number;
  factor: number;
  lastReview: string | null;
  nextDue: string;
  knowledgeId: string;
  trainingIds: string[];
}
```

### 7.7 FSRS Record

```typescript
{
  mode: number;
  due: string;
  stability: number;
  difficulty: number;
  elapsed_days: number;
  scheduled_days: number;
  learning_steps: number;
  reps: number;
  lapses: number;
  state: number;
  last_review: string | null;
  suspended: boolean;
  knowledgeId: string;
  trainingIds: string[];
}
```

### 7.8 Leitner Record

```typescript
{
  mode: number;
  boxNo: number;
  lastReviewed: string | null;
  nextDue: string | null;
  knowledgeId: string;
  trainingIds: string[];
}
```

### 7.9 SM2 Log

```typescript
{
  sm2RecordId: string;
  grade: number;
  startTime: string;
  stopTime: string;
}
```

### 7.10 FSRS Log

```typescript
{
  fsrsRecordId: string;
  rating: number;
  statusCode: number;
  due: string;
  stability: number;
  difficulty: number;
  elapsed_days: number;
  last_elapsed_days: number;
  scheduled_days: number;
  learning_steps: number;
  review: string;
  duration: number;
  startTime: string;
  stopTime: string;
}
```

### 7.11 Leitner Log

```typescript
{
  leitnerRecordId: string;
  knew: number;
  startTime: string;
  stopTime: string;
}
```

---

## 8. Sync Table

### 8.1 Schema

```sql
CREATE TABLE akomemo_sync_entities (
  id VARCHAR(64) NOT NULL,
  user_id VARCHAR(128) NOT NULL,
  entity_type VARCHAR(64) NOT NULL,
  data TEXT NOT NULL,
  last_modified BIGINT NOT NULL,
  last_modified_by VARCHAR(128) NOT NULL DEFAULT '',
  checksum VARCHAR(64) NOT NULL DEFAULT '',
  deleted SMALLINT NOT NULL DEFAULT 0,
  server_timestamp BIGINT NOT NULL,
  PRIMARY KEY (id, user_id)
);
```

### 8.2 Indexes

```sql
CREATE INDEX amo_entities_cursor_idx ON akomemo_sync_entities (user_id, last_modified, id);
CREATE INDEX amo_entities_type_idx ON akomemo_sync_entities (user_id, entity_type);
```

### 8.3 Sync Table as Transfer Store

- The sync table is a **transfer store**, not a source of truth.
- The source of truth remains the relational database.
- The sync table is **not** populated on every CRUD write.
- The sync table is **only** populated on explicit sync.

---

## 9. Sync Entity IDs

> **MUST:** All entity IDs are **UUIDs** (UUID v4).
> **MUST:** Entity IDs are generated **client-side** (offline-first).
> **MUST:** Entity IDs are **never** generated server-side.

---

## 10. Sync Checksum

> **MUST:** The checksum is computed over the canonical JSON representation.
> **MUST:** The checksum is computed as a SHA-256 hex string.

**Canonical JSON representation:**
```typescript
{
  entity_type: string;
  id: string;
  deleted: boolean;
  data: Record<string, unknown> | null;
}
```

---

## 11. Sync Conflicts

### 11.1 LMW Conflicts

> **MUST:** Conflicts are resolved with **Last-Modified-Wins**.
> **MUST:** With the same timestamp, the higher checksum wins.
> **MUST:** With the same timestamp and the same checksum, the entity is skipped.

### 11.2 Deletions

> **MUST:** Deletions (tombstones) always win over upserts with the same timestamp.

---

## 12. Sync Statistics

> **MUST:** Logs (sm2_log, fsrs_log, leitner_log) are synchronized.
> **Rationale:** Learning history is important for statistics. Without log sync, statistics would be inconsistent across clients.

---

## 13. Sync Tests

> **MUST:** All sync flows must be tested.
> **MUST:** All sync endpoints must be tested.
> **MUST:** All sync conflicts must be tested.

---

## 14. Sync Security

> **MUST:** All sync endpoints require authentication.
> **MUST:** All sync endpoints require CSRF protection.

---

## 15. Sync Performance

> **MUST:** The sync table is created with indexes.
> **MUST:** The sync table is queried with cursor-based pagination.

---

## 16. Sync Logging

> **MUST:** All sync operations are logged.
> **MUST:** All sync errors are logged.

---

## 17. Sync Roadmap

### Phase 1: Sync Basics
- [x] Create sync table
- [x] Create sync endpoints
- [x] Create sync flows

### Phase 2: Sync Extensions
- [ ] Log synchronization
- [ ] Sync statistics
- [ ] Sync tests

### Phase 3: Sync Optimizations
- [ ] Sync performance
- [ ] Sync logging
- [ ] Sync testing
