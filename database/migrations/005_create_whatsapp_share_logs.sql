-- Track WhatsApp shares that an Admin confirms were manually sent.
-- This is an audit record, not proof of delivery from WhatsApp.
CREATE TABLE IF NOT EXISTS whatsapp_share_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id BIGINT UNSIGNED NOT NULL,
    admin_user_id BIGINT UNSIGNED NOT NULL,
    destination_group VARCHAR(120) NOT NULL,
    shared_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_whatsapp_share_report FOREIGN KEY (report_id)
        REFERENCES reports(id) ON DELETE CASCADE,
    CONSTRAINT fk_whatsapp_share_admin FOREIGN KEY (admin_user_id)
        REFERENCES users(id),
    INDEX idx_whatsapp_share_report_date (report_id, shared_at),
    INDEX idx_whatsapp_share_admin_date (admin_user_id, shared_at)
) ENGINE=InnoDB;
