CREATE TABLE "migrations"(
  "id" integer primary key autoincrement not null,
  "migration" varchar not null,
  "batch" integer not null
);
CREATE TABLE "password_reset_tokens"(
  "email" varchar not null,
  "token" varchar not null,
  "created_at" datetime,
  primary key("email")
);
CREATE TABLE "sessions"(
  "id" varchar not null,
  "user_id" integer,
  "ip_address" varchar,
  "user_agent" text,
  "payload" text not null,
  "last_activity" integer not null,
  primary key("id")
);
CREATE INDEX "sessions_user_id_index" on "sessions"("user_id");
CREATE INDEX "sessions_last_activity_index" on "sessions"("last_activity");
CREATE TABLE "cache"(
  "key" varchar not null,
  "value" text not null,
  "expiration" integer not null,
  primary key("key")
);
CREATE INDEX "cache_expiration_index" on "cache"("expiration");
CREATE TABLE "cache_locks"(
  "key" varchar not null,
  "owner" varchar not null,
  "expiration" integer not null,
  primary key("key")
);
CREATE INDEX "cache_locks_expiration_index" on "cache_locks"("expiration");
CREATE TABLE "jobs"(
  "id" integer primary key autoincrement not null,
  "queue" varchar not null,
  "payload" text not null,
  "attempts" integer not null,
  "reserved_at" integer,
  "available_at" integer not null,
  "created_at" integer not null
);
CREATE INDEX "jobs_queue_index" on "jobs"("queue");
CREATE TABLE "job_batches"(
  "id" varchar not null,
  "name" varchar not null,
  "total_jobs" integer not null,
  "pending_jobs" integer not null,
  "failed_jobs" integer not null,
  "failed_job_ids" text not null,
  "options" text,
  "cancelled_at" integer,
  "created_at" integer not null,
  "finished_at" integer,
  primary key("id")
);
CREATE TABLE "failed_jobs"(
  "id" integer primary key autoincrement not null,
  "uuid" varchar not null,
  "connection" varchar not null,
  "queue" varchar not null,
  "payload" text not null,
  "exception" text not null,
  "failed_at" datetime not null default CURRENT_TIMESTAMP
);
CREATE INDEX "failed_jobs_connection_queue_failed_at_index" on "failed_jobs"(
  "connection",
  "queue",
  "failed_at"
);
CREATE UNIQUE INDEX "failed_jobs_uuid_unique" on "failed_jobs"("uuid");
CREATE TABLE "personal_access_tokens"(
  "id" integer primary key autoincrement not null,
  "tokenable_type" varchar not null,
  "tokenable_id" integer not null,
  "name" text not null,
  "token" varchar not null,
  "abilities" text,
  "last_used_at" datetime,
  "expires_at" datetime,
  "created_at" datetime,
  "updated_at" datetime
);
CREATE INDEX "personal_access_tokens_tokenable_type_tokenable_id_index" on "personal_access_tokens"(
  "tokenable_type",
  "tokenable_id"
);
CREATE UNIQUE INDEX "personal_access_tokens_token_unique" on "personal_access_tokens"(
  "token"
);
CREATE INDEX "personal_access_tokens_expires_at_index" on "personal_access_tokens"(
  "expires_at"
);
CREATE TABLE "cities"(
  "id" integer primary key autoincrement not null,
  "province_id" integer not null,
  "name" varchar not null,
  "slug" varchar not null,
  "latitude" numeric,
  "longitude" numeric,
  "sort_order" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("province_id") references "provinces"("id") on delete cascade
);
CREATE UNIQUE INDEX "cities_province_id_slug_unique" on "cities"(
  "province_id",
  "slug"
);
CREATE INDEX "cities_province_id_sort_order_index" on "cities"(
  "province_id",
  "sort_order"
);
CREATE TABLE "user_platforms"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "platform" varchar not null,
  "external_user_id" varchar not null,
  "platform_metadata" text,
  "linked_at" datetime not null,
  "last_seen_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  "platform_display_name" varchar,
  "platform_avatar_ref" varchar,
  "profile_snapshot" text,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "user_platforms_platform_external_user_id_unique" on "user_platforms"(
  "platform",
  "external_user_id"
);
CREATE INDEX "user_platforms_user_id_index" on "user_platforms"("user_id");
CREATE TABLE "random_match_filter_types"(
  "id" integer primary key autoincrement not null,
  "code" varchar not null,
  "label" varchar not null,
  "is_billable" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime
);
CREATE UNIQUE INDEX "random_match_filter_types_code_unique" on "random_match_filter_types"(
  "code"
);
CREATE TABLE "random_match_filter_prices"(
  "id" integer primary key autoincrement not null,
  "filter_type_id" integer not null,
  "coin_cost" integer not null default '0',
  "effective_from" datetime not null,
  "effective_until" datetime,
  "is_active" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("filter_type_id") references "random_match_filter_types"("id") on delete cascade
);
CREATE INDEX "rmfp_type_active_from_idx" on "random_match_filter_prices"(
  "filter_type_id",
  "is_active",
  "effective_from"
);
CREATE TABLE "member_match_history"(
  "id" integer primary key autoincrement not null,
  "user_a_id" integer not null,
  "user_b_id" integer not null,
  "matched_at" datetime not null,
  foreign key("user_a_id") references "users"("id") on delete cascade,
  foreign key("user_b_id") references "users"("id") on delete cascade
);
CREATE INDEX "member_match_history_user_a_id_matched_at_index" on "member_match_history"(
  "user_a_id",
  "matched_at"
);
CREATE INDEX "member_match_history_user_b_id_matched_at_index" on "member_match_history"(
  "user_b_id",
  "matched_at"
);
CREATE TABLE "product_settings"(
  "key" varchar not null,
  "value" text not null,
  "updated_at" datetime,
  primary key("key")
);
CREATE TABLE "user_reports"(
  "id" integer primary key autoincrement not null,
  "reporter_id" integer not null,
  "reported_user_id" integer not null,
  "source" varchar not null,
  "reason" text,
  "status" varchar not null default 'Open',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("reporter_id") references "users"("id") on delete cascade,
  foreign key("reported_user_id") references "users"("id") on delete cascade
);
CREATE INDEX "user_reports_status_created_at_index" on "user_reports"(
  "status",
  "created_at"
);
CREATE INDEX "user_reports_reported_user_id_index" on "user_reports"(
  "reported_user_id"
);
CREATE TABLE "phone_verifications"(
  "id" integer primary key autoincrement not null,
  "phone" varchar not null,
  "code_hash" varchar not null,
  "expires_at" datetime not null,
  "attempts" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime
);
CREATE INDEX "phone_verifications_phone_index" on "phone_verifications"(
  "phone"
);
CREATE TABLE "member_blocks"(
  "id" integer primary key autoincrement not null,
  "blocker_id" integer not null,
  "blocked_user_id" integer,
  "blocked_guest_token" varchar,
  "scope" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("blocker_id") references "users"("id") on delete cascade,
  foreign key("blocked_user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "member_blocks_blocker_id_blocked_user_id_scope_unique" on "member_blocks"(
  "blocker_id",
  "blocked_user_id",
  "scope"
);
CREATE INDEX "member_blocks_blocker_id_scope_index" on "member_blocks"(
  "blocker_id",
  "scope"
);
CREATE TABLE "member_notifications"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "event_type" varchar not null,
  "payload" text,
  "read_at" datetime,
  "created_at" datetime not null default CURRENT_TIMESTAMP,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE INDEX "member_notifications_user_id_created_at_index" on "member_notifications"(
  "user_id",
  "created_at"
);
CREATE INDEX "member_notifications_user_id_read_at_index" on "member_notifications"(
  "user_id",
  "read_at"
);
CREATE TABLE "chat_messages"(
  "id" integer primary key autoincrement not null,
  "session_id" integer not null,
  "sender_id" integer,
  "guest_sender_token" varchar(64),
  "content_type" varchar(32) not null,
  "body" text,
  "media_ref" varchar(255),
  "system_event" varchar(64),
  "seen_at" datetime,
  "liked_at" datetime,
  "anonymous_alias" varchar(64),
  "created_at" datetime not null,
  "reply_to_message_id" integer,
  "media_kind" varchar,
  "media_view_mode" varchar not null default 'Normal',
  "media_view_duration_seconds" integer,
  "metadata" text,
  "deleted_at" datetime,
  "edited_at" datetime,
  "client_message_id" varchar,
  foreign key("sender_id") references users("id") on delete cascade on update no action,
  foreign key("session_id") references chat_sessions("id") on delete cascade on update no action,
  foreign key("reply_to_message_id") references "chat_messages"("id") on delete set null
);
CREATE INDEX "chat_messages_guest_sender_token_index" on "chat_messages"(
  "guest_sender_token"
);
CREATE INDEX "chat_messages_sender_id_created_at_index" on "chat_messages"(
  "sender_id",
  "created_at"
);
CREATE INDEX "chat_messages_session_id_created_at_index" on "chat_messages"(
  "session_id",
  "created_at"
);
CREATE TABLE "chat_message_reactions"(
  "id" integer primary key autoincrement not null,
  "message_id" integer not null,
  "user_id" integer not null,
  "emoji" varchar not null,
  "created_at" datetime not null default CURRENT_TIMESTAMP,
  foreign key("message_id") references "chat_messages"("id") on delete cascade,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "chat_message_reactions_message_id_user_id_unique" on "chat_message_reactions"(
  "message_id",
  "user_id"
);
CREATE INDEX "chat_message_reactions_message_id_index" on "chat_message_reactions"(
  "message_id"
);
CREATE TABLE "member_chat_inbox"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "session_id" integer not null,
  "product_line" varchar not null,
  "last_message_at" datetime,
  "last_message_id" integer,
  "last_message_preview" varchar,
  "partner_user_id" integer,
  "partner_display_name" varchar,
  "partner_visibility" varchar not null,
  "is_active" tinyint(1) not null default('0'),
  "pinned_at" datetime,
  "muted_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  "last_read_message_id" integer,
  "unread_count" integer not null default '0',
  "partner_last_read_message_id" integer,
  "last_message_reactions_summary" text,
  "deleted_at" datetime,
  "history_cleared_before_message_id" integer,
  foreign key("partner_user_id") references users("id") on delete set null on update no action,
  foreign key("last_message_id") references chat_messages("id") on delete set null on update no action,
  foreign key("session_id") references chat_sessions("id") on delete cascade on update no action,
  foreign key("user_id") references users("id") on delete cascade on update no action,
  foreign key("last_read_message_id") references "chat_messages"("id") on delete set null,
  foreign key("partner_last_read_message_id") references "chat_messages"("id") on delete set null
);
CREATE INDEX "member_chat_inbox_user_id_pinned_at_last_message_at_index" on "member_chat_inbox"(
  "user_id",
  "pinned_at",
  "last_message_at"
);
CREATE UNIQUE INDEX "member_chat_inbox_user_id_session_id_unique" on "member_chat_inbox"(
  "user_id",
  "session_id"
);
CREATE TABLE "random_match_queue_entries"(
  id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
  user_id INTEGER NOT NULL,
  status VARCHAR(32) NOT NULL,
  match_preference VARCHAR(32) NULL,
  age_min INTEGER NULL,
  age_max INTEGER NULL,
  filter_province_id INTEGER NULL,
  filter_city_id INTEGER NULL,
  total_filter_cost_coins INTEGER NOT NULL DEFAULT 0,
  base_join_cost_coins INTEGER NOT NULL DEFAULT 0,
  joined_at DATETIME NOT NULL,
  last_ping_at DATETIME NOT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  "desired_tag_ids" text,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY(filter_province_id) REFERENCES provinces(id) ON DELETE SET NULL,
  FOREIGN KEY(filter_city_id) REFERENCES cities(id) ON DELETE SET NULL
);
CREATE INDEX random_match_queue_entries_status_joined_at_index ON random_match_queue_entries(
  status,
  joined_at
);
CREATE INDEX random_match_queue_entries_match_preference_filter_province_id_filter_city_id_index ON random_match_queue_entries(
  match_preference,
  filter_province_id,
  filter_city_id
);
CREATE TABLE "chat_message_media_views"(
  "id" integer primary key autoincrement not null,
  "message_id" integer not null,
  "viewer_user_id" integer not null,
  "opened_at" datetime,
  "closed_at" datetime,
  "expired_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("message_id") references "chat_messages"("id") on delete cascade,
  foreign key("viewer_user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "chat_message_media_views_message_id_viewer_user_id_unique" on "chat_message_media_views"(
  "message_id",
  "viewer_user_id"
);
CREATE INDEX "member_blocks_blocked_user_id_scope_index" on "member_blocks"(
  "blocked_user_id",
  "scope"
);
CREATE INDEX "user_reports_reporter_id_created_at_index" on "user_reports"(
  "reporter_id",
  "created_at"
);
CREATE TABLE "user_profile_photos"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "storage_path" varchar not null,
  "sort_order" integer not null default '0',
  "is_primary" tinyint(1) not null default '0',
  "face_detected" tinyint(1),
  "ai_analysis" text,
  "created_at" datetime,
  "updated_at" datetime,
  "deleted_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE INDEX "user_profile_photos_user_id_is_primary_index" on "user_profile_photos"(
  "user_id",
  "is_primary"
);
CREATE TABLE "ai_onboarding_sessions"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "status" varchar not null,
  "messages" text,
  "missing_requirements" text,
  "created_at" datetime,
  "updated_at" datetime,
  "nearby_match_estimate" integer,
  "pending_location" text,
  "steps_snapshot" text,
  "hardcoded_progress" text,
  "photo_skipped_at" datetime,
  "match_feedback" text,
  "collectable_tag_extraction" text,
  "profile_text_synthesis" text,
  "kind" varchar not null default 'initial',
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE INDEX "ai_onboarding_sessions_user_id_status_index" on "ai_onboarding_sessions"(
  "user_id",
  "status"
);
CREATE TABLE "countries"(
  "id" integer primary key autoincrement not null,
  "name" varchar not null,
  "slug" varchar not null,
  "sort_order" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime
);
CREATE INDEX "countries_sort_order_index" on "countries"("sort_order");
CREATE UNIQUE INDEX "countries_slug_unique" on "countries"("slug");
CREATE TABLE "provinces"(
  "id" integer primary key autoincrement not null,
  "name" varchar not null,
  "slug" varchar not null,
  "sort_order" integer not null default('0'),
  "created_at" datetime,
  "updated_at" datetime,
  "country_id" integer,
  foreign key("country_id") references "countries"("id") on delete set null
);
CREATE UNIQUE INDEX "provinces_slug_unique" on "provinces"("slug");
CREATE INDEX "provinces_sort_order_index" on "provinces"("sort_order");
CREATE TABLE "ai_onboarding_steps"(
  "id" integer primary key autoincrement not null,
  "key" varchar not null,
  "kind" varchar not null,
  "tag_type" varchar,
  "assignment_type" varchar,
  "enabled" tinyint(1) not null default '1',
  "sort_order" integer not null default '0',
  "prompts" text,
  "hardcoded_messages" text,
  "extraction_config" text,
  "created_at" datetime,
  "updated_at" datetime,
  "tag_types" text,
  "title" text
);
CREATE INDEX "ai_onboarding_steps_enabled_sort_order_index" on "ai_onboarding_steps"(
  "enabled",
  "sort_order"
);
CREATE UNIQUE INDEX "ai_onboarding_steps_key_unique" on "ai_onboarding_steps"(
  "key"
);
CREATE INDEX "member_chat_inbox_user_recent_idx" on "member_chat_inbox"(
  "user_id",
  "last_message_at"
);
CREATE INDEX "chat_messages_session_id_idx" on "chat_messages"(
  "session_id",
  "id"
);
CREATE TABLE "push_subscriptions"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "endpoint" varchar not null,
  "p256dh" varchar not null,
  "auth" varchar not null,
  "user_agent" varchar,
  "created_at" datetime not null default CURRENT_TIMESTAMP,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "push_subscriptions_user_id_endpoint_unique" on "push_subscriptions"(
  "user_id",
  "endpoint"
);
CREATE INDEX "push_subscriptions_user_id_index" on "push_subscriptions"(
  "user_id"
);
CREATE TABLE "truth_or_dare_question_categories"(
  "id" integer primary key autoincrement not null,
  "code" varchar not null,
  "name_en" varchar not null,
  "name_fa" varchar not null,
  "sort_order" integer not null default '0',
  "is_active" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime
);
CREATE UNIQUE INDEX "truth_or_dare_question_categories_code_unique" on "truth_or_dare_question_categories"(
  "code"
);
CREATE TABLE "truth_or_dare_questions"(
  "id" integer primary key autoincrement not null,
  "category_id" integer not null,
  "content_en" text not null,
  "content_fa" text not null,
  "is_active" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("category_id") references "truth_or_dare_question_categories"("id") on delete cascade
);
CREATE INDEX "truth_or_dare_questions_category_id_is_active_index" on "truth_or_dare_questions"(
  "category_id",
  "is_active"
);
CREATE TABLE "chat_game_sessions"(
  "id" integer primary key autoincrement not null,
  "chat_session_id" integer not null,
  "game_type" varchar not null,
  "mode" varchar not null,
  "status" varchar not null,
  "phase" varchar not null,
  "state" text,
  "started_by_id" integer not null,
  "started_at" datetime not null,
  "ended_by_id" integer,
  "ended_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("chat_session_id") references "chat_sessions"("id") on delete cascade,
  foreign key("started_by_id") references "users"("id"),
  foreign key("ended_by_id") references "users"("id")
);
CREATE INDEX "chat_game_sessions_chat_session_id_status_index" on "chat_game_sessions"(
  "chat_session_id",
  "status"
);
CREATE TABLE "truth_or_dare_queue_entries"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "mode" varchar not null,
  "status" varchar not null,
  "matched_session_id" integer,
  "matched_user_id" integer,
  "join_cost_coins" integer not null default '0',
  "joined_at" datetime not null,
  "left_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("matched_session_id") references "chat_sessions"("id") on delete set null,
  foreign key("matched_user_id") references "users"("id") on delete set null
);
CREATE INDEX "truth_or_dare_queue_entries_status_joined_at_index" on "truth_or_dare_queue_entries"(
  "status",
  "joined_at"
);
CREATE INDEX "truth_or_dare_queue_entries_user_id_status_index" on "truth_or_dare_queue_entries"(
  "user_id",
  "status"
);
CREATE INDEX "chat_messages_session_id_deleted_at_index" on "chat_messages"(
  "session_id",
  "deleted_at"
);
CREATE TABLE "users"(
  "id" integer primary key autoincrement not null,
  "display_name" varchar,
  "email" varchar,
  "password" varchar,
  "gender" varchar,
  "birth_date" date,
  "province_id" integer,
  "city_id" integer,
  "bio" text,
  "avatar_path" varchar,
  "verification_status" varchar not null default('Unverified'),
  "active_platform" varchar,
  "active_platform_at" datetime,
  "referral_code" varchar not null,
  "onboarding_completed" tinyint(1) not null default('0'),
  "last_active_at" datetime,
  "remember_token" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  "is_admin" tinyint(1) not null default('0'),
  "account_status" varchar not null default('Active'),
  "phone" varchar,
  "referred_by_id" integer,
  "referral_status" varchar,
  "referral_qualified_at" datetime,
  "referral_rewarded_at" datetime,
  "anonymous_link_slug" varchar,
  "member_preferences" text,
  "national_id_hash" varchar,
  "verification_birth_date" date,
  "verification_rejected_at" datetime,
  "profile_hidden" tinyint(1) not null default('0'),
  "is_beta" tinyint(1) not null default('0'),
  "is_support" tinyint(1) not null default('0'),
  "deleted_at" datetime,
  "deletion_reason" text,
  "deleted_by_id" integer,
  "self_text" text,
  "desired_text" text,
  "onboarding_tag_restart_used_at" datetime,
  "height" integer,
  "profile_completed" tinyint(1) not null default('0'),
  "profile_completion_version" integer,
  "admin_forced_reonboarding_at" datetime,
  "admin_forced_reonboarding_reason" text,
  "admin_forced_reonboarding_by_id" integer,
  "break_enabled" tinyint(1) not null default '0',
  "boost_expires_at" datetime,
  "has_face_in_profile" tinyint(1) not null default '1',
  "looking_for" varchar,
  foreign key("deleted_by_id") references users("id") on delete set null on update no action,
  foreign key("city_id") references cities("id") on delete set null on update no action,
  foreign key("province_id") references provinces("id") on delete set null on update no action,
  foreign key("referred_by_id") references users("id") on delete set null on update no action,
  foreign key("admin_forced_reonboarding_by_id") references "users"("id") on delete set null
);
CREATE INDEX "users_account_status_index" on "users"("account_status");
CREATE UNIQUE INDEX "users_anonymous_link_slug_unique" on "users"(
  "anonymous_link_slug"
);
CREATE INDEX "users_birth_date_index" on "users"("birth_date");
CREATE INDEX "users_deleted_at_index" on "users"("deleted_at");
CREATE UNIQUE INDEX "users_email_unique" on "users"("email");
CREATE INDEX "users_is_admin_index" on "users"("is_admin");
CREATE INDEX "users_is_support_index" on "users"("is_support");
CREATE INDEX "users_last_active_at_index" on "users"("last_active_at");
CREATE UNIQUE INDEX "users_phone_unique" on "users"("phone");
CREATE INDEX "users_province_id_city_id_index" on "users"(
  "province_id",
  "city_id"
);
CREATE UNIQUE INDEX "users_referral_code_unique" on "users"("referral_code");
CREATE INDEX "users_referred_by_id_index" on "users"("referred_by_id");
CREATE INDEX "users_verification_status_index" on "users"(
  "verification_status"
);
CREATE INDEX "member_chat_inbox_user_id_deleted_at_index" on "member_chat_inbox"(
  "user_id",
  "deleted_at"
);
CREATE TABLE "chat_sessions"(
  "id" integer primary key autoincrement not null,
  "product_line" varchar(32) not null,
  "status" varchar(32) not null,
  "member_one_id" integer not null,
  "member_two_id" integer,
  "initiator_id" integer,
  "recipient_id" integer,
  "request_status" varchar(32),
  "request_expires_at" datetime,
  "guest_sender_token" varchar(64),
  "anonymous_alias" varchar(64),
  "metadata" text,
  "member_one_revealed" integer not null default(0),
  "member_two_revealed" integer not null default(0),
  "started_at" datetime,
  "ended_at" datetime,
  "last_message_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  "direct_chat_pair_key" varchar,
  "deleted_at" datetime,
  "deleted_by" integer,
  foreign key("recipient_id") references users("id") on delete set null on update no action,
  foreign key("initiator_id") references users("id") on delete set null on update no action,
  foreign key("member_two_id") references users("id") on delete cascade on update no action,
  foreign key("member_one_id") references users("id") on delete cascade on update no action,
  foreign key("deleted_by") references "users"("id") on delete set null
);
CREATE UNIQUE INDEX "chat_sessions_direct_chat_pair_unique" on "chat_sessions"(
  "direct_chat_pair_key"
);
CREATE INDEX "chat_sessions_incoming_requests_idx" on "chat_sessions"(
  "recipient_id",
  "product_line",
  "request_status",
  "created_at"
);
CREATE INDEX "chat_sessions_pair_product_idx" on "chat_sessions"(
  "product_line",
  "member_one_id",
  "member_two_id"
);
CREATE INDEX "chat_sessions_deleted_at_index" on "chat_sessions"("deleted_at");
CREATE TABLE "user_activity_events"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "activity_hour" datetime not null,
  "source" varchar not null default 'presence',
  "created_at" datetime not null default CURRENT_TIMESTAMP,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "user_activity_events_user_id_activity_hour_unique" on "user_activity_events"(
  "user_id",
  "activity_hour"
);
CREATE INDEX "user_activity_events_activity_hour_index" on "user_activity_events"(
  "activity_hour"
);
CREATE INDEX "user_activity_events_created_at_index" on "user_activity_events"(
  "created_at"
);
CREATE TABLE "system_broadcasts"(
  "id" integer primary key autoincrement not null,
  "title" varchar not null,
  "body" text not null,
  "segment" text,
  "status" varchar not null default('Pending'),
  "scheduled_at" datetime,
  "sent_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  "media_ref" varchar,
  "media_kind" varchar,
  "media_mime" varchar,
  "recipient_count" integer not null default '0',
  "sent_count" integer not null default '0',
  "failed_count" integer not null default '0',
  "created_by" integer,
  foreign key("created_by") references "users"("id") on delete set null
);
CREATE INDEX "system_broadcasts_status_created_at_index" on "system_broadcasts"(
  "status",
  "created_at"
);
CREATE UNIQUE INDEX "chat_messages_session_client_msg_unique" on "chat_messages"(
  "session_id",
  "client_message_id"
);
CREATE UNIQUE INDEX chat_sessions_support_member_unique ON chat_sessions(
  member_one_id
) WHERE product_line = 'Support';
CREATE TABLE "quiz_battle_categories"(
  "id" integer primary key autoincrement not null,
  "slug" varchar not null,
  "title_fa" varchar not null,
  "sort_order" integer not null default '0',
  "is_active" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime
);
CREATE UNIQUE INDEX "quiz_battle_categories_slug_unique" on "quiz_battle_categories"(
  "slug"
);
CREATE TABLE "quiz_battle_questions"(
  "id" integer primary key autoincrement not null,
  "category_id" integer not null,
  "prompt_fa" text not null,
  "options" text not null,
  "correct_option_key" varchar not null,
  "is_active" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("category_id") references "quiz_battle_categories"("id") on delete cascade
);
CREATE INDEX "quiz_battle_questions_category_id_is_active_index" on "quiz_battle_questions"(
  "category_id",
  "is_active"
);
CREATE TABLE "quiz_battle_question_feedback"(
  "id" integer primary key autoincrement not null,
  "question_id" integer not null,
  "user_id" integer not null,
  "game_session_id" integer not null,
  "vote" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("question_id") references "quiz_battle_questions"("id") on delete cascade,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("game_session_id") references "chat_game_sessions"("id") on delete cascade
);
CREATE UNIQUE INDEX "qb_feedback_unique" on "quiz_battle_question_feedback"(
  "question_id",
  "user_id",
  "game_session_id"
);
CREATE INDEX "quiz_battle_question_feedback_question_id_vote_index" on "quiz_battle_question_feedback"(
  "question_id",
  "vote"
);
CREATE TABLE "quiz_battle_queue_entries"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "opponent_gender" varchar not null,
  "status" varchar not null,
  "matched_session_id" integer,
  "matched_user_id" integer,
  "matched_game_session_id" integer,
  "join_cost_coins" integer not null default '0',
  "joined_at" datetime not null,
  "left_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("matched_session_id") references "chat_sessions"("id") on delete set null,
  foreign key("matched_user_id") references "users"("id") on delete set null,
  foreign key("matched_game_session_id") references "chat_game_sessions"("id") on delete set null
);
CREATE INDEX "quiz_battle_queue_entries_status_joined_at_index" on "quiz_battle_queue_entries"(
  "status",
  "joined_at"
);
CREATE INDEX "quiz_battle_queue_entries_user_id_status_index" on "quiz_battle_queue_entries"(
  "user_id",
  "status"
);
CREATE INDEX "quiz_battle_queue_entries_status_opponent_gender_joined_at_index" on "quiz_battle_queue_entries"(
  "status",
  "opponent_gender",
  "joined_at"
);
CREATE INDEX "users_break_enabled_index" on "users"("break_enabled");
CREATE INDEX "users_boost_expires_at_index" on "users"("boost_expires_at");
CREATE INDEX "users_has_face_in_profile_index" on "users"(
  "has_face_in_profile"
);
CREATE INDEX "user_profile_photos_user_id_deleted_at_index" on "user_profile_photos"(
  "user_id",
  "deleted_at"
);
CREATE INDEX "users_discovery_feed_idx" on "users"(
  "gender",
  "account_status",
  "onboarding_completed",
  "profile_hidden",
  "break_enabled",
  "last_active_at",
  "city_id"
);
CREATE TABLE "own_tag_groups"(
  "id" integer primary key autoincrement not null,
  "slug" varchar not null,
  "name" varchar not null,
  "category" varchar not null,
  "selection_mode" varchar not null,
  "min_selections" integer not null default '1',
  "max_selections" integer not null default '1',
  "is_required" tinyint(1) not null default '1',
  "visible_to_gender" varchar,
  "sort_order" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime
);
CREATE INDEX "own_tag_groups_category_sort_order_index" on "own_tag_groups"(
  "category",
  "sort_order"
);
CREATE UNIQUE INDEX "own_tag_groups_slug_unique" on "own_tag_groups"("slug");
CREATE TABLE "tags"(
  "id" integer primary key autoincrement not null,
  "name" varchar not null,
  "name_normalized" varchar not null,
  "type" varchar not null,
  "is_active" tinyint(1) not null default('1'),
  "sort_order" integer not null default('0'),
  "created_at" datetime,
  "updated_at" datetime,
  "group_id" integer,
  "translations" text,
  foreign key("group_id") references own_tag_groups("id") on delete set null on update no action
);
CREATE INDEX "own_tags_group_id_is_active_sort_order_index" on "tags"(
  "group_id",
  "is_active",
  "sort_order"
);
CREATE UNIQUE INDEX "own_tags_type_name_normalized_unique" on "tags"(
  "type",
  "name_normalized"
);
CREATE INDEX "own_tags_is_active_type_sort_order_index" on "tags"(
  "is_active",
  "type",
  "sort_order"
);
CREATE TABLE "tag_user"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "tag_id" integer not null,
  "created_at" datetime,
  "updated_at" datetime,
  "assignment_type" varchar not null default('Self'),
  "source" varchar,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("tag_id") references "tags"("id") on delete cascade
);
CREATE INDEX "own_tag_user_own_tag_id_index" on "tag_user"("tag_id");
CREATE INDEX "own_tag_user_user_id_index" on "tag_user"("user_id");
CREATE UNIQUE INDEX "own_tag_user_user_id_own_tag_id_assignment_type_unique" on "tag_user"(
  "user_id",
  "tag_id",
  "assignment_type"
);
CREATE INDEX "tag_user_tag_id_assignment_type_index" on "tag_user"(
  "tag_id",
  "assignment_type"
);
CREATE INDEX "tag_user_user_id_assignment_type_index" on "tag_user"(
  "user_id",
  "assignment_type"
);
CREATE TABLE "admin_login_verifications"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "external_user_id" varchar not null,
  "platform" varchar not null,
  "code_hash" varchar not null,
  "expires_at" datetime not null,
  "attempts" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "admin_login_verifications_user_id_unique" on "admin_login_verifications"(
  "user_id"
);
CREATE INDEX "admin_login_verifications_platform_external_user_id_index" on "admin_login_verifications"(
  "platform",
  "external_user_id"
);
CREATE TABLE "account_deletion_questions"(
  "id" integer primary key autoincrement not null,
  "prompt_fa" varchar not null,
  "type" varchar not null,
  "sort_order" integer not null default '0',
  "is_active" tinyint(1) not null default '1',
  "scale_min" integer,
  "scale_max" integer,
  "created_at" datetime,
  "updated_at" datetime
);
CREATE INDEX "ad_questions_active_sort_idx" on "account_deletion_questions"(
  "is_active",
  "sort_order"
);
CREATE TABLE "account_deletion_question_options"(
  "id" integer primary key autoincrement not null,
  "question_id" integer not null,
  "label_fa" varchar not null,
  "sort_order" integer not null default '0',
  "is_active" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("question_id") references "account_deletion_questions"("id") on delete cascade
);
CREATE INDEX "ad_q_opts_q_active_sort_idx" on "account_deletion_question_options"(
  "question_id",
  "is_active",
  "sort_order"
);
CREATE TABLE "account_deletion_events"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "platform" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE INDEX "ad_events_created_idx" on "account_deletion_events"(
  "created_at"
);
CREATE INDEX "ad_events_user_created_idx" on "account_deletion_events"(
  "user_id",
  "created_at"
);
CREATE TABLE "account_deletion_answers"(
  "id" integer primary key autoincrement not null,
  "event_id" integer not null,
  "question_id" integer,
  "question_type" varchar not null,
  "prompt_fa_snapshot" varchar not null,
  "selected_option_ids" text,
  "selected_option_labels_snapshot" text,
  "free_text" text,
  "scale_value" integer,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("event_id") references "account_deletion_events"("id") on delete cascade,
  foreign key("question_id") references "account_deletion_questions"("id") on delete set null
);
CREATE INDEX "ad_answers_event_idx" on "account_deletion_answers"("event_id");
CREATE INDEX "ad_answers_question_idx" on "account_deletion_answers"(
  "question_id"
);
CREATE INDEX "ad_answers_type_idx" on "account_deletion_answers"(
  "question_type"
);
CREATE TABLE "plans"(
  "id" integer primary key autoincrement not null,
  "code" varchar not null,
  "name" varchar not null,
  "description" text,
  "is_free_tier" tinyint(1) not null default '0',
  "is_active" tinyint(1) not null default '1',
  "sort_order" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime
);
CREATE INDEX "plans_is_active_sort_order_index" on "plans"(
  "is_active",
  "sort_order"
);
CREATE UNIQUE INDEX "plans_code_unique" on "plans"("code");
CREATE TABLE "plan_prices"(
  "id" integer primary key autoincrement not null,
  "plan_id" integer not null,
  "duration" varchar not null,
  "price_irr" integer not null,
  "discount_type" varchar not null default 'none',
  "discount_value" integer not null default '0',
  "is_active" tinyint(1) not null default '1',
  "sort_order" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("plan_id") references "plans"("id") on delete cascade
);
CREATE UNIQUE INDEX "plan_prices_plan_id_duration_unique" on "plan_prices"(
  "plan_id",
  "duration"
);
CREATE INDEX "plan_prices_is_active_sort_order_index" on "plan_prices"(
  "is_active",
  "sort_order"
);
CREATE TABLE "plan_entitlements"(
  "id" integer primary key autoincrement not null,
  "plan_id" integer not null,
  "feature_key" varchar not null,
  "access" varchar not null,
  "quota_limit" integer,
  "quota_period" varchar not null default 'none',
  "limits_by_gender" text,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("plan_id") references "plans"("id") on delete cascade
);
CREATE UNIQUE INDEX "plan_entitlements_plan_id_feature_key_unique" on "plan_entitlements"(
  "plan_id",
  "feature_key"
);
CREATE TABLE "member_subscriptions"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "plan_id" integer not null,
  "plan_price_id" integer,
  "status" varchar not null,
  "source" varchar not null,
  "starts_at" datetime not null,
  "ends_at" datetime,
  "replaced_by_id" integer,
  "payment_id" integer,
  "granted_by_id" integer,
  "duration" varchar,
  "meta" text,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("plan_id") references "plans"("id") on delete restrict,
  foreign key("plan_price_id") references "plan_prices"("id") on delete set null,
  foreign key("replaced_by_id") references "member_subscriptions"("id") on delete set null,
  foreign key("granted_by_id") references "users"("id") on delete set null
);
CREATE INDEX "member_subscriptions_user_id_status_index" on "member_subscriptions"(
  "user_id",
  "status"
);
CREATE INDEX "member_subscriptions_user_id_starts_at_ends_at_index" on "member_subscriptions"(
  "user_id",
  "starts_at",
  "ends_at"
);
CREATE TABLE "plan_quota_usages"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "feature_key" varchar not null,
  "period_key" varchar not null,
  "used" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "plan_quota_usages_user_id_feature_key_period_key_unique" on "plan_quota_usages"(
  "user_id",
  "feature_key",
  "period_key"
);
CREATE TABLE "payments"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "gateway" varchar not null,
  "status" varchar not null default('Pending'),
  "base_amount_irr" integer not null default('0'),
  "discount_type" varchar,
  "discount_value" integer not null default('0'),
  "discount_amount_irr" integer not null default('0'),
  "amount_irr" integer not null,
  "gateway_invoice_id" varchar,
  "gateway_payment_link" text,
  "platform" varchar,
  "return_url" text,
  "paid_at" datetime,
  "meta" text,
  "created_at" datetime,
  "updated_at" datetime,
  "plan_price_id" integer,
  foreign key("user_id") references users("id") on delete cascade on update no action,
  foreign key("plan_price_id") references plan_prices("id") on delete set null on update no action
);
CREATE INDEX "payments_gateway_gateway_invoice_id_index" on "payments"(
  "gateway",
  "gateway_invoice_id"
);
CREATE INDEX "payments_user_id_status_index" on "payments"(
  "user_id",
  "status"
);
CREATE TABLE "member_likes"(
  "id" integer primary key autoincrement not null,
  "liker_id" integer not null,
  "liked_id" integer not null,
  "unlocked_at" datetime,
  "matched_at" datetime,
  "chat_session_id" integer,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("liker_id") references users("id") on delete cascade on update no action,
  foreign key("liked_id") references users("id") on delete cascade on update no action,
  foreign key("chat_session_id") references chat_sessions("id") on delete set null on update no action
);
CREATE INDEX "member_likes_liked_id_created_at_index" on "member_likes"(
  "liked_id",
  "created_at"
);
CREATE INDEX "member_likes_liked_id_unlocked_at_index" on "member_likes"(
  "liked_id",
  "unlocked_at"
);
CREATE UNIQUE INDEX "member_likes_liker_id_liked_id_unique" on "member_likes"(
  "liker_id",
  "liked_id"
);
CREATE TABLE "member_profile_views"(
  "id" integer primary key autoincrement not null,
  "viewer_id" integer not null,
  "viewed_id" integer not null,
  "unlocked_at" datetime,
  "last_viewed_at" datetime not null,
  "chat_session_id" integer,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("chat_session_id") references chat_sessions("id") on delete set null on update no action,
  foreign key("viewed_id") references users("id") on delete cascade on update no action,
  foreign key("viewer_id") references users("id") on delete cascade on update no action
);
CREATE INDEX "member_profile_views_viewed_id_last_viewed_at_index" on "member_profile_views"(
  "viewed_id",
  "last_viewed_at"
);
CREATE INDEX "member_profile_views_viewed_id_unlocked_at_index" on "member_profile_views"(
  "viewed_id",
  "unlocked_at"
);
CREATE UNIQUE INDEX "member_profile_views_viewer_id_viewed_id_unique" on "member_profile_views"(
  "viewer_id",
  "viewed_id"
);
CREATE TABLE "ai_match_list_entries"(
  "id" integer primary key autoincrement not null,
  "viewer_id" integer not null,
  "period_date" date not null,
  "candidate_id" integer not null,
  "rank" integer not null,
  "match_score" integer not null,
  "photo_visible" tinyint(1) not null default('0'),
  "unlocked_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  "active_chat_backfill" tinyint(1) not null default('0'),
  foreign key("candidate_id") references users("id") on delete cascade on update no action,
  foreign key("viewer_id") references users("id") on delete cascade on update no action
);
CREATE INDEX "ai_match_list_entries_candidate_id_period_date_index" on "ai_match_list_entries"(
  "candidate_id",
  "period_date"
);
CREATE UNIQUE INDEX "ai_match_list_entries_viewer_id_period_date_candidate_id_unique" on "ai_match_list_entries"(
  "viewer_id",
  "period_date",
  "candidate_id"
);
CREATE INDEX "ai_match_list_entries_viewer_id_period_date_index" on "ai_match_list_entries"(
  "viewer_id",
  "period_date"
);
CREATE TABLE "tag_pair_match_runs"(
  "id" integer primary key autoincrement not null,
  "seeker_id" integer not null,
  "matched_user_id" integer not null,
  "score" integer not null,
  "charged_coins" integer not null default('0'),
  "created_at" datetime,
  "updated_at" datetime,
  "compatibility_text" text,
  foreign key("matched_user_id") references users("id") on delete cascade on update no action,
  foreign key("seeker_id") references users("id") on delete cascade on update no action
);
CREATE INDEX "tag_pair_match_runs_seeker_id_created_at_index" on "tag_pair_match_runs"(
  "seeker_id",
  "created_at"
);
CREATE INDEX "tag_pair_match_runs_seeker_id_matched_user_id_index" on "tag_pair_match_runs"(
  "seeker_id",
  "matched_user_id"
);
CREATE TABLE "random_match_queue_filters"(
  "id" integer primary key autoincrement not null,
  "queue_entry_id" integer not null,
  "filter_type_id" integer not null,
  "filter_value" text,
  "charged_coins" integer not null default('0'),
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("filter_type_id") references random_match_filter_types("id") on delete cascade on update no action,
  foreign key("queue_entry_id") references random_match_queue_entries("id") on delete cascade on update no action
);
CREATE INDEX "random_match_queue_filters_queue_entry_id_index" on "random_match_queue_filters"(
  "queue_entry_id"
);
CREATE TABLE "user_more_infos"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "job" varchar,
  "education" varchar,
  "field_of_study" varchar,
  "exercise" varchar,
  "drinking" varchar,
  "smoking" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "user_more_infos_user_id_unique" on "user_more_infos"(
  "user_id"
);
CREATE TABLE "onboarding_match_preview_impressions"(
  "id" integer primary key autoincrement not null,
  "candidate_user_id" integer not null,
  "viewer_user_id" integer not null,
  "created_at" datetime not null default CURRENT_TIMESTAMP,
  foreign key("candidate_user_id") references "users"("id") on delete cascade,
  foreign key("viewer_user_id") references "users"("id") on delete cascade
);
CREATE INDEX "omp_impressions_candidate_created_idx" on "onboarding_match_preview_impressions"(
  "candidate_user_id",
  "created_at"
);
CREATE INDEX "omp_impressions_viewer_created_idx" on "onboarding_match_preview_impressions"(
  "viewer_user_id",
  "created_at"
);
CREATE TABLE "discovery_impressions"(
  "id" integer primary key autoincrement not null,
  "candidate_user_id" integer not null,
  "viewer_user_id" integer not null,
  "created_at" datetime not null default CURRENT_TIMESTAMP,
  foreign key("candidate_user_id") references "users"("id") on delete cascade,
  foreign key("viewer_user_id") references "users"("id") on delete cascade
);
CREATE INDEX "discovery_impressions_candidate_created_idx" on "discovery_impressions"(
  "candidate_user_id",
  "created_at"
);
CREATE INDEX "discovery_impressions_viewer_candidate_idx" on "discovery_impressions"(
  "viewer_user_id",
  "candidate_user_id"
);
CREATE INDEX "discovery_impressions_viewer_created_idx" on "discovery_impressions"(
  "viewer_user_id",
  "created_at"
);
CREATE TABLE "referral_milestone_claims"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "milestone_key" varchar not null,
  "plan_code" varchar not null,
  "threshold" integer not null,
  "qualified_count_at_claim" integer not null,
  "member_subscription_id" integer,
  "granted" tinyint(1) not null default '0',
  "claimed_at" datetime not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("member_subscription_id") references "member_subscriptions"("id") on delete set null
);
CREATE UNIQUE INDEX "referral_milestone_claims_user_milestone_uq" on "referral_milestone_claims"(
  "user_id",
  "milestone_key"
);
CREATE INDEX "referral_milestone_claims_user_claimed_idx" on "referral_milestone_claims"(
  "user_id",
  "claimed_at"
);
CREATE TABLE "user_geos"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "lat" numeric,
  "lng" numeric,
  "accuracy_m" integer,
  "geohash" varchar,
  "recorded_at" datetime,
  "is_active" tinyint(1) not null default '0',
  "source" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "user_geos_user_id_unique" on "user_geos"("user_id");
