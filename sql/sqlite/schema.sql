-- ticketsystem (the help desk): its tables on sqlite.
-- Generated from ticketsystemSchema::definition() by bin/php/install.php --write-schema-files with the kernel's
-- schema handler; bin/php/install.php creates the same tables in a running installation.

CREATE TABLE ticketsystem_ticket (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contentobject_id INTEGER(11) NOT NULL DEFAULT '0',
  node_id INTEGER(11) NOT NULL DEFAULT '0',
  number varchar(32) NOT NULL DEFAULT '',
  prefix varchar(16) NOT NULL DEFAULT '',
  year INTEGER(11) NOT NULL DEFAULT '0',
  seq INTEGER(11) NOT NULL DEFAULT '0',
  account_key varchar(64) NOT NULL DEFAULT '',
  opener_id INTEGER(11) NOT NULL DEFAULT '0',
  subject varchar(255) NOT NULL DEFAULT '',
  status varchar(32) NOT NULL DEFAULT '',
  category varchar(64) NOT NULL DEFAULT '',
  priority varchar(32) NOT NULL DEFAULT '',
  subscription_id INTEGER(11) NOT NULL DEFAULT '0',
  post_count INTEGER(11) NOT NULL DEFAULT '0',
  last_post INTEGER(11) NOT NULL DEFAULT '0',
  last_post_by INTEGER(11) NOT NULL DEFAULT '0',
  last_post_staff INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  resolved INTEGER(11) NOT NULL DEFAULT '0',
  closed INTEGER(11) NOT NULL DEFAULT '0',
  priority_rank INTEGER(11) NOT NULL DEFAULT '0',
  assignee_id INTEGER(11) NOT NULL DEFAULT '0',
  assigned INTEGER(11) NOT NULL DEFAULT '0',
  source varchar(16) NOT NULL DEFAULT 'web',
  external_id varchar(64) NOT NULL DEFAULT '',
  sla_level varchar(32) NOT NULL DEFAULT '',
  response_due INTEGER(11) NOT NULL DEFAULT '0',
  resolve_due INTEGER(11) NOT NULL DEFAULT '0',
  responded INTEGER(11) NOT NULL DEFAULT '0',
  paused_since INTEGER(11) NOT NULL DEFAULT '0',
  escalation INTEGER(11) NOT NULL DEFAULT '0',
  escalated INTEGER(11) NOT NULL DEFAULT '0',
  breached INTEGER(11) NOT NULL DEFAULT '0',
  rating INTEGER(11) NOT NULL DEFAULT '0',
  rating_comment varchar(1000) NOT NULL DEFAULT '',
  rated INTEGER(11) NOT NULL DEFAULT '0',
  note_count INTEGER(11) NOT NULL DEFAULT '0',
  attachment_count INTEGER(11) NOT NULL DEFAULT '0',
  merged_into INTEGER(11) NOT NULL DEFAULT '0',
  time_minutes INTEGER(11) NOT NULL DEFAULT '0',
  billable_minutes INTEGER(11) NOT NULL DEFAULT '0',
  project_key varchar(32) NOT NULL DEFAULT ''
);

CREATE  INDEX ticketsystem_ticket_account ON ticketsystem_ticket  ( account_key, status );

CREATE  INDEX ticketsystem_ticket_assignee ON ticketsystem_ticket  ( assignee_id, status );

CREATE  INDEX ticketsystem_ticket_escal ON ticketsystem_ticket  ( escalation, status );

CREATE  UNIQUE INDEX ticketsystem_ticket_number ON ticketsystem_ticket  ( number );

CREATE  UNIQUE INDEX ticketsystem_ticket_object ON ticketsystem_ticket  ( contentobject_id );

CREATE  INDEX ticketsystem_ticket_opener ON ticketsystem_ticket  ( opener_id );

CREATE  INDEX ticketsystem_ticket_project ON ticketsystem_ticket  ( project_key, status );

CREATE  INDEX ticketsystem_ticket_status ON ticketsystem_ticket  ( status, modified );

