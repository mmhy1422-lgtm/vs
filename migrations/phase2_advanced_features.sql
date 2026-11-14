-- Phase 2 schema migration for MySQL 5.7+.
-- Back up study_room_booking before running this migration.
-- Run once in phpMyAdmin with study_room_booking selected.
USE study_room_booking;

CREATE TABLE branches (
    branch_id INT AUTO_INCREMENT PRIMARY KEY,
    branch_name VARCHAR(100) NOT NULL,
    address VARCHAR(255) NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_branches_name (branch_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO branches (branch_name, address, status)
VALUES ('Main Branch', 'Main location', 'active');

ALTER TABLE rooms
    ADD COLUMN branch_id INT NULL AFTER room_id;

UPDATE rooms
SET branch_id = (SELECT branch_id FROM branches WHERE branch_name = 'Main Branch')
WHERE branch_id IS NULL;

ALTER TABLE rooms
    MODIFY COLUMN branch_id INT NOT NULL,
    ADD INDEX idx_rooms_branch_status (branch_id, status),
    ADD CONSTRAINT fk_rooms_branch
        FOREIGN KEY (branch_id) REFERENCES branches(branch_id)
        ON DELETE RESTRICT;

ALTER TABLE bookings
    ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN max_buddies TINYINT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE payments
    MODIFY COLUMN payment_method ENUM('cash', 'card', 'online', 'wallet')
        NOT NULL DEFAULT 'online';

CREATE TABLE waitlist (
    waitlist_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    user_id INT NOT NULL,
    booking_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    status ENUM('waiting', 'notified', 'fulfilled', 'cancelled', 'expired')
        NOT NULL DEFAULT 'waiting',
    notified_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_waitlist_slot_status
        (room_id, booking_date, start_time, end_time, status),
    INDEX idx_waitlist_user_status (user_id, status, created_at),
    CONSTRAINT fk_waitlist_room
        FOREIGN KEY (room_id) REFERENCES rooms(room_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_waitlist_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
    ADD COLUMN wallet_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00;

CREATE TABLE wallet_transactions (
    wallet_transaction_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    booking_id INT NULL,
    transaction_type ENUM('credit', 'debit') NOT NULL,
    reason ENUM('top_up', 'booking', 'refund', 'adjustment') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    balance_after DECIMAL(12,2) NOT NULL,
    reference VARCHAR(100) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wallet_user_history (user_id, created_at),
    INDEX idx_wallet_booking (booking_id),
    UNIQUE KEY uq_wallet_reference (reference),
    CONSTRAINT fk_wallet_transactions_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_wallet_transactions_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
