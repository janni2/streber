-- PostgreSQL structure of streber v0.0971
--
-- {prefix} is replaced by the installer.
-- Dates which are not set are stored as -infinity (0000-00-00 in MySQL), see db/db_pgsql_class.php

-- names compare and sort case-insensitive, like with the default collation of MySQL
CREATE EXTENSION IF NOT EXISTS citext;

CREATE OR REPLACE FUNCTION unix_timestamp(t timestamp) RETURNS bigint
LANGUAGE sql IMMUTABLE STRICT AS $$
    SELECT CASE WHEN isfinite(t) THEN floor(extract(epoch FROM t))::bigint ELSE 0 END
$$;

-- replacement of MATCH (columns) AGAINST ('some words*' IN BOOLEAN MODE):
-- matches if any of the words is found, a trailing * searches for the beginning of a word
CREATE OR REPLACE FUNCTION streber_match(search text, VARIADIC contents text[]) RETURNS boolean
LANGUAGE sql STABLE AS $$
    SELECT COALESCE(
        to_tsvector('simple', array_to_string(contents, ' ')) @@ (
            SELECT string_agg(quote_literal(w[1]) || CASE WHEN w[2] = '*' THEN ':*' ELSE '' END, ' | ')::tsquery
            FROM regexp_matches(lower(search), '(\w+)(\*?)', 'g') AS w
        ), false)
$$;

CREATE TABLE "{prefix}comment" (
  "id" integer NOT NULL DEFAULT 0,
  "name" citext NOT NULL DEFAULT '',
  "occasion" smallint NOT NULL DEFAULT 1,
  "time" timestamp(0) NOT NULL DEFAULT '-infinity',
  "person" integer NOT NULL DEFAULT 0,
  "comment" integer NOT NULL DEFAULT 0,
  "effort" integer NOT NULL DEFAULT 0,
  "file" integer NOT NULL DEFAULT 0,
  "starts_discussion" smallint NOT NULL DEFAULT 0,
  "description" text,
  "task" integer NOT NULL DEFAULT 0,
  "view_collapsed" smallint NOT NULL DEFAULT 0,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}comment_comment_idx" ON "{prefix}comment" ("comment");
CREATE INDEX "{prefix}comment_task_idx" ON "{prefix}comment" ("task");

CREATE TABLE "{prefix}company" (
  "id" integer NOT NULL DEFAULT 0,
  "name" citext NOT NULL DEFAULT '',
  "tagline" citext NOT NULL DEFAULT '',
  "short" citext NOT NULL DEFAULT '',
  "phone" citext NOT NULL DEFAULT '',
  "fax" citext NOT NULL DEFAULT '',
  "street" citext NOT NULL DEFAULT '',
  "zipcode" citext NOT NULL DEFAULT '',
  "homepage" citext NOT NULL DEFAULT '',
  "intranet" citext NOT NULL DEFAULT '',
  "email" citext NOT NULL DEFAULT '',
  "comments" text,
  "state" smallint NOT NULL DEFAULT 1,
  "category" smallint NOT NULL DEFAULT 0,
  "pub_level" smallint NOT NULL DEFAULT 0,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}company_state_idx" ON "{prefix}company" ("state");
CREATE INDEX "{prefix}company_pub_level_idx" ON "{prefix}company" ("pub_level");

CREATE TABLE "{prefix}db" (
  "id" integer NOT NULL DEFAULT 0,
  "version" citext NOT NULL DEFAULT '',
  "created" timestamp(0) NOT NULL DEFAULT '-infinity',
  "updated" timestamp(0),
  "version_streber_required" citext NOT NULL DEFAULT ''
);

CREATE TABLE "{prefix}effort" (
  "id" integer NOT NULL DEFAULT 0,
  "name" citext NOT NULL DEFAULT '',
  "time_start" timestamp(0),
  "time_end" timestamp(0),
  "person" integer NOT NULL DEFAULT 0,
  "project" integer NOT NULL DEFAULT 0,
  "description" text NOT NULL DEFAULT '',
  "task" integer NOT NULL DEFAULT 0,
  "as_duration" smallint NOT NULL DEFAULT 0,
  "status" smallint NOT NULL DEFAULT 1,
  "billing" integer NOT NULL DEFAULT 0,
  "productivity" integer NOT NULL DEFAULT 3,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}effort_project_idx" ON "{prefix}effort" ("project");
CREATE INDEX "{prefix}effort_task_idx" ON "{prefix}effort" ("task");
CREATE INDEX "{prefix}effort_time_start_idx" ON "{prefix}effort" ("time_start");
CREATE INDEX "{prefix}effort_time_end_idx" ON "{prefix}effort" ("time_end");

