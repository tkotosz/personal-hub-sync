-- nCore's latest uploads. The passkey lives in connections, never in feed_url.
INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000004', 'ncore', 'ncore', false, 900, 200, NULL, 'link', false, now());
