-- Export sources (round 2: imdb). What a source's adapter remembers between fetches (`state`), a
-- fetch asked for (made at the schedule's next look), when the owner was told of a failing streak;
-- the exports recorded; and the coded source `imdb`, off until the owner switches it on.
ALTER TABLE sources
    ADD COLUMN state JSONB NOT NULL DEFAULT '{}',
    ADD COLUMN fetch_asked BOOLEAN NOT NULL DEFAULT false,
    ADD COLUMN notice_sent_at TIMESTAMPTZ,
    ADD COLUMN problem_owner_must_act BOOLEAN NOT NULL DEFAULT false;

CREATE TABLE exports (
    id uuid PRIMARY KEY,
    source_id uuid NOT NULL REFERENCES sources (id) ON DELETE CASCADE,
    name TEXT NOT NULL,
    file_id TEXT NOT NULL,
    path TEXT NOT NULL,
    rows INTEGER NOT NULL,
    received_at TIMESTAMPTZ NOT NULL
);

CREATE INDEX exports_by_source ON exports (source_id, id DESC);

INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000001', 'imdb', 'imdb', false, 86400, 30, NULL, 'link', false, now())
ON CONFLICT (name) DO NOTHING;
