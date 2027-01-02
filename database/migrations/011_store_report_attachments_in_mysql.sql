-- Store report attachments in MySQL for deployments with ephemeral or
-- read-only application filesystems.
ALTER TABLE report_attachments
    MODIFY storage_path VARCHAR(500) NULL,
    ADD COLUMN file_data MEDIUMBLOB NULL AFTER storage_path;
