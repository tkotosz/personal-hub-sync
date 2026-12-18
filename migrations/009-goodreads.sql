INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000007', 'goodreads', 'goodreads', false, 86400, 30, NULL, 'link', false, now());

-- Independent of the transaction recording the file, outbox event and completed job id.
CREATE TABLE goodreads_job (
    singleton boolean PRIMARY KEY DEFAULT true CHECK (singleton),
    id uuid NOT NULL,
    phase text NOT NULL CHECK (phase IN ('starting', 'accepted', 'pending', 'failed')),
    started_at timestamptz NOT NULL DEFAULT now()
);
