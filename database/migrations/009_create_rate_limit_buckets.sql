-- Database-backed fixed-window rate limiting for sensitive API actions.
CREATE TABLE rate_limit_buckets (
    bucket_key CHAR(64) NOT NULL PRIMARY KEY,
    scope VARCHAR(60) NOT NULL,
    window_started_at DATETIME NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_rate_limit_scope_window (scope, window_started_at),
    INDEX idx_rate_limit_updated_at (updated_at)
) ENGINE=InnoDB;