CREATE TABLE "{prefix}employment" (
  "id" integer NOT NULL DEFAULT 0,
  "person" integer NOT NULL DEFAULT 0,
  "company" integer NOT NULL DEFAULT 0,
  "comment" citext NOT NULL DEFAULT '',
  "pub_level" smallint NOT NULL DEFAULT 0,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}employment_person_idx" ON "{prefix}employment" ("person");
CREATE INDEX "{prefix}employment_company_idx" ON "{prefix}employment" ("company");
CREATE INDEX "{prefix}employment_pub_level_idx" ON "{prefix}employment" ("pub_level");

CREATE TABLE "{prefix}file" (
  "id" integer NOT NULL DEFAULT 0,
  "name" citext NOT NULL DEFAULT '',
  "mimetype" citext NOT NULL DEFAULT '',
  "status" smallint NOT NULL DEFAULT 0,
  "org_filename" citext NOT NULL DEFAULT '',
  "tmp_filename" citext NOT NULL DEFAULT '',
  "tmp_dir" citext NOT NULL DEFAULT '',
  "filesize" integer NOT NULL DEFAULT 0,
  "version" integer NOT NULL DEFAULT 0,
  "parent_item" integer NOT NULL DEFAULT 0,
  "org_file" integer NOT NULL DEFAULT 0,
  "is_image" smallint NOT NULL DEFAULT 0,
  "is_latest" smallint NOT NULL DEFAULT 0,
  "thumbnail" citext NOT NULL DEFAULT '',
  "description" text NOT NULL DEFAULT '',
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}file_parent_item_idx" ON "{prefix}file" ("parent_item");
CREATE INDEX "{prefix}file_is_latest_idx" ON "{prefix}file" ("is_latest");

CREATE TABLE "{prefix}issue" (
  "id" integer NOT NULL DEFAULT 0,
  "task" integer NOT NULL DEFAULT 0,
  "reproducibility" smallint NOT NULL DEFAULT 0,
  "severity" smallint NOT NULL DEFAULT 0,
  "plattform" citext NOT NULL DEFAULT '',
  "os" citext NOT NULL DEFAULT '',
  "version" citext NOT NULL DEFAULT '',
  "production_build" citext NOT NULL DEFAULT '',
  "steps_to_reproduce" text,
  "expected_result" text,
  "suggested_solution" text,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}issue_task_idx" ON "{prefix}issue" ("task");

CREATE TABLE "{prefix}item" (
  "id" serial,
  "pub_level" smallint NOT NULL DEFAULT 4,
  "type" smallint NOT NULL DEFAULT 0,
  "created" timestamp(0) NOT NULL DEFAULT '-infinity',
  "modified" timestamp(0) NOT NULL DEFAULT '-infinity',
  "deleted" timestamp(0) NOT NULL DEFAULT '-infinity',
  "created_by" integer NOT NULL DEFAULT 0,
  "modified_by" integer NOT NULL DEFAULT 0,
  "deleted_by" integer NOT NULL DEFAULT 0,
  "project" integer NOT NULL DEFAULT 0,
  "state" smallint NOT NULL DEFAULT 1,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}item_type_idx" ON "{prefix}item" ("type");
CREATE INDEX "{prefix}item_project_idx" ON "{prefix}item" ("project");
CREATE INDEX "{prefix}item_state_idx" ON "{prefix}item" ("state");

CREATE TABLE "{prefix}itemchange" (
  "id" serial,
  "item" integer NOT NULL DEFAULT 0,
  "modified_by" integer NOT NULL DEFAULT 0,
  "modified" timestamp(0) NOT NULL DEFAULT '-infinity',
  "field" citext NOT NULL DEFAULT '',
  "value_old" text NOT NULL DEFAULT '',
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}itemchange_item_modified_by_idx" ON "{prefix}itemchange" ("item", "modified_by");
CREATE INDEX "{prefix}itemchange_modified_idx" ON "{prefix}itemchange" ("modified");

CREATE TABLE "{prefix}itemperson" (
  "id" serial,
  "person" integer NOT NULL DEFAULT 0,
  "item" integer NOT NULL DEFAULT 0,
  "viewed" smallint NOT NULL DEFAULT 0,
  "viewed_last" timestamp(0) NOT NULL DEFAULT '-infinity',
  "view_count" integer NOT NULL DEFAULT 1,
  "notify_if_unchanged" integer NOT NULL DEFAULT 0,
  "is_bookmark" smallint NOT NULL DEFAULT 0,
  "notify_on_change" smallint NOT NULL DEFAULT 0,
  "notify_date" timestamp(0) NOT NULL DEFAULT '-infinity',
  "comment" text,
  "created" timestamp(0) NOT NULL DEFAULT '-infinity',
  "feedback_requested_by" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}itemperson_item_person_idx" ON "{prefix}itemperson" ("item", "person");
