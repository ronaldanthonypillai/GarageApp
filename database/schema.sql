        -- Drop database if exists and create new
        DROP DATABASE IF EXISTS garage;
        CREATE DATABASE garage;
        USE garage;

        -- Level 1: Independent Tables (no foreign keys)
        -- Create users table
        CREATE TABLE users (
            user_id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(100) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            username VARCHAR(50) NOT NULL UNIQUE,
            role VARCHAR(20) NOT NULL DEFAULT 'user',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            status ENUM('active', 'inactive', 'suspended', 'pending') DEFAULT 'active',
            last_login DATETIME NULL,
            failed_attempts INT DEFAULT 0,
            last_password_change DATETIME NULL,
            force_password_change BOOLEAN DEFAULT FALSE,
            profile_picture VARCHAR(255) NULL
        ) ENGINE=InnoDB;

        -- Create roles table
        CREATE TABLE roles (
            role_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;

        -- Create permissions table
        CREATE TABLE permissions (
            permission_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;

        -- Create customers table
        CREATE TABLE customers (
            customer_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL UNIQUE,
            contact_person VARCHAR(100),
            email VARCHAR(100),
            phone VARCHAR(20),
            address TEXT,
            city VARCHAR(50),
            state VARCHAR(50),
            postal_code VARCHAR(20),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            contact_phone VARCHAR(20),
            contact_email VARCHAR(100),
            ar_contact VARCHAR(100),
            ar_phone VARCHAR(20),
            ar_email VARCHAR(100)
        ) ENGINE=InnoDB;

        -- Create vehicle_types table
        CREATE TABLE vehicle_types (
            vehicle_type_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL UNIQUE,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;

        -- Create mechanics table
        CREATE TABLE mechanics (
            mechanic_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            employee_id VARCHAR(20) NOT NULL UNIQUE,
            contact_number VARCHAR(20),
            efficiency_rating DECIMAL(5,2) DEFAULT 100.00,
            status ENUM('Available', 'Working', 'Inactive') DEFAULT 'Available',
            qr_code_path VARCHAR(255) NULL COMMENT 'Path to the mechanic QR code image',
            user_id INT NULL COMMENT 'Link to user account for mechanic login',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
            INDEX idx_user_id (user_id)
        ) ENGINE=InnoDB;

        -- Create repair_bays table
        CREATE TABLE repair_bays (
            bay_id INT AUTO_INCREMENT PRIMARY KEY,
            bay_number VARCHAR(10) NOT NULL UNIQUE,
            bay_name VARCHAR(100) NOT NULL,
            description TEXT,
            status VARCHAR(20) DEFAULT 'Available',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;

        -- Level 2: Tables with dependencies on Level 1
        -- Create vehicles table
        CREATE TABLE vehicles (
            vehicle_id INT PRIMARY KEY AUTO_INCREMENT,
            customer_id INT NOT NULL,
            vehicle_type_id INT NOT NULL,
            year INT NOT NULL,
            make VARCHAR(50) NOT NULL,
            model VARCHAR(50) NOT NULL,
            trim VARCHAR(50),
            vin VARCHAR(17) NOT NULL UNIQUE,
            unit_number VARCHAR(20) NOT NULL UNIQUE,
            status ENUM('Drivable', 'In Service', 'Out of Service', 'Scrapped', 'Ordered') DEFAULT 'Drivable',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
            FOREIGN KEY (vehicle_type_id) REFERENCES vehicle_types(vehicle_type_id)
        ) ENGINE=InnoDB;

        -- Create mechanic_specialties table
        CREATE TABLE mechanic_specialties (
            mechanic_specialty_id INT AUTO_INCREMENT PRIMARY KEY,
            mechanic_id INT NOT NULL,
            specialty VARCHAR(50) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (mechanic_id) REFERENCES mechanics(mechanic_id) ON DELETE CASCADE,
            UNIQUE KEY unique_mechanic_specialty (mechanic_id, specialty)
        ) ENGINE=InnoDB;

        -- Create inventory table
        CREATE TABLE inventory (
            inventory_id INT AUTO_INCREMENT PRIMARY KEY,
            part_id VARCHAR(50) NOT NULL COMMENT 'Identifier for the part type',
            lot_number VARCHAR(50) NOT NULL,
            po_number VARCHAR(50) NULL COMMENT 'Purchase Order Number associated with this lot',
            part_name_number VARCHAR(50) NOT NULL,
            manufacturer_part_number VARCHAR(50),
            supplier_part_number VARCHAR(50),
            description TEXT,
            description_purchase TEXT,
            description_sale TEXT,
            unit_cost DECIMAL(10,2) NOT NULL,
            sale_price DECIMAL(10,2),
            initial_quantity INT DEFAULT 0 COMMENT 'Initial quantity when part is first added',
            current_stock INT DEFAULT 0,
            min_reorder_point INT DEFAULT 0,
            purchase_account VARCHAR(50),
            sales_account VARCHAR(50),
            cogs_account VARCHAR(50),
            picture_url VARCHAR(255),
            qr_code VARCHAR(255),
            is_active BOOLEAN DEFAULT TRUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_part_name (part_name_number),
            INDEX idx_lot_number (lot_number)
        ) ENGINE=InnoDB;

        -- Create repair_items table with updated structure
        CREATE TABLE repair_items (
            repair_item_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL COMMENT 'Repair Item Name - 100 char limit',
            description VARCHAR(200) NOT NULL COMMENT 'Full description - 200 char limit',
            estimated_hours DECIMAL(10,2) NOT NULL COMMENT 'Manually entered labor hours',
            labor_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Manually entered labor cost',
            has_parts BOOLEAN DEFAULT FALSE COMMENT 'Parts Involved - Yes/No flag',
            work_description TEXT NOT NULL COMMENT 'Full description of the work to be performed',
            total_estimated_cost DECIMAL(10,2) DEFAULT 0.00 COMMENT 'Calculated total cost of work',
            is_active BOOLEAN DEFAULT TRUE COMMENT 'Whether repair item is active/available for use',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_name (name),
            INDEX idx_has_parts (has_parts),
            INDEX idx_estimated_hours (estimated_hours),
            INDEX idx_total_cost (total_estimated_cost),
            INDEX idx_is_active (is_active)
        ) ENGINE=InnoDB COMMENT='Main repair items table';

        -- Create repair_item_vehicle_types table for many-to-many relationship
        CREATE TABLE repair_item_vehicle_types (
            repair_item_id INT NOT NULL,
            vehicle_type_id INT NOT NULL,
            PRIMARY KEY (repair_item_id, vehicle_type_id),
            FOREIGN KEY (repair_item_id) REFERENCES repair_items(repair_item_id) ON DELETE CASCADE,
            FOREIGN KEY (vehicle_type_id) REFERENCES vehicle_types(vehicle_type_id) ON DELETE CASCADE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_vehicle_type (vehicle_type_id)
        ) ENGINE=InnoDB COMMENT='Links repair items to vehicle types';

        -- Create defect_types table for defect catalog
        CREATE TABLE defect_types (
            defect_type_id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB COMMENT='Master list of defect types';

        -- Create defect_type_vehicle_types table for many-to-many relationship
        CREATE TABLE defect_type_vehicle_types (
            defect_type_id INT NOT NULL,
            vehicle_type_id INT NOT NULL,
            PRIMARY KEY (defect_type_id, vehicle_type_id),
            FOREIGN KEY (defect_type_id) REFERENCES defect_types(defect_type_id) ON DELETE CASCADE,
            FOREIGN KEY (vehicle_type_id) REFERENCES vehicle_types(vehicle_type_id) ON DELETE CASCADE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB COMMENT='Links defect types to vehicle types';

        -- Create repair_item_parts table for many-to-many relationship with inventory
        CREATE TABLE repair_item_parts (
            repair_item_id INT NOT NULL,
            inventory_id INT NOT NULL,
            quantity INT NOT NULL DEFAULT 1 COMMENT 'Quantity of parts needed',
            is_required BOOLEAN DEFAULT TRUE COMMENT 'Whether part is mandatory',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (repair_item_id, inventory_id),
            FOREIGN KEY (repair_item_id) REFERENCES repair_items(repair_item_id) ON DELETE CASCADE,
            FOREIGN KEY (inventory_id) REFERENCES inventory(inventory_id) ON DELETE CASCADE,
            INDEX idx_inventory (inventory_id)
        ) ENGINE=InnoDB COMMENT='Links repair items to parts from inventory';

        -- Create repair_item_modules table for multiple jobs/modules per repair
        CREATE TABLE repair_item_modules (
            module_id INT AUTO_INCREMENT PRIMARY KEY,
            repair_item_id INT NOT NULL,
            name VARCHAR(100) NOT NULL COMMENT 'Module/Job name',
            description TEXT COMMENT 'Module specific description',
            sequence_number INT NOT NULL DEFAULT 1 COMMENT 'Order of execution',
            estimated_hours DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'Module specific labor hours',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (repair_item_id) REFERENCES repair_items(repair_item_id) ON DELETE CASCADE,
            INDEX idx_repair_sequence (repair_item_id, sequence_number)
        ) ENGINE=InnoDB COMMENT='Modules/Jobs within repair items';

        -- Create role_permissions table
        CREATE TABLE role_permissions (
            role_id INT NOT NULL,
            permission_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (role_id, permission_id),
            FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE CASCADE,
            FOREIGN KEY (permission_id) REFERENCES permissions(permission_id) ON DELETE CASCADE
        ) ENGINE=InnoDB;

        -- Level 3: Tables depending on Level 2
        -- Create work_orders table
        CREATE TABLE work_orders (
            work_order_id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_number VARCHAR(20) NOT NULL UNIQUE,
            customer_id INT NOT NULL,
            vehicle_id INT NOT NULL,
            customer_ro_number VARCHAR(50),
            requested_by VARCHAR(100),
            current_kms INT,
            status ENUM('Open', 'Scheduled', 'In Progress', 'Completed', 'Invoiced', 'Closed', 'Cancelled', 'Approved') DEFAULT 'Open',
            priority ENUM('Low', 'Medium', 'High', 'Urgent') DEFAULT 'Medium',
            invoice_status ENUM('Not Invoiced', 'Invoiced', 'Partially Invoiced') DEFAULT 'Not Invoiced',
            estimated_completion DATE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
            FOREIGN KEY (vehicle_id) REFERENCES vehicles(vehicle_id)
        ) ENGINE=InnoDB;

        -- Create inventory_transactions table
        CREATE TABLE inventory_transactions (
            transaction_id INT AUTO_INCREMENT PRIMARY KEY,
            inventory_id INT NOT NULL,
            part_id VARCHAR(50) NOT NULL COMMENT 'Links to the part_id from inventory table',
            transaction_type ENUM('in', 'out') NOT NULL,
            quantity INT NOT NULL,
            reference VARCHAR(100),
            notes TEXT,
            unit_price DECIMAL(10,2),
            total_amount DECIMAL(10,2),
            transaction_date DATE,
            document_number VARCHAR(50),
            document_type ENUM('Purchase Order', 'Sales Order', 'Stock Adjustment', 'Return', 'Transfer') NOT NULL,
            location_from VARCHAR(50),
            location_to VARCHAR(50),
            created_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (inventory_id) REFERENCES inventory(inventory_id) ON DELETE RESTRICT,
            FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT,
            INDEX idx_inventory_date (inventory_id, transaction_date),
            INDEX idx_document (document_type, document_number),
            INDEX idx_part_id (part_id) COMMENT 'Index for querying transactions by part_id'
        ) ENGINE=InnoDB;

        -- Create user_sessions table
        CREATE TABLE user_sessions (
            session_id VARCHAR(128) PRIMARY KEY,
            user_id INT NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            user_agent TEXT NOT NULL,
            last_activity DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB;

        -- Create user_activity_log table
        CREATE TABLE user_activity_log (
            activity_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            activity_type VARCHAR(50) NOT NULL,
            description TEXT NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            user_agent TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB;

        -- Create password_reset_tokens table
        CREATE TABLE password_reset_tokens (
            token VARCHAR(64) PRIMARY KEY,
            user_id INT NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB;

        -- Level 4: Tables depending on Level 3
        -- Create defects table
        CREATE TABLE defects (
            defect_id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT NULL,
            vehicle_id INT NOT NULL,
            name VARCHAR(100) NOT NULL,
            description TEXT NOT NULL,
            status ENUM('Open', 'Pending', 'In Progress', 'Completed', 'Approved') DEFAULT 'Open',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (work_order_id) REFERENCES work_orders(work_order_id),
            FOREIGN KEY (vehicle_id) REFERENCES vehicles(vehicle_id)
        ) ENGINE=InnoDB;

        -- Create work_order_repair_items table
        CREATE TABLE work_order_repair_items (
            work_order_repair_item_id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT NOT NULL,
            repair_item_id INT NOT NULL,
            defect_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (work_order_id) REFERENCES work_orders(work_order_id),
            FOREIGN KEY (repair_item_id) REFERENCES repair_items(repair_item_id),
            FOREIGN KEY (defect_id) REFERENCES defects(defect_id)
        ) ENGINE=InnoDB;

        -- Create work_order_parts_used table
        CREATE TABLE work_order_parts_used (
            work_order_parts_used_id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT NOT NULL,
            work_order_repair_item_id INT NULL,
            defect_id INT NULL,
            inventory_id INT NOT NULL,
            quantity INT NOT NULL,
            unit_price DECIMAL(10,2) NOT NULL,
            total_price DECIMAL(10,2) NOT NULL,
            status ENUM('Accepted', 'Not Required', 'Pending Approval', 'Approved', 'Rejected') NOT NULL DEFAULT 'Accepted',
            notes TEXT NULL,
            requested_by INT NULL COMMENT 'User ID of mechanic who requested the part',
            approved_by INT NULL COMMENT 'User ID of manager who approved/rejected',
            approved_at TIMESTAMP NULL COMMENT 'Timestamp when approval decision was made',
            rejection_reason TEXT NULL COMMENT 'Reason for rejection if status is Rejected',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (work_order_id) REFERENCES work_orders(work_order_id),
            FOREIGN KEY (work_order_repair_item_id) REFERENCES work_order_repair_items(work_order_repair_item_id),
            FOREIGN KEY (defect_id) REFERENCES defects(defect_id),
            FOREIGN KEY (inventory_id) REFERENCES inventory(inventory_id),
            FOREIGN KEY (requested_by) REFERENCES users(user_id),
            FOREIGN KEY (approved_by) REFERENCES users(user_id),
            INDEX idx_wopu_status (status),
            INDEX idx_wopu_repair_item (work_order_repair_item_id),
            INDEX idx_wopu_defect (defect_id),
            INDEX idx_wopu_requested_by (requested_by),
            INDEX idx_wopu_approved_by (approved_by)
        ) ENGINE=InnoDB;

        -- Create invoices table
        CREATE TABLE invoices (
            invoice_id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT NOT NULL,
            invoice_number VARCHAR(20) NOT NULL,
            subtotal DECIMAL(10,2) NOT NULL,
            tax_rate DECIMAL(5,3) NOT NULL,
            tax_amount DECIMAL(10,2) NOT NULL,
            total_amount DECIMAL(10,2) NOT NULL,
            status ENUM('Pending', 'Paid', 'Overdue', 'Cancelled') DEFAULT 'Pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (work_order_id) REFERENCES work_orders(work_order_id)
        ) ENGINE=InnoDB;

        -- Level 5: Tables depending on Level 4
        -- Create mechanic_assignments table
        CREATE TABLE mechanic_assignments (
            assignment_id INT AUTO_INCREMENT PRIMARY KEY,
            work_order_repair_item_id INT NULL,
            defect_id INT NULL,
            mechanic_id INT NULL,
            bay_id INT NULL,
            start_datetime DATETIME NULL COMMENT 'Scheduled start time',
            end_datetime DATETIME NULL COMMENT 'Scheduled end time',
            actual_start_datetime DATETIME NULL COMMENT 'When work actually started',
            actual_end_datetime DATETIME NULL COMMENT 'When work actually ended',
            status ENUM('Scheduled', 'In Progress', 'Paused', 'Completed') NULL DEFAULT 'Scheduled',
            notes TEXT NULL COMMENT 'For special attention and additional notes',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (work_order_repair_item_id) REFERENCES work_order_repair_items(work_order_repair_item_id),
            FOREIGN KEY (defect_id) REFERENCES defects(defect_id),
            FOREIGN KEY (mechanic_id) REFERENCES mechanics(mechanic_id),
            FOREIGN KEY (bay_id) REFERENCES repair_bays(bay_id),
            INDEX idx_actual_start_datetime (actual_start_datetime),
            INDEX idx_actual_end_datetime (actual_end_datetime),
            INDEX idx_mechanic_assignments_defect (defect_id)
        ) ENGINE=InnoDB COMMENT='Tracks mechanic work sessions and repair assignments with scheduled vs actual times';

        -- Create mechanic_pause_sessions table for tracking multiple pause/resume cycles
        CREATE TABLE mechanic_pause_sessions (
            pause_id INT AUTO_INCREMENT PRIMARY KEY,
            assignment_id INT NOT NULL,
            pause_start_datetime DATETIME NOT NULL,
            pause_end_datetime DATETIME NULL,
            pause_notes TEXT NULL,
            duration_minutes INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (assignment_id) REFERENCES mechanic_assignments(assignment_id) ON DELETE CASCADE,
            INDEX idx_assignment_pauses (assignment_id, pause_start_datetime),
            INDEX idx_pause_duration (pause_start_datetime, pause_end_datetime)
        ) ENGINE=InnoDB COMMENT='Tracks individual pause sessions for mechanic assignments with detailed timing and notes';

        -- Create defect_repair_items table
        CREATE TABLE defect_repair_items (
            defect_repair_item_id INT AUTO_INCREMENT PRIMARY KEY,
            defect_id INT NOT NULL,
            repair_item_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (defect_id) REFERENCES defects(defect_id),
            FOREIGN KEY (repair_item_id) REFERENCES repair_items(repair_item_id)
        ) ENGINE=InnoDB;

        -- Create invoice_items table
        CREATE TABLE invoice_items (
            invoice_item_id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_id INT NOT NULL,
            item_type ENUM('Labor', 'Parts') NOT NULL,
            description TEXT NOT NULL,
            quantity DECIMAL(10,2) NOT NULL,
            unit_price DECIMAL(10,2) NOT NULL,
            total_amount DECIMAL(10,2) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (invoice_id) REFERENCES invoices(invoice_id) ON DELETE CASCADE
        ) ENGINE=InnoDB;

        -- ============================================================================
        -- PERFORMANCE OPTIMIZATION INDEXES
        -- These indexes optimize the schedule.php queries and overall system performance
        -- ============================================================================

        -- Work Orders Performance Indexes
        CREATE INDEX idx_work_orders_status_priority ON work_orders(status, priority);
        CREATE INDEX idx_work_orders_status_completion ON work_orders(status, estimated_completion);
        CREATE INDEX idx_work_orders_customer_status ON work_orders(customer_id, status);
        CREATE INDEX idx_work_orders_vehicle_status ON work_orders(vehicle_id, status);

        -- Mechanic Assignments Performance Indexes (Critical for Schedule View)
        CREATE INDEX idx_mechanic_assignments_scheduled_datetime ON mechanic_assignments(start_datetime, end_datetime);
        CREATE INDEX idx_mechanic_assignments_status_scheduled ON mechanic_assignments(status, start_datetime);
        CREATE INDEX idx_mechanic_assignments_mechanic_scheduled ON mechanic_assignments(mechanic_id, start_datetime, end_datetime);
        CREATE INDEX idx_mechanic_assignments_bay_scheduled ON mechanic_assignments(bay_id, start_datetime, end_datetime);
        CREATE INDEX idx_mechanic_assignments_wori_status ON mechanic_assignments(work_order_repair_item_id, status);
        CREATE INDEX idx_mechanic_assignments_wori_scheduled ON mechanic_assignments(work_order_repair_item_id, start_datetime, end_datetime);
        CREATE INDEX idx_mechanic_assignments_defect_status ON mechanic_assignments(defect_id, status);
        CREATE INDEX idx_mechanic_assignments_defect_scheduled ON mechanic_assignments(defect_id, start_datetime, end_datetime);

        -- Mechanic Pause Sessions Performance Indexes
        CREATE INDEX idx_pause_sessions_assignment_active ON mechanic_pause_sessions(assignment_id, pause_end_datetime);
        CREATE INDEX idx_pause_sessions_mechanic_date ON mechanic_pause_sessions(assignment_id, pause_start_datetime, pause_end_datetime);
        CREATE INDEX idx_pause_sessions_duration_calc ON mechanic_pause_sessions(assignment_id, duration_minutes);

        -- Vehicles and Customers Lookup Indexes
        CREATE INDEX idx_vehicles_customer_type ON vehicles(customer_id, vehicle_type_id);
        CREATE INDEX idx_vehicles_make_model ON vehicles(make, model, year);
        CREATE INDEX idx_customers_name_search ON customers(name, city);

        -- Work Order Repair Items Performance Indexes
        CREATE INDEX idx_wori_work_order_repair ON work_order_repair_items(work_order_id, repair_item_id);
        CREATE INDEX idx_wori_repair_item_lookup ON work_order_repair_items(repair_item_id, work_order_id);
        CREATE INDEX idx_wori_defect_repair ON work_order_repair_items(work_order_id, defect_id, repair_item_id);

        -- Repair Items Performance Indexes (avoid conflict with existing single column indexes)
        CREATE INDEX idx_repair_items_complete_search ON repair_items(name, has_parts, estimated_hours);
        CREATE INDEX idx_repair_items_active_search ON repair_items(is_active, name, has_parts);

        -- Defects Performance Indexes
        CREATE INDEX idx_defects_work_order_status ON defects(work_order_id, status);
        CREATE INDEX idx_defects_vehicle_status ON defects(vehicle_id, status);

        -- Inventory Performance Indexes
        CREATE INDEX idx_inventory_part_stock ON inventory(part_id, current_stock);
        CREATE INDEX idx_inventory_active_parts ON inventory(is_active, current_stock, min_reorder_point);
        CREATE INDEX idx_inventory_reorder_check ON inventory(current_stock, min_reorder_point);

        -- Inventory Transactions Performance Indexes (avoid conflict with existing idx_inventory_date)
        CREATE INDEX idx_inventory_trans_date_type ON inventory_transactions(transaction_date, transaction_type);
        CREATE INDEX idx_inventory_trans_part_date ON inventory_transactions(part_id, transaction_date);

        -- Work Order Parts Used Performance Indexes
        CREATE INDEX idx_wopu_work_order_status ON work_order_parts_used(work_order_id, status);
        CREATE INDEX idx_wopu_repair_item_status ON work_order_parts_used(work_order_repair_item_id, status);
        CREATE INDEX idx_wopu_approval_workflow ON work_order_parts_used(status, requested_by, approved_by);
        CREATE INDEX idx_wopu_defect_status ON work_order_parts_used(defect_id, status);

        -- Mechanics Performance Indexes
        CREATE INDEX idx_mechanics_status_efficiency ON mechanics(status, efficiency_rating);
        CREATE INDEX idx_mechanics_search ON mechanics(name, employee_id);

        -- Repair Bays Performance Indexes
        CREATE INDEX idx_repair_bays_status_number ON repair_bays(status, bay_number);

        -- Invoice Performance Indexes
        CREATE INDEX idx_invoices_work_order_status ON invoices(work_order_id, status);
        CREATE INDEX idx_invoices_status_date ON invoices(status, created_at);

        -- Defect Repair Items Performance Indexes
        CREATE INDEX idx_defect_repair_items_defect ON defect_repair_items(defect_id, repair_item_id);

        -- Session and Activity Performance Indexes
        CREATE INDEX idx_user_sessions_activity ON user_sessions(user_id, last_activity);
        CREATE INDEX idx_user_activity_type_date ON user_activity_log(activity_type, created_at);
        CREATE INDEX idx_user_activity_user_date ON user_activity_log(user_id, created_at);

        -- Composite Indexes for Complex Schedule Queries
        CREATE INDEX idx_schedule_main_query ON work_orders(status, priority, estimated_completion, customer_id);
        CREATE INDEX idx_schedule_assignment_lookup ON mechanic_assignments(work_order_repair_item_id, mechanic_id, bay_id, status);
        CREATE INDEX idx_schedule_datetime_status ON mechanic_assignments(start_datetime, end_datetime, status);
        CREATE INDEX idx_schedule_date_filter ON mechanic_assignments(end_datetime, status) COMMENT 'For DATE_SUB filtering';
        CREATE INDEX idx_schedule_defect_assignment ON mechanic_assignments(defect_id, mechanic_id, bay_id, status);

        -- Text Search Optimization (for LIKE queries)
        CREATE INDEX idx_customers_name_text ON customers(name(20));
        CREATE INDEX idx_vehicles_unit_search ON vehicles(unit_number(10));
        CREATE INDEX idx_work_orders_number_search ON work_orders(work_order_number(15));

        -- Insert all sample data in the same order as it exists now
        -- Insert default roles
        INSERT INTO roles (name, description) VALUES
        ('admin', 'Full system access including user management'),
        ('manager', 'Manage all operations except user management'),
        ('mechanic', 'Access to view and update assigned tasks');

        -- Insert core permissions
        INSERT INTO permissions (name, description) VALUES
        -- User Management (Admin Only)
        ('manage_users', 'Create, update, and delete users'),

        -- Work Orders
        ('manage_work_orders', 'Create and manage work orders'),
        ('view_work_orders', 'View work order details'),
        ('update_work_order_status', 'Update status of work orders'),

        -- Customers & Vehicles
        ('manage_customers', 'Create and manage customer records'),
        ('view_customers', 'View customer details'),
        ('manage_vehicles', 'Create and manage vehicle records'),
        ('view_vehicles', 'View vehicle details'),

        -- Mechanics
        ('manage_mechanics', 'Manage mechanic assignments'),
        ('view_mechanics', 'View mechanic details'),

        -- Inventory
        ('manage_inventory', 'Manage parts inventory'),
        ('view_inventory', 'View inventory details'),

        -- Reports
        ('generate_reports', 'Generate and view reports');

        -- Assign permissions to Admin role (gets all permissions)
        INSERT INTO role_permissions (role_id, permission_id)
        SELECT r.role_id, p.permission_id
        FROM roles r
        CROSS JOIN permissions p
        WHERE r.name = 'admin';

        -- Assign permissions to Manager role
        INSERT INTO role_permissions (role_id, permission_id)
        SELECT r.role_id, p.permission_id
        FROM roles r
        CROSS JOIN permissions p
        WHERE r.name = 'manager'
        AND p.name IN (
            'manage_work_orders',
            'view_work_orders',
            'update_work_order_status',
            'manage_customers',
            'view_customers',
            'manage_vehicles',
            'view_vehicles',
            'manage_mechanics',
            'view_mechanics',
            'manage_inventory',
            'view_inventory',
            'generate_reports'
        );

        -- Assign permissions to Mechanic role
        INSERT INTO role_permissions (role_id, permission_id)
        SELECT r.role_id, p.permission_id
        FROM roles r
        CROSS JOIN permissions p
        WHERE r.name = 'mechanic'
        AND p.name IN (
            'view_mechanics'
        );

        -- Insert sample users with default password: 'Password@456'
        INSERT INTO users (email, password, username, role) VALUES 
        ('admin@garage.com', '$2y$10$upSH9pG9xHv8DveDIqItLu4ApjOtgtSJJM7YwYi3JvDhdGTJq0x8i', 'admin', 'admin');

        -- Insert sample customers
        INSERT INTO customers (name, contact_person, email, phone, address, city, state, postal_code) 
        VALUES ('Skyway Coach Lines', 'Manal William', 'info@skywaycoachlines.com', '+1 416-213-1131', '4440 Steeles Ave E', 'Markham', 'Ontario', 'ON L3R 0L4');

        -- Insert sample vehicle types
        INSERT INTO vehicle_types (name, description) 
        VALUES ('Bus', '55-seater');

        -- Insert sample vehicles
        INSERT INTO vehicles (customer_id, vehicle_type_id, year, make, model, trim, vin, unit_number, status) 
        VALUES (1, 1, 2018, 'PREVOST', 'H3 Passenger Coach', 'N/A', '2PCH3349XJC710148', '9601', 'Drivable');
