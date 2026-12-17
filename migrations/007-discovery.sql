INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000005', 'imdbdiscovery', 'imdbdiscovery', false, 86400, 200, NULL, 'link', false, now());

-- Revision zero is permanently reserved for baseline members.
CREATE TABLE discovery_movies (
    imdb_id text PRIMARY KEY,
    first_seen_at timestamptz NOT NULL DEFAULT now(),
    fingerprint uuid NOT NULL,
    revision integer NOT NULL,
    detail jsonb
);
