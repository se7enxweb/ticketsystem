-- ticketsystem (the help desk): its tables on mysql.
-- Generated from ticketsystemSchema::definition() by bin/php/install.php --write-schema-files with the kernel's
-- schema handler; bin/php/install.php creates the same tables in a running installation.

CREATE TABLE ticketsystem_ticket (
  id int(11) NOT NULL AUTO_INCREMENT,
  contentobject_id int(11) NOT NULL DEFAULT '0',
  node_id int(11) NOT NULL DEFAULT '0',
  number varchar(32) NOT NULL DEFAULT '',
  prefix varchar(16) NOT NULL DEFAULT '',
  year int(11) NOT NULL DEFAULT '0',
  seq int(11) NOT NULL DEFAULT '0',
  account_key varchar(64) NOT NULL DEFAULT '',
  opener_id int(11) NOT NULL DEFAULT '0',
  subject varchar(255) NOT NULL DEFAULT '',
  status varchar(32) NOT NULL DEFAULT '',
  category varchar(64) NOT NULL DEFAULT '',
  priority varchar(32) NOT NULL DEFAULT '',
  subscription_id int(11) NOT NULL DEFAULT '0',
  post_count int(11) NOT NULL DEFAULT '0',
  last_post int(11) NOT NULL DEFAULT '0',
  last_post_by int(11) NOT NULL DEFAULT '0',
  last_post_staff int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  modified int(11) NOT NULL DEFAULT '0',
  resolved int(11) NOT NULL DEFAULT '0',
  closed int(11) NOT NULL DEFAULT '0',
  priority_rank int(11) NOT NULL DEFAULT '0',
  assignee_id int(11) NOT NULL DEFAULT '0',
  assigned int(11) NOT NULL DEFAULT '0',
  source varchar(16) NOT NULL DEFAULT 'web',
  external_id varchar(64) NOT NULL DEFAULT '',
  sla_level varchar(32) NOT NULL DEFAULT '',
  response_due int(11) NOT NULL DEFAULT '0',
  resolve_due int(11) NOT NULL DEFAULT '0',
  responded int(11) NOT NULL DEFAULT '0',
  paused_since int(11) NOT NULL DEFAULT '0',
  escalation int(11) NOT NULL DEFAULT '0',
  escalated int(11) NOT NULL DEFAULT '0',
  breached int(11) NOT NULL DEFAULT '0',
  rating int(11) NOT NULL DEFAULT '0',
  rating_comment varchar(1000) NOT NULL DEFAULT '',
  rated int(11) NOT NULL DEFAULT '0',
  note_count int(11) NOT NULL DEFAULT '0',
  attachment_count int(11) NOT NULL DEFAULT '0',
  merged_into int(11) NOT NULL DEFAULT '0',
  time_minutes int(11) NOT NULL DEFAULT '0',
  billable_minutes int(11) NOT NULL DEFAULT '0',
  project_key varchar(32) NOT NULL DEFAULT '',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_ticket_number ( number ),
  UNIQUE KEY ticketsystem_ticket_object ( contentobject_id ),
  KEY ticketsystem_ticket_account ( account_key, status ),
  KEY ticketsystem_ticket_opener ( opener_id ),
  KEY ticketsystem_ticket_status ( status, modified ),
  KEY ticketsystem_ticket_assignee ( assignee_id, status ),
  KEY ticketsystem_ticket_escal ( escalation, status ),
  KEY ticketsystem_ticket_project ( project_key, status )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_counter (
  prefix varchar(16) NOT NULL DEFAULT '',
  year int(11) NOT NULL DEFAULT '0',
  last_value int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( prefix, year )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_note (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  author_id int(11) NOT NULL DEFAULT '0',
  body longtext DEFAULT NULL,
  created int(11) NOT NULL DEFAULT '0',
  attachment_count int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  KEY ticketsystem_note_ticket ( ticket_id )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_event (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  actor_id int(11) NOT NULL DEFAULT '0',
  kind varchar(32) NOT NULL DEFAULT '',
  old_value varchar(255) NOT NULL DEFAULT '',
  new_value varchar(255) NOT NULL DEFAULT '',
  created int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  KEY ticketsystem_event_ticket ( ticket_id, created ),
  KEY ticketsystem_event_kind ( kind, created )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_canned (
  id int(11) NOT NULL AUTO_INCREMENT,
  title varchar(200) NOT NULL DEFAULT '',
  body longtext DEFAULT NULL,
  category varchar(64) NOT NULL DEFAULT '',
  set_status varchar(32) NOT NULL DEFAULT '',
  set_priority varchar(32) NOT NULL DEFAULT '',
  assign_self int(11) NOT NULL DEFAULT '0',
  owner_id int(11) NOT NULL DEFAULT '0',
  created_by int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  modified int(11) NOT NULL DEFAULT '0',
  use_count int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  KEY ticketsystem_canned_owner ( owner_id )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_attachment (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  post_id int(11) NOT NULL DEFAULT '0',
  note_id int(11) NOT NULL DEFAULT '0',
  uploader_id int(11) NOT NULL DEFAULT '0',
  name varchar(255) NOT NULL DEFAULT '',
  mime varchar(128) NOT NULL DEFAULT '',
  filesize int(11) NOT NULL DEFAULT '0',
  sha256 varchar(64) NOT NULL DEFAULT '',
  storage_key varchar(128) NOT NULL DEFAULT '',
  created int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  KEY ticketsystem_attach_ticket ( ticket_id )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_post (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  object_id int(11) NOT NULL DEFAULT '0',
  author_id int(11) NOT NULL DEFAULT '0',
  is_staff int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  body longtext DEFAULT NULL,
  PRIMARY KEY ( id ),
  KEY ticketsystem_post_ticket ( ticket_id ),
  UNIQUE KEY ticketsystem_post_object ( object_id )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_mailin (
  id int(11) NOT NULL AUTO_INCREMENT,
  message_key varchar(64) NOT NULL DEFAULT '',
  ticket_id int(11) NOT NULL DEFAULT '0',
  user_id int(11) NOT NULL DEFAULT '0',
  result varchar(32) NOT NULL DEFAULT '',
  created int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_mailin_key ( message_key )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_import (
  id int(11) NOT NULL AUTO_INCREMENT,
  source varchar(16) NOT NULL DEFAULT '',
  kind varchar(16) NOT NULL DEFAULT '',
  external_id varchar(64) NOT NULL DEFAULT '',
  local_id int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_import_ext ( source, kind, external_id )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_escalation (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  step_key varchar(48) NOT NULL DEFAULT '',
  action varchar(16) NOT NULL DEFAULT '',
  target varchar(16) NOT NULL DEFAULT '',
  percent int(11) NOT NULL DEFAULT '0',
  level int(11) NOT NULL DEFAULT '0',
  actor_id int(11) NOT NULL DEFAULT '0',
  recipients int(11) NOT NULL DEFAULT '0',
  sent int(11) NOT NULL DEFAULT '0',
  failed int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_escal_step ( ticket_id, step_key ),
  KEY ticketsystem_escal_created ( created )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_cc (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  email varchar(255) NOT NULL DEFAULT '',
  added_by int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  KEY ticketsystem_cc_ticket ( ticket_id )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_time (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  post_id int(11) NOT NULL DEFAULT '0',
  note_id int(11) NOT NULL DEFAULT '0',
  user_id int(11) NOT NULL DEFAULT '0',
  minutes int(11) NOT NULL DEFAULT '0',
  billable int(11) NOT NULL DEFAULT '0',
  covered varchar(32) NOT NULL DEFAULT '',
  work_date int(11) NOT NULL DEFAULT '0',
  remark varchar(255) NOT NULL DEFAULT '',
  account_key varchar(64) NOT NULL DEFAULT '',
  created int(11) NOT NULL DEFAULT '0',
  billed int(11) NOT NULL DEFAULT '0',
  billing_ref varchar(64) NOT NULL DEFAULT '',
  activity varchar(32) NOT NULL DEFAULT '',
  PRIMARY KEY ( id ),
  KEY ticketsystem_time_ticket ( ticket_id ),
  KEY ticketsystem_time_user ( user_id, work_date ),
  KEY ticketsystem_time_bill ( billable, billed ),
  KEY ticketsystem_time_activity ( activity, work_date )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_field (
  id int(11) NOT NULL AUTO_INCREMENT,
  identifier varchar(29) NOT NULL DEFAULT '',
  name varchar(100) NOT NULL DEFAULT '',
  description varchar(255) NOT NULL DEFAULT '',
  field_type varchar(16) NOT NULL DEFAULT '',
  categories varchar(255) NOT NULL DEFAULT '',
  options longtext DEFAULT NULL,
  required int(11) NOT NULL DEFAULT '0',
  staff_only int(11) NOT NULL DEFAULT '0',
  searchable int(11) NOT NULL DEFAULT '0',
  retired int(11) NOT NULL DEFAULT '0',
  position int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  modified int(11) NOT NULL DEFAULT '0',
  modified_by int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_field_ident ( identifier )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_field_value (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  field_id int(11) NOT NULL DEFAULT '0',
  value_text longtext DEFAULT NULL,
  value_search varchar(255) NOT NULL DEFAULT '',
  value_int int(11) NOT NULL DEFAULT '0',
  modified int(11) NOT NULL DEFAULT '0',
  modified_by int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_fvalue_unique ( ticket_id, field_id ),
  KEY ticketsystem_fvalue_field ( field_id, value_int )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_notify (
  id int(11) NOT NULL AUTO_INCREMENT,
  user_id int(11) NOT NULL DEFAULT '0',
  post_scope varchar(16) NOT NULL DEFAULT '',
  delivery varchar(16) NOT NULL DEFAULT '',
  assign_notice varchar(16) NOT NULL DEFAULT '',
  sla_alerts varchar(16) NOT NULL DEFAULT '',
  modified int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_notify_user ( user_id )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_digest (
  id int(11) NOT NULL AUTO_INCREMENT,
  user_id int(11) NOT NULL DEFAULT '0',
  ticket_id int(11) NOT NULL DEFAULT '0',
  kind varchar(16) NOT NULL DEFAULT '',
  post_id int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  claimed int(11) NOT NULL DEFAULT '0',
  run_key varchar(32) NOT NULL DEFAULT '',
  attempts int(11) NOT NULL DEFAULT '0',
  sent int(11) NOT NULL DEFAULT '0',
  result varchar(16) NOT NULL DEFAULT '',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_digest_item ( user_id, kind, ticket_id, post_id ),
  KEY ticketsystem_digest_due ( sent, user_id )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_cc_refusal (
  id int(11) NOT NULL AUTO_INCREMENT,
  ticket_id int(11) NOT NULL DEFAULT '0',
  email_hash varchar(64) NOT NULL DEFAULT '',
  created int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_ccref_item ( ticket_id, email_hash )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_transition (
  id int(11) NOT NULL AUTO_INCREMENT,
  role_id int(11) NOT NULL DEFAULT '0',
  queue varchar(64) NOT NULL DEFAULT '',
  from_status varchar(32) NOT NULL DEFAULT '',
  to_status varchar(32) NOT NULL DEFAULT '',
  modified int(11) NOT NULL DEFAULT '0',
  modified_by int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_trans_rule ( role_id, queue, from_status, to_status ),
  KEY ticketsystem_trans_queue ( queue )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_field_rule (
  id int(11) NOT NULL AUTO_INCREMENT,
  role_id int(11) NOT NULL DEFAULT '0',
  queue varchar(64) NOT NULL DEFAULT '',
  status varchar(32) NOT NULL DEFAULT '',
  field_key varchar(64) NOT NULL DEFAULT '',
  field_mode varchar(16) NOT NULL DEFAULT '',
  modified int(11) NOT NULL DEFAULT '0',
  modified_by int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY ticketsystem_frule_rule ( role_id, queue, status, field_key ),
  KEY ticketsystem_frule_queue ( queue )
) ENGINE=InnoDB;

CREATE TABLE ticketsystem_query (
  id int(11) NOT NULL AUTO_INCREMENT,
  owner_id int(11) NOT NULL DEFAULT '0',
  name varchar(100) NOT NULL DEFAULT '',
  visibility varchar(16) NOT NULL DEFAULT 'private',
  group_id int(11) NOT NULL DEFAULT '0',
  in_menu int(11) NOT NULL DEFAULT '0',
  definition longtext DEFAULT NULL,
  created int(11) NOT NULL DEFAULT '0',
  modified int(11) NOT NULL DEFAULT '0',
  modified_by int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  KEY ticketsystem_query_owner ( owner_id ),
  KEY ticketsystem_query_vis ( visibility, group_id )
) ENGINE=InnoDB;

