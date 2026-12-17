-- Add audit history for administrator account-management actions.
-- Run once against an existing database created before this table was added.

USE lost_and_found;

CREATE TABLE admin_activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    target_user_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(80) NOT NULL,
    details JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_admin_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id),
    CONSTRAINT fk_admin_logs_target FOREIGN KEY (target_user_id) REFERENCES users(id),
    INDEX idx_admin_logs_actor_date (actor_user_id, created_at),
    INDEX idx_admin_logs_target_date (target_user_id, created_at)
) ENGINE=InnoDB;