CREATE INDEX "user_geos_geohash_index" on "user_geos"("geohash");
CREATE INDEX "user_geos_is_active_geohash_index" on "user_geos"(
  "is_active",
  "geohash"
);

INSERT INTO migrations VALUES(1,'0001_01_01_000000_create_users_table',1);
INSERT INTO migrations VALUES(2,'0001_01_01_000001_create_cache_table',1);
INSERT INTO migrations VALUES(3,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO migrations VALUES(4,'2019_12_14_000001_create_personal_access_tokens_table',1);
INSERT INTO migrations VALUES(5,'2024_01_01_000010_create_provinces_table',1);
INSERT INTO migrations VALUES(6,'2024_01_01_000020_create_cities_table',1);
INSERT INTO migrations VALUES(7,'2024_01_01_000030_create_domain_tables',1);
INSERT INTO migrations VALUES(8,'2024_01_01_000040_create_admin_support_tables',1);
INSERT INTO migrations VALUES(9,'2024_01_01_000050_add_phone_auth_tables',1);
INSERT INTO migrations VALUES(10,'2024_01_01_000060_extend_member_features',1);
INSERT INTO migrations VALUES(11,'2024_01_01_000061_make_chat_sessions_member_two_nullable',1);
INSERT INTO migrations VALUES(12,'2024_01_01_000070_expand_user_platforms_for_integration',2);
INSERT INTO migrations VALUES(13,'2024_01_01_000080_add_chat_inbox_and_reply',3);
INSERT INTO migrations VALUES(14,'2024_01_01_000090_add_chat_reads_and_reactions',4);
INSERT INTO migrations VALUES(15,'2024_01_01_000100_add_chat_message_media_kind',5);
INSERT INTO migrations VALUES(16,'2024_01_01_000110_make_random_match_queue_match_preference_nullable',5);
INSERT INTO migrations VALUES(17,'2024_01_01_000120_add_random_match_queue_base_join_cost',5);
INSERT INTO migrations VALUES(18,'2024_01_01_000110_add_chat_message_media_view_settings',6);
INSERT INTO migrations VALUES(19,'2024_01_01_000130_add_customer360_indexes',6);
INSERT INTO migrations VALUES(20,'2024_01_01_000140_add_tags_ai_onboarding_and_profile_photos',6);
INSERT INTO migrations VALUES(21,'2024_01_01_000141_add_behavior_synthesis_to_ai_onboarding_sessions',6);
INSERT INTO migrations VALUES(22,'2024_01_01_000150_add_countries_and_onboarding_match_estimate',6);
INSERT INTO migrations VALUES(23,'2024_01_01_000160_add_pending_location_to_ai_onboarding_sessions',6);
INSERT INTO migrations VALUES(24,'2024_01_01_000170_add_ai_onboarding_steps',6);
INSERT INTO migrations VALUES(25,'2024_01_01_000180_add_photo_skip_to_ai_onboarding_sessions',6);
INSERT INTO migrations VALUES(26,'2024_01_01_000190_add_ai_instructions_to_ai_onboarding_steps',6);
INSERT INTO migrations VALUES(27,'2024_01_01_000200_add_tag_types_to_ai_onboarding_steps',6);
INSERT INTO migrations VALUES(28,'2024_01_01_000210_add_match_feedback_and_tag_translations',6);
INSERT INTO migrations VALUES(29,'2026_06_21_000001_reactivate_chat_sessions_for_messenger_model',6);
INSERT INTO migrations VALUES(30,'2026_06_21_000002_add_messenger_performance_indexes',6);
INSERT INTO migrations VALUES(31,'2026_06_21_000003_add_single_question_only_to_ai_onboarding_steps',6);
INSERT INTO migrations VALUES(32,'2026_06_23_000001_create_ai_match_list_entries_table',6);
INSERT INTO migrations VALUES(33,'2026_06_27_000001_create_push_subscriptions_table',6);
INSERT INTO migrations VALUES(34,'2026_06_28_000001_create_coin_plans_table',6);
INSERT INTO migrations VALUES(35,'2026_06_28_000002_create_payments_table',6);
INSERT INTO migrations VALUES(36,'2026_07_01_000001_add_system_prompts_to_ai_onboarding_steps',6);
INSERT INTO migrations VALUES(37,'2026_07_07_000001_create_truth_or_dare_tables',6);
INSERT INTO migrations VALUES(38,'2026_07_08_000001_add_is_beta_to_users_table',6);
INSERT INTO migrations VALUES(39,'2026_07_08_100001_add_support_feature',6);
INSERT INTO migrations VALUES(40,'2026_07_12_000001_add_collectable_tag_extraction_to_ai_onboarding_sessions',6);
INSERT INTO migrations VALUES(41,'2026_07_12_000002_backfill_tag_collection_ask_prompts',6);
INSERT INTO migrations VALUES(42,'2026_07_13_000001_add_user_account_deletion_fields',6);
INSERT INTO migrations VALUES(43,'2026_07_13_000002_bump_match_preview_candidate_count_to_three',7);
INSERT INTO migrations VALUES(44,'2026_07_13_000003_expire_self_direct_requests_and_add_no_self_pair_check',7);
INSERT INTO migrations VALUES(45,'2026_07_14_000001_add_incoming_chat_requests_index',7);
INSERT INTO migrations VALUES(46,'2026_07_14_000002_add_active_chat_backfill_to_ai_match_list_entries',7);
INSERT INTO migrations VALUES(47,'2024_01_01_000220_add_profile_texts_and_synthesis',8);
INSERT INTO migrations VALUES(48,'2026_07_14_000003_add_onboarding_tag_restart_fields',8);
INSERT INTO migrations VALUES(49,'2026_07_18_000001_add_chat_message_soft_deletes',8);
INSERT INTO migrations VALUES(50,'2026_07_18_000002_add_ok_quick_reply_to_bashe_hardcoded_step',8);
INSERT INTO migrations VALUES(51,'2026_07_18_100001_create_discovery_rules_table',8);
INSERT INTO migrations VALUES(52,'2026_07_19_000001_create_member_search_filter_tables',8);
INSERT INTO migrations VALUES(53,'2026_07_19_000002_add_height_and_own_tags',8);
INSERT INTO migrations VALUES(54,'2026_07_19_000003_add_member_search_height_range_filter',8);
INSERT INTO migrations VALUES(55,'2026_07_19_000004_create_member_likes_table',8);
INSERT INTO migrations VALUES(56,'2026_07_19_000005_seed_like_product_settings',8);
INSERT INTO migrations VALUES(57,'2026_07_22_000001_backfill_tag_collection_choice_options',8);
INSERT INTO migrations VALUES(58,'2026_07_25_120000_normalize_discovery_rule_ranking_configs',8);
INSERT INTO migrations VALUES(59,'2026_07_25_130000_add_edited_at_to_chat_messages',8);
INSERT INTO migrations VALUES(60,'2026_07_27_000001_add_profile_completed_to_users',8);
INSERT INTO migrations VALUES(61,'2026_07_28_000001_add_admin_forced_reonboarding_fields_to_users',8);
INSERT INTO migrations VALUES(62,'2026_07_28_000001_add_chat_session_soft_delete',8);
INSERT INTO migrations VALUES(63,'2026_07_28_000003_create_user_activity_events_table',8);
INSERT INTO migrations VALUES(64,'2026_07_29_000001_extend_system_broadcasts_for_admin_messages',8);
INSERT INTO migrations VALUES(65,'2026_07_29_000002_add_muted_at_to_member_chat_inbox',8);
INSERT INTO migrations VALUES(66,'2026_07_29_000003_add_client_message_id_to_chat_messages',8);
INSERT INTO migrations VALUES(67,'2026_07_30_000001_seed_direct_message_coins_by_gender',8);
INSERT INTO migrations VALUES(68,'2026_07_30_120000_restore_sqlite_support_member_partial_unique',8);
INSERT INTO migrations VALUES(69,'2026_08_03_000001_create_quiz_battle_tables',8);
INSERT INTO migrations VALUES(70,'2026_08_03_000002_add_break_and_boost_to_users',8);
INSERT INTO migrations VALUES(71,'2026_08_03_000003_seed_discovery_boost_settings',8);
INSERT INTO migrations VALUES(72,'2026_08_04_000001_seed_discovery_blended_ranking_settings',8);
INSERT INTO migrations VALUES(73,'2026_08_04_000002_add_blended_ranking_to_discovery_rules',8);
INSERT INTO migrations VALUES(74,'2026_08_04_000003_remove_duplicate_open_user_reports',8);
INSERT INTO migrations VALUES(75,'2026_08_10_000001_grandfather_direct_chat_gate_accepted',8);
INSERT INTO migrations VALUES(76,'2026_08_10_000002_create_tag_pair_match_runs_table',8);
INSERT INTO migrations VALUES(77,'2026_08_11_000001_add_compatibility_text_to_tag_pair_match_runs',8);
INSERT INTO migrations VALUES(78,'2026_08_11_000001_add_has_face_in_profile_to_users',8);
INSERT INTO migrations VALUES(79,'2026_08_11_000001_add_location_geocoding_product_settings',8);
INSERT INTO migrations VALUES(80,'2026_08_11_000001_clear_tag_collection_choice_options',8);
INSERT INTO migrations VALUES(81,'2026_08_11_000002_add_tag_pair_match_compatibility_prompt_setting',8);
INSERT INTO migrations VALUES(82,'2026_08_12_000001_disable_ai_match_daily_reminder',8);
INSERT INTO migrations VALUES(83,'2026_08_16_010121_add_soft_deletes_to_user_profile_photos',8);
INSERT INTO migrations VALUES(84,'2026_09_01_000001_simplify_discovery_feed',8);
INSERT INTO migrations VALUES(85,'2026_09_02_000001_add_own_tag_groups',8);
INSERT INTO migrations VALUES(86,'2026_09_07_000001_add_own_tag_appearance_onboarding_step',8);
INSERT INTO migrations VALUES(87,'2026_09_07_000002_fix_self_appearance_sort_order',8);
INSERT INTO migrations VALUES(88,'2026_09_09_000001_unify_tags_catalog',8);
INSERT INTO migrations VALUES(89,'2026_09_12_000001_create_admin_login_verifications_table',8);
INSERT INTO migrations VALUES(90,'2026_09_12_000002_add_title_to_ai_onboarding_steps',8);
INSERT INTO migrations VALUES(91,'2026_09_12_170000_rebuild_ai_onboarding_tag_questions',8);
INSERT INTO migrations VALUES(92,'2026_09_13_000001_drop_behavior_synthesis_from_ai_onboarding_sessions',8);
INSERT INTO migrations VALUES(93,'2026_09_13_000002_migrate_onboarding_system_prompt_product_settings',8);
INSERT INTO migrations VALUES(94,'2026_09_13_000003_drop_ai_instructions_and_system_prompts_from_ai_onboarding_steps',8);
INSERT INTO migrations VALUES(95,'2026_09_13_000004_clear_location_system_prompt_for_extract_only',8);
INSERT INTO migrations VALUES(96,'2026_09_13_000005_replace_extract_tags_system_prompts',8);
INSERT INTO migrations VALUES(97,'2026_09_13_000006_refresh_catalog_extract_system_prompts',8);
INSERT INTO migrations VALUES(98,'2026_09_13_000007_refresh_desired_extract_match_preview_prompts',8);
INSERT INTO migrations VALUES(99,'2026_09_15_000001_create_account_deletion_survey_tables',8);
INSERT INTO migrations VALUES(100,'2026_09_15_000002_seed_default_account_deletion_questions',8);
INSERT INTO migrations VALUES(101,'2026_09_22_000001_create_member_profile_views_table',8);
INSERT INTO migrations VALUES(102,'2026_09_22_000002_seed_profile_view_product_settings',8);
INSERT INTO migrations VALUES(103,'2026_09_26_000001_create_plan_tables',8);
INSERT INTO migrations VALUES(104,'2026_09_26_000002_seed_default_plans',8);
INSERT INTO migrations VALUES(105,'2026_09_26_000003_drop_coin_economy_tables',8);
INSERT INTO migrations VALUES(106,'2026_09_29_000001_add_looking_for_to_users_table',9);
INSERT INTO migrations VALUES(107,'2026_09_29_000002_add_looking_for_onboarding_step',9);
INSERT INTO migrations VALUES(108,'2026_09_29_000003_create_user_more_infos_table',9);
INSERT INTO migrations VALUES(109,'2026_09_30_000001_create_onboarding_match_preview_impressions_table',10);
INSERT INTO migrations VALUES(110,'2026_10_03_000001_seed_discovery_exhausted_cooldown_settings',11);
INSERT INTO migrations VALUES(111,'2026_10_03_000002_create_discovery_impressions_table',11);
INSERT INTO migrations VALUES(112,'2026_10_03_000003_apply_plan_policy_overhaul_9_0_0',11);
INSERT INTO migrations VALUES(113,'2026_10_03_000004_create_referral_milestone_claims_table',11);
INSERT INTO migrations VALUES(114,'2026_10_11_000001_create_user_geos_table',11);
