-- Additive migration for Study Buddy participants.
-- Back up study_room_booking before running this script.
-- Run once after phase2_advanced_features.sql.
USE study_room_booking;

CREATE TABLE booking_participants (
    participant_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    user_id INT NOT NULL,
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_participant (booking_id, user_id),
    INDEX idx_participant_user (user_id, joined_at),
    CONSTRAINT fk_booking_participants_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_booking_participants_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