CREATE INDEX "{prefix}itemperson_feedback_requested_by_idx" ON "{prefix}itemperson" ("feedback_requested_by");

CREATE TABLE "{prefix}person" (
  "id" integer NOT NULL DEFAULT 0,
  "state" smallint NOT NULL DEFAULT 1,
  "name" citext NOT NULL DEFAULT '',
  "nickname" citext NOT NULL DEFAULT '',
  "tagline" citext NOT NULL DEFAULT '',
  "mobile_phone" citext NOT NULL DEFAULT '',
  "personal_phone" citext NOT NULL DEFAULT '',
  "personal_fax" citext NOT NULL DEFAULT '',
  "personal_email" citext NOT NULL DEFAULT '',
  "personal_street" citext NOT NULL DEFAULT '',
  "personal_zipcode" citext NOT NULL DEFAULT '',
  "personal_homepage" citext NOT NULL DEFAULT '',
  "office_phone" citext NOT NULL DEFAULT '',
  "office_fax" citext NOT NULL DEFAULT '',
  "office_email" citext NOT NULL DEFAULT '',
  "office_street" citext NOT NULL DEFAULT '',
  "office_zipcode" citext NOT NULL DEFAULT '',
  "office_homepage" citext NOT NULL DEFAULT '',
  "description" text,
  "password" text NOT NULL DEFAULT '',
  "security_question" citext NOT NULL DEFAULT '',
  "security_answer" text NOT NULL DEFAULT '',
  "user_rights" integer NOT NULL DEFAULT 0,
  "cookie_string" text NOT NULL DEFAULT '',
  "ip_address" citext NOT NULL DEFAULT '',
  "can_login" smallint NOT NULL DEFAULT 0,
  "last_login" timestamp(0) NOT NULL DEFAULT '-infinity',
  "last_logout" timestamp(0) NOT NULL DEFAULT '-infinity',
  "user_level_view" smallint NOT NULL DEFAULT 0,
  "user_level_create" smallint NOT NULL DEFAULT 0,
  "user_level_edit" smallint NOT NULL DEFAULT 0,
  "user_level_reduce" smallint NOT NULL DEFAULT 0,
  "pub_level" smallint NOT NULL DEFAULT 0,
  "color" citext NOT NULL DEFAULT '000000',
  "profile" smallint NOT NULL DEFAULT 0,
  "theme" smallint NOT NULL DEFAULT 0,
  "identifier" text,
  "birthdate" date NOT NULL DEFAULT '-infinity',
  "show_tasks_at_home" smallint NOT NULL DEFAULT 1,
  "date_highlight_changes" timestamp(0) NOT NULL DEFAULT '-infinity',
  "language" citext NOT NULL DEFAULT '',
  "settings" integer NOT NULL DEFAULT 0,
  "notification_last" timestamp(0) NOT NULL DEFAULT '-infinity',
  "notification_period" smallint NOT NULL DEFAULT 7,
  "time_offset" integer NOT NULL DEFAULT 0,
  "category" smallint NOT NULL DEFAULT 0,
  "time_zone" double precision DEFAULT 25,
  "salary_per_hour" double precision NOT NULL DEFAULT 0,
  "ldap" smallint NOT NULL DEFAULT 0,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}person_state_idx" ON "{prefix}person" ("state");
CREATE INDEX "{prefix}person_nickname_idx" ON "{prefix}person" ("nickname");
CREATE INDEX "{prefix}person_cookie_string_idx" ON "{prefix}person" ("cookie_string");
CREATE INDEX "{prefix}person_can_login_idx" ON "{prefix}person" ("can_login");
CREATE INDEX "{prefix}person_pub_level_idx" ON "{prefix}person" ("pub_level");

CREATE TABLE "{prefix}project" (
  "id" integer NOT NULL DEFAULT 0,
  "state" integer NOT NULL DEFAULT 1,
  "name" citext NOT NULL DEFAULT '',
  "short" citext NOT NULL DEFAULT '',
  "wikipage" citext NOT NULL DEFAULT '',
  "projectpage" citext NOT NULL DEFAULT '',
  "date_start" date NOT NULL DEFAULT '-infinity',
  "date_closed" date NOT NULL DEFAULT '-infinity',
  "company" integer NOT NULL DEFAULT 0,
  "status" smallint NOT NULL DEFAULT 0,
  "prio" smallint NOT NULL DEFAULT 0,
  "description" text NOT NULL DEFAULT '',
  "labels" citext NOT NULL DEFAULT 'Bug,Feature,Enhancement,Refacture,Idea,Research,Organize,Wiki,Docu,News',
  "show_in_home" smallint NOT NULL DEFAULT 1,
  "pub_level" smallint NOT NULL DEFAULT 0,
  "default_pub_level" smallint NOT NULL DEFAULT 4,
  "settings" integer DEFAULT 65535,
  "color" citext NOT NULL DEFAULT '000000',
  "status_summary" citext NOT NULL DEFAULT '',
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}project_pub_level_idx" ON "{prefix}project" ("pub_level");

