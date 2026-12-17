INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000006', 'tmdb', 'tmdb', false, 86400, 1, NULL, 'link', false, now());

CREATE TABLE cinema_calendars (
    region text PRIMARY KEY,
    refreshed_at timestamptz,
    failed boolean NOT NULL DEFAULT false,
    films jsonb NOT NULL DEFAULT '[]',
    retry_at timestamptz
);
INSERT INTO cinema_calendars (region) VALUES ('HU'), ('US');
