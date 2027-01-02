-- Course-targeted announcements and in-app delivery.
-- Apply once to an existing lost_and_found database.

USE lost_and_found;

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
