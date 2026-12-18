INSERT INTO sources (id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, created_at)
VALUES ('01a28000-0000-7000-8000-000000000008', 'youtube', 'youtube', false, 7200, 1000, NULL, 'link', false, now());

CREATE INDEX items_by_publication ON items (source_id, published_at DESC, id DESC);
