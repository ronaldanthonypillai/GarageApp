-- Migration: Add NOT NULL constraint to defect_types.description
-- Date: 2024-01-XX
-- Description: Ensures defect type descriptions are always required for data integrity

-- First, update any existing null descriptions to a default value
UPDATE defect_types 
SET description = 'No description provided' 
WHERE description IS NULL OR TRIM(description) = '';

-- Add NOT NULL constraint to the description column
ALTER TABLE defect_types MODIFY COLUMN description TEXT NOT NULL;

-- Add a comment to document the change
ALTER TABLE defect_types MODIFY COLUMN description TEXT NOT NULL COMMENT 'Required description of the defect type';
