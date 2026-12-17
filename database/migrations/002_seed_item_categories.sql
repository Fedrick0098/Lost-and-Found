-- Seed categories required by the report submission workflow.
-- Run once against an existing database after the initial schema.

USE lost_and_found;

INSERT IGNORE INTO item_categories (name) VALUES
('Simu na vifaa vya kielektroniki'),
('Nyaraka'),
('Mavazi'),
('Mifuko'),
('Funguo'),
('Vifaa binafsi'),
('Vingine');
