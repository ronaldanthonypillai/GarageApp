-- Migration: Add user_id column to mechanics table
-- This migration adds a user_id foreign key to link mechanics with user accounts

USE garage;

-- Add user_id column to mechanics table
ALTER TABLE mechanics 
ADD COLUMN user_id INT NULL COMMENT 'Link to user account for mechanic login';

-- Add foreign key constraint
ALTER TABLE mechanics 
ADD CONSTRAINT fk_mechanics_user_id 
FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL;

-- Add index for better performance
ALTER TABLE mechanics 
ADD INDEX idx_mechanics_user_id (user_id);

-- Verify the changes
DESCRIBE mechanics;
