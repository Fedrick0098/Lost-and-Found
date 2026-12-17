-- Admin-managed directory of existing WhatsApp groups.
CREATE TABLE IF NOT EXISTS whatsapp_groups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(500) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_whatsapp_group_name UNIQUE (name),
    CONSTRAINT fk_whatsapp_group_creator FOREIGN KEY (created_by)
        REFERENCES users(id),
    INDEX idx_whatsapp_groups_name (name)
) ENGINE=InnoDB;
