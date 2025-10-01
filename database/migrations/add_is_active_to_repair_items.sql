-- Migration: Add is_active field to repair_items table
-- Date: 2024
-- Description: Adds inactive/active status management to repair items

-- Add is_active column to repair_items table
ALTER TABLE repair_items 
ADD COLUMN is_active BOOLEAN DEFAULT TRUE COMMENT 'Whether repair item is active/available for use';

-- Add index for performance
CREATE INDEX idx_repair_items_is_active ON repair_items(is_active);

-- Add composite index for active repair items search
CREATE INDEX idx_repair_items_active_search ON repair_items(is_active, name, has_parts);

-- Update existing records to be active by default (this is already handled by DEFAULT TRUE)
-- UPDATE repair_items SET is_active = TRUE WHERE is_active IS NULL;

-- Verify the changes
SELECT 
    COLUMN_NAME, 
    DATA_TYPE, 
    IS_NULLABLE, 
    COLUMN_DEFAULT, 
    COLUMN_COMMENT 
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_NAME = 'repair_items' 
AND COLUMN_NAME = 'is_active';

-- Show indexes on repair_items table
SHOW INDEX FROM repair_items WHERE Key_name LIKE '%active%';
