-- The sources the service follows (settings and how fetching goes), the items kept from them, and
-- the event outbox (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent. The service
-- consumes no events, so it has no table of handled ones.
CREATE TABLE sources (
    id uuid PRIMARY KEY,
    name TEXT NOT NULL UNIQUE,
    kind TEXT NOT NULL,
    enabled BOOLEAN NOT NULL,
    fetch_every_seconds INTEGER NOT NULL,
    keep INTEGER NOT NULL,
    feed_url TEXT,
    announcing BOOLEAN NOT NULL,
    created_at TIMESTAMPTZ NOT NULL,
    last_fetch_at TIMESTAMPTZ,
    last_success_at TIMESTAMPTZ,
    failing_since TIMESTAMPTZ,
    problem_at TIMESTAMPTZ,
    problem_message TEXT,
    problem_what_to_do TEXT
);

-- An item's id is a UUIDv7 made when it was first seen: lists page newest first by id.
CREATE TABLE items (
    id uuid PRIMARY KEY,
    source_id uuid NOT NULL REFERENCES sources (id) ON DELETE CASCADE,
    source_item_id TEXT NOT NULL,
    title TEXT NOT NULL,
    url TEXT,
    published_at TIMESTAMPTZ,
    fields JSONB NOT NULL,
    first_seen_at TIMESTAMPTZ NOT NULL,
    UNIQUE (source_id, source_item_id)
);

CREATE INDEX items_by_source ON items (source_id, id DESC);

CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);
