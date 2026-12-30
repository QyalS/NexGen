USE nexgen_db;

-- Run this migration ONCE on an existing NexGen database.
ALTER TABLE menu_items
  ADD COLUMN stock_quantity INT UNSIGNED NOT NULL DEFAULT 0 AFTER price;

-- Existing menu items start with a high stock level so they remain orderable.
-- Staff can replace these values with the actual remaining quantity.
UPDATE menu_items SET stock_quantity = 999;
