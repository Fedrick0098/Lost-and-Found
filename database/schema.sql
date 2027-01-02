-- University Lost-and-Found Items Management System
-- Initial MySQL schema. Apply to an empty project database.
-- MySQL 8.0+ recommended; InnoDB and utf8mb4 are required.

CREATE DATABASE IF NOT EXISTS lost_and_found
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE lost_and_found;

CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(40) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO roles (name, description) VALUES
('student', 'Ordinary university member'),
('admin', 'System Administrator and Lost-and-Found Officer');

CREATE TABLE courses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    faculty VARCHAR(150) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id BIGINT UNSIGNED NOT NULL,
    course_id BIGINT UNSIGNED NULL,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    phone VARCHAR(30) NULL,
    password_hash VARCHAR(255) NOT NULL,
    account_status ENUM('pending', 'active', 'suspended') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
    CONSTRAINT fk_users_course FOREIGN KEY (course_id) REFERENCES courses(id),
    INDEX idx_users_status (account_status)
) ENGINE=InnoDB;

-- University-wide and course-targeted announcements.
CREATE TABLE announcements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    author_user_id BIGINT UNSIGNED NOT NULL,
    course_id BIGINT UNSIGNED NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_announcements_author FOREIGN KEY (author_user_id) REFERENCES users(id),
    CONSTRAINT fk_announcements_course FOREIGN KEY (course_id) REFERENCES courses(id)
        ON DELETE SET NULL,
    INDEX idx_announcements_course_date (course_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE item_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO item_categories (name) VALUES
('Simu na vifaa vya kielektroniki'),
('Nyaraka'),
('Mavazi'),
('Mifuko'),
('Funguo'),
('Vifaa binafsi'),
('Vingine');

CREATE TABLE reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference_code VARCHAR(24) NOT NULL UNIQUE,
    user_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    report_type ENUM('lost', 'found') NOT NULL,
    item_name VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    colour VARCHAR(60) NULL,
    brand_model VARCHAR(120) NULL,
    distinctive_features TEXT NULL,
    incident_date DATE NOT NULL,
    approximate_time TIME NULL,
    location VARCHAR(180) NOT NULL,
    custody_location VARCHAR(180) NULL,
    status ENUM(
        'submitted', 'under_review', 'possible_match', 'claim_pending',
        'verification_required', 'approved_for_handover',
        'returned', 'rejected', 'archived'
    ) NOT NULL DEFAULT 'submitted',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_reports_category FOREIGN KEY (category_id) REFERENCES item_categories(id),
    INDEX idx_reports_type_status (report_type, status),
    INDEX idx_reports_category_date (category_id, incident_date),
    INDEX idx_reports_location (location)
) ENGINE=InnoDB;


