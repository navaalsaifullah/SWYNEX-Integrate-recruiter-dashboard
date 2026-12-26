-- SWYNEX Task 1 seed data (all rows from practice-data.csv are synthetic)

USE `swynex_candidate_workflow`;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE `application_audit_log`;
TRUNCATE TABLE `applications`;
TRUNCATE TABLE `workflow_transition_permissions`;
TRUNCATE TABLE `workflow_transitions`;
TRUNCATE TABLE `workflow_states`;
TRUNCATE TABLE `workflow_roles`;
SET FOREIGN_KEY_CHECKS = 1;

-- Roles from practice-data.csv plus admin for reopening legacy archived rows
INSERT INTO `workflow_roles`
    (`role_code`, `display_name`, `perspective`, `can_submit`, `can_review`, `can_transition`, `description`)
VALUES
    ('owner',     'Owner (Candidate)',   'candidate_side', 1, 0, 1, 'Candidate/application owner. Can submit drafts, accept/decline offers, and withdraw active applications.'),
    ('agent',     'Agent (Proxy)',       'candidate_side', 1, 0, 1, 'Authorized recruiting agent acting on behalf of a candidate. Can submit drafts and withdraw applications.'),
    ('requester', 'Requester',           'candidate_side', 1, 0, 1, 'Internal hiring requester submitting a candidate record. Can submit drafts into the pipeline.'),
    ('recruiter', 'Recruiter (Reviewer)','recruiter_side', 0, 1, 1, 'Assigned recruiter managing screening, shortlisting, interviews, offers, hiring confirmation, and rejections.'),
    ('viewer',    'Viewer (Read-Only)',  'recruiter_side', 0, 1, 0, 'Read-only stakeholder observer. Cannot perform any state transition.'),
    ('admin',     'System Admin',        'system',         0, 1, 1, 'Audited system administrator. May reopen archived legacy records with a mandatory reason.');

-- States (raw pending -> submitted, open -> under_review, closed -> archived)
INSERT INTO `workflow_states`
    (`state_code`, `candidate_label`, `recruiter_label`, `raw_status_bucket`, `sort_order`, `is_initial`, `is_terminal`, `badge_color`, `description`)
VALUES
    ('draft',        'Draft',                  'Not Submitted',          'pending', 10, 1, 0, 'slate',   'Application is being prepared and has not yet entered recruiter review.'),
    ('submitted',    'Application Submitted',  'New / Intake Queue',     'pending', 20, 0, 0, 'blue',    'Mapped from raw status "pending". Waiting for recruiter triage.'),
    ('under_review', 'Under Review',           'Screening in Progress',  'open',    30, 0, 0, 'indigo',  'Mapped from raw status "open". Recruiter is actively evaluating the application.'),
    ('shortlisted',  'Shortlisted',            'Shortlisted',            'open',    40, 0, 0, 'cyan',    'Candidate passed initial screening and is approved for interviews.'),
    ('interview',    'Interview Stage',        'Interview Scheduled',    'open',    50, 0, 0, 'amber',   'Candidate is completing one or more assessment/interview rounds.'),
    ('offer',        'Offer Extended',         'Offer Pending Response', 'open',    60, 0, 0, 'violet',  'Formal offer extended; awaiting candidate acceptance or decline.'),
    ('hired',        'Hired / Offer Accepted', 'Closed - Hired',         'closed',  70, 0, 1, 'emerald', 'Terminal success state: candidate accepted offer and recruiter confirmed.'),
    ('rejected',     'Not Selected',           'Closed - Rejected',      'closed',  80, 0, 1, 'rose',    'Terminal state: recruiter closed application as not selected (reason required).'),
    ('withdrawn',    'Withdrawn',              'Closed - Withdrawn',     'closed',  90, 0, 1, 'orange',  'Terminal state: candidate or authorized agent withdrew the application.'),
    ('archived',     'Closed',                 'Closed (Legacy Import)', 'closed', 100, 0, 1, 'gray',    'Mapped from raw status "closed". Terminal legacy state when exact outcome is unspecified.');

-- 3. Seed Valid Transitions
INSERT INTO `workflow_transitions` (`id`, `from_state`, `to_state`, `action_name`, `requires_reason`, `notes`) VALUES
    (1,  'draft',        'submitted',    'submit_application',  0, 'Enter the recruitment intake queue.'),
    (2,  'draft',        'withdrawn',    'discard_draft',       0, 'Candidate/agent discards draft before submission.'),
    (3,  'submitted',    'under_review', 'start_review',        0, 'Recruiter picks up application for screening.'),
    (4,  'submitted',    'rejected',     'reject_at_intake',    1, 'Recruiter declines at intake (reason required).'),
    (5,  'submitted',    'withdrawn',    'withdraw_application',0, 'Candidate/agent withdraws while pending.'),
    (6,  'under_review', 'shortlisted',  'shortlist_candidate', 0, 'Candidate passes initial screening.'),
    (7,  'under_review', 'rejected',     'reject_in_screening', 1, 'Candidate does not meet role criteria (reason required).'),
    (8,  'under_review', 'withdrawn',    'withdraw_application',0, 'Candidate/agent withdraws during review.'),
    (9,  'shortlisted',  'interview',    'schedule_interview',  0, 'Move candidate to interview stage.'),
    (10, 'shortlisted',  'rejected',     'reject_shortlisted',  1, 'Position filled or candidate declined (reason required).'),
    (11, 'shortlisted',  'withdrawn',    'withdraw_application',0, 'Candidate/agent withdraws before interview.'),
    (12, 'interview',    'offer',        'extend_offer',        0, 'Recruiter extends conditional/final offer.'),
    (13, 'interview',    'rejected',     'reject_post_interview',1,'Recruiter declines after interview feedback (reason required).'),
    (14, 'interview',    'withdrawn',    'withdraw_application',0, 'Candidate/agent withdraws during interviews.'),
    (15, 'offer',        'hired',        'accept_and_hire',     0, 'Candidate accepts offer or recruiter confirms hire.'),
    (16, 'offer',        'rejected',     'rescind_offer',       1, 'Offer rescinded by recruiter (reason required).'),
    (17, 'offer',        'withdrawn',    'decline_offer',       0, 'Candidate/agent declines the extended offer.'),
    (18, 'archived',     'under_review', 'reopen_archived',     1, 'Admin-only audited reopening of legacy closed record.');

