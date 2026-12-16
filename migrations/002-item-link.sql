-- Which field of a feed's items is their page: 'link' (most feeds) or 'guid' (a torrent site,
-- whose link is the .torrent file).
ALTER TABLE sources ADD COLUMN feed_item_link TEXT NOT NULL DEFAULT 'link';
