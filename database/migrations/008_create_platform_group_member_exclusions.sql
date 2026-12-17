-- Preserve Admin removals from automatic course-group synchronization.
CREATE TABLE IF NOT EXISTS platform_group_member_exclusions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_platform_group_member_exclusion UNIQUE (group_id, user_id),
    CONSTRAINT fk_platform_exclusion_group FOREIGN KEY (group_id) REFERENCES platform_groups(id) ON DELETE CASCADE,
    CONSTRAINT fk_platform_exclusion_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_platform_exclusions_user (user_id)
) ENGINE=InnoDB;
