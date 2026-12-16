-- The coded source `steam` (round 3): the owner's Steam games, off until the owner switches it on,
-- fetched daily, keeping the last 1000 versions (and every game's current one: the list holds them all).
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000003', 'steam', 'steam', false, 86400, 1000, NULL, 'link', false, now())
ON CONFLICT (name) DO NOTHING;
