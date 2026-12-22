-- The coded source `takeout`: the Google Takeouts Google delivers into the owner's Drive, off until
-- the owner switches it on, looked for daily. It announces from the start: its first fetch may
-- already bring an export, and nothing old can be brought in with it.
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000009', 'takeout', 'takeout', false, 86400, 30, NULL, 'link', true, now());