-- Internal course-based groups managed centrally inside the platform.
CREATE TABLE platform_groups (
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

CREATE TABLE platform_group_members (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_platform_group_member UNIQUE (group_id, user_id),
    CONSTRAINT fk_platform_member_group FOREIGN KEY (group_id) REFERENCES platform_groups(id) ON DELETE CASCADE,
    CONSTRAINT fk_platform_member_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_platform_members_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE platform_group_member_exclusions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_platform_group_member_exclusion UNIQUE (group_id, user_id),
    CONSTRAINT fk_platform_exclusion_group FOREIGN KEY (group_id) REFERENCES platform_groups(id) ON DELETE CASCADE,
    CONSTRAINT fk_platform_exclusion_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_platform_exclusions_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE platform_group_reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id BIGINT UNSIGNED NOT NULL,
    report_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_platform_group_report UNIQUE (group_id, report_id),
    CONSTRAINT fk_platform_report_group FOREIGN KEY (group_id) REFERENCES platform_groups(id) ON DELETE CASCADE,
    CONSTRAINT fk_platform_report_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
    INDEX idx_platform_group_feed (group_id, created_at)
) ENGINE=InnoDB;

-- Confidential ownership evidence is deliberately isolated from ordinary report data.
CREATE TABLE private_ownership_clues (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lost_report_id BIGINT UNSIGNED NOT NULL UNIQUE,
    clue_ciphertext TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_clues_lost_report FOREIGN KEY (lost_report_id) REFERENCES reports(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE report_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id BIGINT UNSIGNED NOT NULL,
    storage_path VARCHAR(500) NULL,
    file_data MEDIUMBLOB NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_attachments_report FOREIGN KEY (report_id) REFERENCES reports(id)
        ON DELETE CASCADE,
    INDEX idx_attachments_report (report_id)
) ENGINE=InnoDB;

CREATE TABLE matches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lost_report_id BIGINT UNSIGNED NOT NULL,
    found_report_id BIGINT UNSIGNED NOT NULL,
    score DECIMAL(5,2) NOT NULL,
    reasons JSON NOT NULL,
    review_status ENUM('suggested', 'officer_review', 'dismissed', 'claim_opened', 'confirmed')
        NOT NULL DEFAULT 'suggested',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_matches_lost FOREIGN KEY (lost_report_id) REFERENCES reports(id),
    CONSTRAINT fk_matches_found FOREIGN KEY (found_report_id) REFERENCES reports(id),
    CONSTRAINT uq_report_pair UNIQUE (lost_report_id, found_report_id),
    CONSTRAINT chk_match_score CHECK (score >= 0 AND score <= 100),
    INDEX idx_matches_review_score (review_status, score)
) ENGINE=InnoDB;

CREATE TABLE claims (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    match_id BIGINT UNSIGNED NOT NULL,
    claimant_user_id BIGINT UNSIGNED NOT NULL,
    message TEXT NULL,
    status ENUM('pending', 'more_information_required', 'approved', 'rejected')
        NOT NULL DEFAULT 'pending',
    decision_reason TEXT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_claims_match FOREIGN KEY (match_id) REFERENCES matches(id),
    CONSTRAINT fk_claims_user FOREIGN KEY (claimant_user_id) REFERENCES users(id),
    CONSTRAINT fk_claims_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
    INDEX idx_claims_status (status)
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(60) NOT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    related_report_id BIGINT UNSIGNED NULL,
    related_claim_id BIGINT UNSIGNED NULL,
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_notifications_report FOREIGN KEY (related_report_id) REFERENCES reports(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_notifications_claim FOREIGN KEY (related_claim_id) REFERENCES claims(id)
        ON DELETE SET NULL,
    INDEX idx_notifications_user_read (user_id, read_at, created_at)
) ENGINE=InnoDB;

CREATE TABLE rate_limit_buckets (
    bucket_key CHAR(64) NOT NULL PRIMARY KEY,
    scope VARCHAR(60) NOT NULL,
    window_started_at DATETIME NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_rate_limit_scope_window (scope, window_started_at),
    INDEX idx_rate_limit_updated_at (updated_at)
) ENGINE=InnoDB;

CREATE TABLE handovers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    claim_id BIGINT UNSIGNED NOT NULL UNIQUE,
    officer_id BIGINT UNSIGNED NOT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    handed_over_at DATETIME NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_handovers_claim FOREIGN KEY (claim_id) REFERENCES claims(id),
    CONSTRAINT fk_handovers_officer FOREIGN KEY (officer_id) REFERENCES users(id),
    CONSTRAINT fk_handovers_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE case_activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    details TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_activity_report FOREIGN KEY (report_id) REFERENCES reports(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_activity_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
        ON DELETE SET NULL,
    INDEX idx_activity_report_date (report_id, created_at)
) ENGINE=InnoDB;


-- Administrative actions are logged separately from report-case activity.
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


-- Admin-managed directory of existing WhatsApp groups.
CREATE TABLE whatsapp_groups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(500) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_whatsapp_group_name UNIQUE (name),
    CONSTRAINT fk_whatsapp_group_creator FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_whatsapp_groups_name (name)
) ENGINE=InnoDB;


-- Admin-confirmed manual WhatsApp shares; this does not represent provider delivery.
CREATE TABLE whatsapp_share_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id BIGINT UNSIGNED NOT NULL,
    admin_user_id BIGINT UNSIGNED NOT NULL,
    destination_group VARCHAR(120) NOT NULL,
    shared_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_whatsapp_share_report FOREIGN KEY (report_id) REFERENCES reports(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_whatsapp_share_admin FOREIGN KEY (admin_user_id) REFERENCES users(id),
    INDEX idx_whatsapp_share_report_date (report_id, shared_at),
    INDEX idx_whatsapp_share_admin_date (admin_user_id, shared_at)
) ENGINE=InnoDB;


-- Admin-managed application settings; setting_value stores validated JSON by domain.
CREATE TABLE system_settings (
    setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
    setting_value JSON NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_system_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(id),
    INDEX idx_system_settings_updated_at (updated_at)
) ENGINE=InnoDB;