CREATE TABLE "{prefix}projectperson" (
  "id" integer NOT NULL DEFAULT 0,
  "state" smallint NOT NULL DEFAULT 1,
  "project" integer NOT NULL DEFAULT 0,
  "name" citext NOT NULL DEFAULT '',
  "person" integer NOT NULL DEFAULT 0,
  "proj_rights" integer NOT NULL DEFAULT 0,
  "level_view" smallint NOT NULL DEFAULT 0,
  "level_edit" smallint NOT NULL DEFAULT 0,
  "level_create" smallint NOT NULL DEFAULT 0,
  "level_reduce" smallint NOT NULL DEFAULT 0,
  "level_delete" smallint NOT NULL DEFAULT 4,
  "role" smallint NOT NULL DEFAULT 0,
  "adjust_effort_style" smallint NOT NULL DEFAULT 1,
  "salary_per_hour" double precision NOT NULL DEFAULT 0,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}projectperson_project_idx" ON "{prefix}projectperson" ("project");
CREATE INDEX "{prefix}projectperson_state_idx" ON "{prefix}projectperson" ("state");
CREATE INDEX "{prefix}projectperson_person_idx" ON "{prefix}projectperson" ("person");
CREATE INDEX "{prefix}projectperson_proj_rights_idx" ON "{prefix}projectperson" ("proj_rights");
CREATE INDEX "{prefix}projectperson_person_project_idx" ON "{prefix}projectperson" ("person", "project");

CREATE TABLE "{prefix}task" (
  "id" integer NOT NULL DEFAULT 0,
  "order_id" integer NOT NULL DEFAULT 0,
  "estimated" integer DEFAULT 0,
  "estimated_max" integer DEFAULT 0,
  "completion" smallint NOT NULL DEFAULT 0,
  "parent_task" integer NOT NULL DEFAULT 0,
  "is_folder" smallint NOT NULL DEFAULT 0,
  "category" smallint NOT NULL DEFAULT 0,
  "is_milestone" smallint NOT NULL DEFAULT 0,
  "is_released" smallint NOT NULL DEFAULT 0,
  "time_released" timestamp(0) NOT NULL DEFAULT '-infinity',
  "label" smallint NOT NULL DEFAULT 0,
  "name" citext NOT NULL DEFAULT '',
  "short" citext NOT NULL DEFAULT '',
  "date_start" date NOT NULL DEFAULT '-infinity',
  "for_milestone" integer DEFAULT 0,
  "resolved_version" integer DEFAULT 0,
  "resolve_reason" smallint NOT NULL DEFAULT 0,
  "planned_start" timestamp(0) NOT NULL DEFAULT '-infinity',
  "planned_end" timestamp(0) NOT NULL DEFAULT '-infinity',
  "date_closed" date NOT NULL DEFAULT '-infinity',
  "status" smallint NOT NULL DEFAULT 0,
  "prio" smallint NOT NULL DEFAULT 0,
  "description" text,
  "issue_report" integer NOT NULL DEFAULT 0,
  "view_collapsed" smallint NOT NULL DEFAULT 0,
  "calculation" double precision NOT NULL DEFAULT 0,
  "is_news" smallint NOT NULL DEFAULT 0,
  "show_folder_as_documentation" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}task_parent_task_idx" ON "{prefix}task" ("parent_task");
CREATE INDEX "{prefix}task_is_folder_idx" ON "{prefix}task" ("is_folder");
CREATE INDEX "{prefix}task_status_idx" ON "{prefix}task" ("status");
CREATE INDEX "{prefix}task_is_milestone_idx" ON "{prefix}task" ("is_milestone");
CREATE INDEX "{prefix}task_for_milestone_idx" ON "{prefix}task" ("for_milestone");
CREATE INDEX "{prefix}task_resolved_version_idx" ON "{prefix}task" ("resolved_version");
CREATE INDEX "{prefix}task_is_released_idx" ON "{prefix}task" ("is_released");
CREATE INDEX "{prefix}task_time_released_idx" ON "{prefix}task" ("time_released");

CREATE TABLE "{prefix}taskperson" (
  "id" serial,
  "person" integer NOT NULL DEFAULT 0,
  "task" integer NOT NULL DEFAULT 0,
  "comment" text NOT NULL DEFAULT '',
  "assigntype" smallint NOT NULL DEFAULT 0,
  "forward" smallint NOT NULL DEFAULT 0,
  "forward_comment" text,
  PRIMARY KEY ("id")
);
CREATE INDEX "{prefix}taskperson_person_task_idx" ON "{prefix}taskperson" ("person", "task");
