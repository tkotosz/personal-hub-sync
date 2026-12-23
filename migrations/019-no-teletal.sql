-- Teletál's menus moved to the food service, which reads them itself: the source, its items and its two tables go.
DELETE FROM sources WHERE id = '01a28000-0000-7000-8000-00000000000d';
DROP TABLE teletal_details;
DROP TABLE teletal_menus;
