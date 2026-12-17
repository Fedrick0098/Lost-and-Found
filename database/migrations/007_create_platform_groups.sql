-- Internal RUCU platform groups and their report feeds.
CREATE TABLE IF NOT EXISTS platform_groups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(500) NULL,
    course_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_platform_group_name UNIQUE (name),
    CONSTRAINT fk_platform_group_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL,
    CONSTRAINT fk_platform_group_creator FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_platform_groups_course_active (course_id, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS platform_group_members (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_platform_group_member UNIQUE (group_id, user_id),
    CONSTRAINT fk_platform_member_group FOREIGN KEY (group_id) REFERENCES platform_groups(id) ON DELETE CASCADE,
    CONSTRAINT fk_platform_member_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_platform_members_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS platform_group_reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id BIGINT UNSIGNED NOT NULL,
    report_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_platform_group_report UNIQUE (group_id, report_id),
    CONSTRAINT fk_platform_report_group FOREIGN KEY (group_id) REFERENCES platform_groups(id) ON DELETE CASCADE,
    CONSTRAINT fk_platform_report_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
    INDEX idx_platform_group_feed (group_id, created_at)
) ENGINE=InnoDB;
