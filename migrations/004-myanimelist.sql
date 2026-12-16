-- The coded source `myanimelist` (round 3): the owner's public anime and manga lists, off until the
-- owner switches it on, fetched daily, keeping the last 1000 versions of its entries.
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000002', 'myanimelist', 'myanimelist', false, 86400, 1000, NULL, 'link', false, now())
ON CONFLICT (name) DO NOTHING;