-- Role permissions (viewer intentionally has none)
INSERT INTO `workflow_transition_permissions` (`transition_id`, `role_code`) VALUES
    -- draft -> submitted
    (1, 'owner'), (1, 'agent'), (1, 'requester'),
    -- draft -> withdrawn
    (2, 'owner'), (2, 'agent'),
    -- submitted -> under_review
    (3, 'recruiter'),
    -- submitted -> rejected
    (4, 'recruiter'),
    -- submitted -> withdrawn
    (5, 'owner'), (5, 'agent'),
    -- under_review -> shortlisted
    (6, 'recruiter'),
    -- under_review -> rejected
    (7, 'recruiter'),
    -- under_review -> withdrawn
    (8, 'owner'), (8, 'agent'),
    -- shortlisted -> interview
    (9, 'recruiter'),
    -- shortlisted -> rejected
    (10, 'recruiter'),
    -- shortlisted -> withdrawn
    (11, 'owner'), (11, 'agent'),
    -- interview -> offer
    (12, 'recruiter'),
    -- interview -> rejected
    (13, 'recruiter'),
    -- interview -> withdrawn
    (14, 'owner'), (14, 'agent'),
    -- offer -> hired
    (15, 'owner'), (15, 'recruiter'),
    -- offer -> rejected
    (16, 'recruiter'),
    -- offer -> withdrawn
    (17, 'owner'), (17, 'agent'),
    -- archived -> under_review (admin override only)
    (18, 'admin');

-- 5. Seed Exact 24 Synthetic Applications from practice-data.csv
INSERT INTO `applications`
    (`application_id`, `applicant_role`, `reviewer_role`, `raw_status`, `current_state`, `submitted_date_label`, `submitted_day_seq`, `submitted_at`, `data_source`, `is_synthetic`)
VALUES
    ('APPLICATION-0001', 'owner',     'recruiter', 'pending', 'submitted',    'Submitted Date 1', 1, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0002', 'agent',     'viewer',    'pending', 'submitted',    'Submitted Date 2', 2, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0003', 'owner',     'viewer',    'pending', 'submitted',    'Submitted Date 3', 3, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0004', 'requester', 'recruiter', 'closed',  'archived',     'Submitted Date 4', 4, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0005', 'agent',     'viewer',    'closed',  'archived',     'Submitted Date 5', 5, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0006', 'requester', 'recruiter', 'pending', 'submitted',    'Submitted Date 1', 1, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0007', 'owner',     'recruiter', 'closed',  'archived',     'Submitted Date 2', 2, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0008', 'agent',     'recruiter', 'pending', 'submitted',    'Submitted Date 3', 3, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0009', 'agent',     'recruiter', 'pending', 'submitted',    'Submitted Date 4', 4, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0010', 'requester', 'viewer',    'closed',  'archived',     'Submitted Date 5', 5, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0011', 'agent',     'recruiter', 'open',    'under_review', 'Submitted Date 1', 1, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0012', 'owner',     'recruiter', 'closed',  'archived',     'Submitted Date 2', 2, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0013', 'owner',     'recruiter', 'pending', 'submitted',    'Submitted Date 3', 3, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0014', 'requester', 'recruiter', 'pending', 'submitted',    'Submitted Date 4', 4, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0015', 'owner',     'viewer',    'open',    'under_review', 'Submitted Date 5', 5, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0016', 'owner',     'recruiter', 'open',    'under_review', 'Submitted Date 1', 1, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0017', 'owner',     'recruiter', 'open',    'under_review', 'Submitted Date 2', 2, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0018', 'requester', 'recruiter', 'open',    'under_review', 'Submitted Date 3', 3, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0019', 'agent',     'viewer',    'pending', 'submitted',    'Submitted Date 4', 4, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0020', 'requester', 'recruiter', 'open',    'under_review', 'Submitted Date 5', 5, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0021', 'agent',     'viewer',    'pending', 'submitted',    'Submitted Date 1', 1, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0022', 'owner',     'recruiter', 'open',    'under_review', 'Submitted Date 2', 2, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0023', 'agent',     'viewer',    'open',    'under_review', 'Submitted Date 3', 3, NULL, 'practice-data.csv', 1),
    ('APPLICATION-0024', 'owner',     'viewer',    'open',    'under_review', 'Submitted Date 4', 4, NULL, 'practice-data.csv', 1);

-- 6. Seed Initial Import Audit Records (traceable origin-to-state mapping)
INSERT INTO `application_audit_log`
    (`application_id`, `from_state`, `to_state`, `actor_role`, `action_name`, `outcome`, `reason`)
SELECT
    `application_id`,
    NULL,
    `current_state`,
    'admin',
    'initial_import',
    'ALLOWED',
    CONCAT('SYNTHETIC import from practice-data.csv (raw status: ', `raw_status`, ')')
FROM `applications`
ORDER BY `application_id`;
