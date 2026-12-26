-- SWYNEX Task 1: Design candidate workflow
-- Schema for MySQL 8.0+ / MariaDB 10.4+
-- Sample rows loaded by seed.sql are synthetic practice data.

CREATE DATABASE IF NOT EXISTS `swynex_candidate_workflow`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `swynex_candidate_workflow`;

-- Drop views first to keep re-imports idempotent
DROP VIEW IF EXISTS `vw_state_summary`;
DROP VIEW IF EXISTS `vw_permission_matrix`;
DROP VIEW IF EXISTS `vw_application_workflow`;

-- Drop tables in reverse FK dependency order
DROP TABLE IF EXISTS `application_audit_log`;
DROP TABLE IF EXISTS `applications`;
DROP TABLE IF EXISTS `workflow_transition_permissions`;
DROP TABLE IF EXISTS `workflow_transitions`;
DROP TABLE IF EXISTS `workflow_states`;
DROP TABLE IF EXISTS `workflow_roles`;

-- 1. Actor / Role Definitions
CREATE TABLE `workflow_roles` (
    `role_code`      VARCHAR(32)  NOT NULL,
    `display_name`   VARCHAR(80)  NOT NULL,
    `perspective`    ENUM('candidate_side', 'recruiter_side', 'system') NOT NULL,
    `can_submit`     TINYINT(1)   NOT NULL DEFAULT 0,
    `can_review`     TINYINT(1)   NOT NULL DEFAULT 0,
    `can_transition` TINYINT(1)   NOT NULL DEFAULT 0,
    `description`    VARCHAR(255) NOT NULL,
    PRIMARY KEY (`role_code`),
    CONSTRAINT `chk_role_code_nonempty` CHECK (CHAR_LENGTH(TRIM(`role_code`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Canonical Workflow States (Dual Candidate / Recruiter Labels)
CREATE TABLE `workflow_states` (
    `state_code`        VARCHAR(32)       NOT NULL,
    `candidate_label`   VARCHAR(80)       NOT NULL,
    `recruiter_label`   VARCHAR(80)       NOT NULL,
    `raw_status_bucket` ENUM('pending', 'open', 'closed') NOT NULL,
    `sort_order`        SMALLINT UNSIGNED NOT NULL,
    `is_initial`        TINYINT(1)        NOT NULL DEFAULT 0,
    `is_terminal`       TINYINT(1)        NOT NULL DEFAULT 0,
    `badge_color`       VARCHAR(24)       NOT NULL DEFAULT 'slate',
    `description`       VARCHAR(255)      NOT NULL,
    PRIMARY KEY (`state_code`),
    UNIQUE KEY `uq_state_sort_order` (`sort_order`),
    CONSTRAINT `chk_state_code_nonempty` CHECK (CHAR_LENGTH(TRIM(`state_code`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Directed State Transitions
CREATE TABLE `workflow_transitions` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `from_state`      VARCHAR(32)  NOT NULL,
    `to_state`        VARCHAR(32)  NOT NULL,
    `action_name`     VARCHAR(64)  NOT NULL,
    `requires_reason` TINYINT(1)   NOT NULL DEFAULT 0,
    `notes`           VARCHAR(255) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_transition_pair` (`from_state`, `to_state`),
    CONSTRAINT `chk_no_self_transition` CHECK (`from_state` <> `to_state`),
    CONSTRAINT `fk_transition_from`
        FOREIGN KEY (`from_state`) REFERENCES `workflow_states` (`state_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_transition_to`
        FOREIGN KEY (`to_state`) REFERENCES `workflow_states` (`state_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Role Permissions per Transition (Data-Driven RBAC Matrix)
CREATE TABLE `workflow_transition_permissions` (
    `transition_id` INT UNSIGNED NOT NULL,
    `role_code`     VARCHAR(32)  NOT NULL,
    PRIMARY KEY (`transition_id`, `role_code`),
    KEY `idx_perm_role` (`role_code`),
    CONSTRAINT `fk_perm_transition`
        FOREIGN KEY (`transition_id`) REFERENCES `workflow_transitions` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_perm_role`
        FOREIGN KEY (`role_code`) REFERENCES `workflow_roles` (`role_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Applications (Mapped from practice-data.csv + synthetic extensions)
CREATE TABLE `applications` (
    `application_id`       VARCHAR(32)      NOT NULL,
    `applicant_role`       VARCHAR(32)      NOT NULL,
    `reviewer_role`        VARCHAR(32)      NOT NULL,
    `raw_status`           ENUM('pending', 'open', 'closed') NOT NULL,
    `current_state`        VARCHAR(32)      NOT NULL,
    `submitted_date_label` VARCHAR(64)      NOT NULL,
    `submitted_day_seq`    TINYINT UNSIGNED NULL,
    `submitted_at`         DATE             NULL COMMENT 'NULL for symbolic placeholders like Submitted Date 1',
    `data_source`          VARCHAR(64)      NOT NULL DEFAULT 'practice-data.csv',
    `is_synthetic`         TINYINT(1)       NOT NULL DEFAULT 1,
    `created_at`           TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`           TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`application_id`),
    KEY `idx_app_state` (`current_state`),
    KEY `idx_app_raw_status` (`raw_status`),
    KEY `idx_app_applicant_role` (`applicant_role`),
    KEY `idx_app_reviewer_role` (`reviewer_role`),
    KEY `idx_app_day_seq` (`submitted_day_seq`),
    CONSTRAINT `chk_app_id_nonempty` CHECK (CHAR_LENGTH(TRIM(`application_id`)) > 0),
    CONSTRAINT `chk_app_id_format` CHECK (`application_id` REGEXP '^APPLICATION-[A-Z0-9-]+$'),
    CONSTRAINT `chk_submitted_label_nonempty` CHECK (CHAR_LENGTH(TRIM(`submitted_date_label`)) > 0),
    CONSTRAINT `chk_day_seq_positive` CHECK (`submitted_day_seq` IS NULL OR `submitted_day_seq` >= 1),
    CONSTRAINT `chk_synthetic_flag` CHECK (`is_synthetic` IN (0, 1)),
    CONSTRAINT `fk_app_applicant_role`
        FOREIGN KEY (`applicant_role`) REFERENCES `workflow_roles` (`role_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_app_reviewer_role`
        FOREIGN KEY (`reviewer_role`) REFERENCES `workflow_roles` (`role_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_app_current_state`
        FOREIGN KEY (`current_state`) REFERENCES `workflow_states` (`state_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Immutable Audit Log of Transitions (Both ALLOWED and DENIED attempts)
CREATE TABLE `application_audit_log` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `application_id` VARCHAR(32)     NOT NULL,
    `from_state`     VARCHAR(32)     NULL,
    `to_state`       VARCHAR(32)     NOT NULL,
    `actor_role`     VARCHAR(32)     NOT NULL,
    `action_name`    VARCHAR(64)     NOT NULL,
    `outcome`        ENUM('ALLOWED', 'DENIED') NOT NULL DEFAULT 'ALLOWED',
    `reason`         VARCHAR(500)    NULL,
    `created_at`     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_app_time` (`application_id`, `created_at`),
    KEY `idx_audit_outcome_time` (`outcome`, `created_at`),
    CONSTRAINT `fk_audit_application`
        FOREIGN KEY (`application_id`) REFERENCES `applications` (`application_id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_audit_from_state`
        FOREIGN KEY (`from_state`) REFERENCES `workflow_states` (`state_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_audit_to_state`
        FOREIGN KEY (`to_state`) REFERENCES `workflow_states` (`state_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_audit_actor_role`
        FOREIGN KEY (`actor_role`) REFERENCES `workflow_roles` (`role_code`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Views for the UI and API

CREATE VIEW `vw_application_workflow` AS
SELECT
    a.`application_id`,
    a.`applicant_role`,
    ar.`display_name`       AS `applicant_role_label`,
    a.`reviewer_role`,
    rr.`display_name`       AS `reviewer_role_label`,
    a.`raw_status`,
    a.`current_state`,
    ws.`candidate_label`,
    ws.`recruiter_label`,
    ws.`is_terminal`,
    ws.`badge_color`,
    a.`submitted_date_label`,
    a.`submitted_day_seq`,
    a.`submitted_at`,
    a.`data_source`,
    a.`is_synthetic`,
    a.`updated_at`
FROM `applications` a
INNER JOIN `workflow_states` ws ON ws.`state_code` = a.`current_state`
INNER JOIN `workflow_roles` ar  ON ar.`role_code` = a.`applicant_role`
INNER JOIN `workflow_roles` rr  ON rr.`role_code` = a.`reviewer_role`;

CREATE VIEW `vw_permission_matrix` AS
SELECT
    wt.`id`              AS `transition_id`,
    wt.`from_state`,
    fs.`candidate_label` AS `from_candidate_label`,
    fs.`recruiter_label` AS `from_recruiter_label`,
    wt.`to_state`,
    ts.`candidate_label` AS `to_candidate_label`,
    ts.`recruiter_label` AS `to_recruiter_label`,
    wt.`action_name`,
    wt.`requires_reason`,
    GROUP_CONCAT(wtp.`role_code` ORDER BY wtp.`role_code` SEPARATOR ', ') AS `allowed_roles`,
    wt.`notes`
FROM `workflow_transitions` wt
INNER JOIN `workflow_states` fs ON fs.`state_code` = wt.`from_state`
INNER JOIN `workflow_states` ts ON ts.`state_code` = wt.`to_state`
LEFT JOIN `workflow_transition_permissions` wtp ON wtp.`transition_id` = wt.`id`
GROUP BY
    wt.`id`, wt.`from_state`, fs.`candidate_label`, fs.`recruiter_label`,
    wt.`to_state`, ts.`candidate_label`, ts.`recruiter_label`,
    wt.`action_name`, wt.`requires_reason`, wt.`notes`
ORDER BY fs.`sort_order`, ts.`sort_order`;

CREATE VIEW `vw_state_summary` AS
SELECT
    ws.`state_code`,
    ws.`candidate_label`,
    ws.`recruiter_label`,
    ws.`raw_status_bucket`,
    ws.`is_terminal`,
    ws.`sort_order`,
    ws.`badge_color`,
    COUNT(a.`application_id`) AS `application_count`
FROM `workflow_states` ws
LEFT JOIN `applications` a ON a.`current_state` = ws.`state_code`
GROUP BY
    ws.`state_code`, ws.`candidate_label`, ws.`recruiter_label`,
    ws.`raw_status_bucket`, ws.`is_terminal`, ws.`sort_order`, ws.`badge_color`
ORDER BY ws.`sort_order`;
