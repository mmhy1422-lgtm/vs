-- Phase 4 QR attendance and language preference migration.
-- Back up study_room_booking before running this script.
-- Run once after all Phase 2 and Phase 3 migrations.
USE study_room_booking;

ALTER TABLE bookings
    MODIFY COLUMN status
        ENUM('pending', 'confirmed', 'checked_in', 'cancelled', 'completed')
        DEFAULT 'pending',
    ADD COLUMN qr_code_hash CHAR(64) NULL,
    ADD COLUMN checked_in_at DATETIME NULL,
    ADD COLUMN checked_out_at DATETIME NULL,
    ADD UNIQUE KEY uq_bookings_qr_code_hash (qr_code_hash);

ALTER TABLE users
    ADD COLUMN language_pref ENUM('ar', 'en') NOT NULL DEFAULT 'ar';