CREATE TABLE ticketsystem_counter (
  prefix varchar(16) NOT NULL DEFAULT '',
  year INTEGER(11) NOT NULL DEFAULT '0',
  last_value INTEGER(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( prefix, year )
);

CREATE TABLE ticketsystem_note (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  author_id INTEGER(11) NOT NULL DEFAULT '0',
  body longtext DEFAULT NULL,
  created INTEGER(11) NOT NULL DEFAULT '0',
  attachment_count INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_note_ticket ON ticketsystem_note  ( ticket_id );

CREATE TABLE ticketsystem_event (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  actor_id INTEGER(11) NOT NULL DEFAULT '0',
  kind varchar(32) NOT NULL DEFAULT '',
  old_value varchar(255) NOT NULL DEFAULT '',
  new_value varchar(255) NOT NULL DEFAULT '',
  created INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_event_kind ON ticketsystem_event  ( kind, created );

CREATE  INDEX ticketsystem_event_ticket ON ticketsystem_event  ( ticket_id, created );

CREATE TABLE ticketsystem_canned (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title varchar(200) NOT NULL DEFAULT '',
  body longtext DEFAULT NULL,
  category varchar(64) NOT NULL DEFAULT '',
  set_status varchar(32) NOT NULL DEFAULT '',
  set_priority varchar(32) NOT NULL DEFAULT '',
  assign_self INTEGER(11) NOT NULL DEFAULT '0',
  owner_id INTEGER(11) NOT NULL DEFAULT '0',
  created_by INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  use_count INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_canned_owner ON ticketsystem_canned  ( owner_id );

CREATE TABLE ticketsystem_attachment (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  post_id INTEGER(11) NOT NULL DEFAULT '0',
  note_id INTEGER(11) NOT NULL DEFAULT '0',
  uploader_id INTEGER(11) NOT NULL DEFAULT '0',
  name varchar(255) NOT NULL DEFAULT '',
  mime varchar(128) NOT NULL DEFAULT '',
  filesize INTEGER(11) NOT NULL DEFAULT '0',
  sha256 varchar(64) NOT NULL DEFAULT '',
  storage_key varchar(128) NOT NULL DEFAULT '',
  created INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_attachment__ticketsystem_attach_ticket ON ticketsystem_attachment  ( ticket_id );

CREATE TABLE ticketsystem_post (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  object_id INTEGER(11) NOT NULL DEFAULT '0',
  author_id INTEGER(11) NOT NULL DEFAULT '0',
  is_staff INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  body longtext DEFAULT NULL
);

CREATE  UNIQUE INDEX ticketsystem_post_object ON ticketsystem_post  ( object_id );

CREATE  INDEX ticketsystem_post_ticket ON ticketsystem_post  ( ticket_id );

CREATE TABLE ticketsystem_mailin (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  message_key varchar(64) NOT NULL DEFAULT '',
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  user_id INTEGER(11) NOT NULL DEFAULT '0',
  result varchar(32) NOT NULL DEFAULT '',
  created INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  UNIQUE INDEX ticketsystem_mailin_key ON ticketsystem_mailin  ( message_key );

CREATE TABLE ticketsystem_import (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  source varchar(16) NOT NULL DEFAULT '',
  kind varchar(16) NOT NULL DEFAULT '',
  external_id varchar(64) NOT NULL DEFAULT '',
  local_id INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  UNIQUE INDEX ticketsystem_import_ext ON ticketsystem_import  ( source, kind, external_id );

CREATE TABLE ticketsystem_escalation (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  step_key varchar(48) NOT NULL DEFAULT '',
  action varchar(16) NOT NULL DEFAULT '',
  target varchar(16) NOT NULL DEFAULT '',
  percent INTEGER(11) NOT NULL DEFAULT '0',
  level INTEGER(11) NOT NULL DEFAULT '0',
  actor_id INTEGER(11) NOT NULL DEFAULT '0',
  recipients INTEGER(11) NOT NULL DEFAULT '0',
  sent INTEGER(11) NOT NULL DEFAULT '0',
  failed INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_escalation__ticketsystem_escal_created ON ticketsystem_escalation  ( created );

CREATE  UNIQUE INDEX ticketsystem_escalation__ticketsystem_escal_step ON ticketsystem_escalation  ( ticket_id, step_key );

CREATE TABLE ticketsystem_cc (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  email varchar(255) NOT NULL DEFAULT '',
  added_by INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_cc_ticket ON ticketsystem_cc  ( ticket_id );

CREATE TABLE ticketsystem_time (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  post_id INTEGER(11) NOT NULL DEFAULT '0',
  note_id INTEGER(11) NOT NULL DEFAULT '0',
  user_id INTEGER(11) NOT NULL DEFAULT '0',
  minutes INTEGER(11) NOT NULL DEFAULT '0',
  billable INTEGER(11) NOT NULL DEFAULT '0',
  covered varchar(32) NOT NULL DEFAULT '',
  work_date INTEGER(11) NOT NULL DEFAULT '0',
  remark varchar(255) NOT NULL DEFAULT '',
  account_key varchar(64) NOT NULL DEFAULT '',
  created INTEGER(11) NOT NULL DEFAULT '0',
  billed INTEGER(11) NOT NULL DEFAULT '0',
  billing_ref varchar(64) NOT NULL DEFAULT '',
  activity varchar(32) NOT NULL DEFAULT ''
);

CREATE  INDEX ticketsystem_time_activity ON ticketsystem_time  ( activity, work_date );

CREATE  INDEX ticketsystem_time_bill ON ticketsystem_time  ( billable, billed );

CREATE  INDEX ticketsystem_time_ticket ON ticketsystem_time  ( ticket_id );

CREATE  INDEX ticketsystem_time_user ON ticketsystem_time  ( user_id, work_date );

CREATE TABLE ticketsystem_field (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  identifier varchar(29) NOT NULL DEFAULT '',
  name varchar(100) NOT NULL DEFAULT '',
  description varchar(255) NOT NULL DEFAULT '',
  field_type varchar(16) NOT NULL DEFAULT '',
  categories varchar(255) NOT NULL DEFAULT '',
  options longtext DEFAULT NULL,
  required INTEGER(11) NOT NULL DEFAULT '0',
  staff_only INTEGER(11) NOT NULL DEFAULT '0',
  searchable INTEGER(11) NOT NULL DEFAULT '0',
  retired INTEGER(11) NOT NULL DEFAULT '0',
  position INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  modified_by INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  UNIQUE INDEX ticketsystem_field_ident ON ticketsystem_field  ( identifier );

CREATE TABLE ticketsystem_field_value (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  field_id INTEGER(11) NOT NULL DEFAULT '0',
  value_text longtext DEFAULT NULL,
  value_search varchar(255) NOT NULL DEFAULT '',
  value_int INTEGER(11) NOT NULL DEFAULT '0',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  modified_by INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_field_value__ticketsystem_fvalue_field ON ticketsystem_field_value  ( field_id, value_int );

CREATE  UNIQUE INDEX ticketsystem_field_value__ticketsystem_fvalue_unique ON ticketsystem_field_value  ( ticket_id, field_id );

CREATE TABLE ticketsystem_notify (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER(11) NOT NULL DEFAULT '0',
  post_scope varchar(16) NOT NULL DEFAULT '',
  delivery varchar(16) NOT NULL DEFAULT '',
  assign_notice varchar(16) NOT NULL DEFAULT '',
  sla_alerts varchar(16) NOT NULL DEFAULT '',
  modified INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  UNIQUE INDEX ticketsystem_notify_user ON ticketsystem_notify  ( user_id );

CREATE TABLE ticketsystem_digest (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER(11) NOT NULL DEFAULT '0',
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  kind varchar(16) NOT NULL DEFAULT '',
  post_id INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  claimed INTEGER(11) NOT NULL DEFAULT '0',
  run_key varchar(32) NOT NULL DEFAULT '',
  attempts INTEGER(11) NOT NULL DEFAULT '0',
  sent INTEGER(11) NOT NULL DEFAULT '0',
  result varchar(16) NOT NULL DEFAULT ''
);

CREATE  INDEX ticketsystem_digest_due ON ticketsystem_digest  ( sent, user_id );

CREATE  UNIQUE INDEX ticketsystem_digest_item ON ticketsystem_digest  ( user_id, kind, ticket_id, post_id );

CREATE TABLE ticketsystem_cc_refusal (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ticket_id INTEGER(11) NOT NULL DEFAULT '0',
  email_hash varchar(64) NOT NULL DEFAULT '',
  created INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  UNIQUE INDEX ticketsystem_cc_refusal__ticketsystem_ccref_item ON ticketsystem_cc_refusal  ( ticket_id, email_hash );

CREATE TABLE ticketsystem_transition (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  role_id INTEGER(11) NOT NULL DEFAULT '0',
  queue varchar(64) NOT NULL DEFAULT '',
  from_status varchar(32) NOT NULL DEFAULT '',
  to_status varchar(32) NOT NULL DEFAULT '',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  modified_by INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_transition__ticketsystem_trans_queue ON ticketsystem_transition  ( queue );

CREATE  UNIQUE INDEX ticketsystem_transition__ticketsystem_trans_rule ON ticketsystem_transition  ( role_id, queue, from_status, to_status );

CREATE TABLE ticketsystem_field_rule (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  role_id INTEGER(11) NOT NULL DEFAULT '0',
  queue varchar(64) NOT NULL DEFAULT '',
  status varchar(32) NOT NULL DEFAULT '',
  field_key varchar(64) NOT NULL DEFAULT '',
  field_mode varchar(16) NOT NULL DEFAULT '',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  modified_by INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_field_rule__ticketsystem_frule_queue ON ticketsystem_field_rule  ( queue );

CREATE  UNIQUE INDEX ticketsystem_field_rule__ticketsystem_frule_rule ON ticketsystem_field_rule  ( role_id, queue, status, field_key );

CREATE TABLE ticketsystem_query (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  owner_id INTEGER(11) NOT NULL DEFAULT '0',
  name varchar(100) NOT NULL DEFAULT '',
  visibility varchar(16) NOT NULL DEFAULT 'private',
  group_id INTEGER(11) NOT NULL DEFAULT '0',
  in_menu INTEGER(11) NOT NULL DEFAULT '0',
  definition longtext DEFAULT NULL,
  created INTEGER(11) NOT NULL DEFAULT '0',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  modified_by INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX ticketsystem_query_owner ON ticketsystem_query  ( owner_id );

CREATE  INDEX ticketsystem_query_vis ON ticketsystem_query  ( visibility, group_id );

