<?php

namespace App\Support;

enum ApiErrorCode: string
{
    case AuthUnauthenticated = 'auth.unauthenticated';
    case AuthIntegrationRequired = 'auth.integration_required';
    case AuthInsufficientTokenScope = 'auth.insufficient_token_scope';
    case AuthAdminRequired = 'auth.admin_required';
    case AuthSupportAgentRequired = 'auth.support_agent_required';
    case AuthRegistrationExpired = 'auth.registration_expired';
    case AuthPhoneExists = 'auth.phone_exists';
    case AuthVerificationCodeExpired = 'auth.verification_code_expired';
    case AuthTooManyVerificationAttempts = 'auth.too_many_verification_attempts';
    case AuthAdminLoginNotFound = 'auth.admin_login_not_found';
    case AuthCannotRevokeLastAdmin = 'auth.cannot_revoke_last_admin';
    case AuthAdminAlreadyAdmin = 'auth.admin_already_admin';


    case AccountSuspended = 'account.suspended';
    case AccountBanned = 'account.banned';
    case AccountDeleted = 'account.deleted';
    case AccountDeletionConfirmationInvalid = 'account.deletion_confirmation_invalid';
    case AccountDeletionSurveyIncomplete = 'account.deletion_survey_incomplete';
    case AccountDeletionSurveyInvalidAnswer = 'account.deletion_survey_invalid_answer';
    case AccountDeletionAdminForbidden = 'account.deletion_admin_forbidden';

    case PlanAccessDenied = 'plan.access_denied';
    case PlanQuotaExceeded = 'plan.quota_exceeded';
    case PlanInactive = 'plan.inactive';

    case ChatNotParticipant = 'chat.not_participant';
    case ChatCannotSend = 'chat.cannot_send';
    case ChatPartnerDeleted = 'chat.partner_deleted';
    case ChatCannotShareProfile = 'chat.cannot_share_profile';
    case ChatProfileShareRandomOnly = 'chat.profile_share_random_only';
    case ChatInvalidReply = 'chat.invalid_reply';
    case ChatCannotReactSystem = 'chat.cannot_react_system';
    case ChatCannotDeleteSystem = 'chat.cannot_delete_system';
    case ChatCannotDeleteOthers = 'chat.cannot_delete_others';
    case ChatCannotEditSystem = 'chat.cannot_edit_system';
    case ChatCannotEditOthers = 'chat.cannot_edit_others';
    case ChatCannotEditContentType = 'chat.cannot_edit_content_type';
    case ChatEditWindowExpired = 'chat.edit_window_expired';
    case ChatEditBodyRequired = 'chat.edit_body_required';
    case ChatMessageNotFound = 'chat.message_not_found';
    case ChatInvalidReadCursor = 'chat.invalid_read_cursor';
    case ChatNoInboxEntry = 'chat.no_inbox_entry';
    case ChatUnmatched = 'chat.unmatched';
    case ChatAlreadyUnmatched = 'chat.already_unmatched';
    case ChatCannotUnmatch = 'chat.cannot_unmatch';
    case ChatMediaTooLarge = 'chat.media_too_large';
    case ChatMediaTypeNotAllowed = 'chat.media_type_not_allowed';
    case ChatMediaViewNotRestricted = 'chat.media_view_not_restricted';
    case ChatMediaViewExpired = 'chat.media_view_expired';

    case MatchingAlreadyInQueue = 'matching.already_in_queue';
    case MatchingInvalidRevealSession = 'matching.invalid_reveal_session';
    case MatchingDisplayNameRequired = 'matching.display_name_required';
    case MatchingGenderRequired = 'matching.gender_required';
    case MatchingBirthDateRequired = 'matching.birth_date_required';
    case MatchingOnboardingRequired = 'matching.onboarding_required';
    case MatchingPhotoFaceRequired = 'matching.photo_face_required';
    case MatchingGenderRequiredNoFilters = 'matching.gender_required_no_filters';

    case ChatRequestSelf = 'chat_request.self';
    case ChatRequestAlreadyExists = 'chat_request.already_exists';
    case ChatRequestPendingLimit = 'chat_request.pending_limit';
    case ChatRequestNotPending = 'chat_request.not_pending';
    case ChatRequestOnlySenderCancel = 'chat_request.only_sender_cancel';
    case ChatRequestCannotCancel = 'chat_request.cannot_cancel';
    case ChatRequestNotParticipant = 'chat_request.not_participant';
    case ChatRequestOnlyRecipient = 'chat_request.only_recipient';

    case ProfileFieldLocked = 'profile.field_locked';
    case ProfileCityProvinceMismatch = 'profile.city_province_mismatch';
    case ProfileMaxPhotosReached = 'profile.max_photos_reached';
    case ProfileOwnTagsMaxExceeded = 'profile.own_tags_max_exceeded';
    case ProfileOwnTagsInvalid = 'profile.own_tags_invalid';
    case ProfileOwnTagsGroupInvalid = 'profile.own_tags_group_invalid';
    case ProfileDesiredTagsInvalid = 'profile.desired_tags_invalid';
    case ProfileDesiredTagsGroupInvalid = 'profile.desired_tags_group_invalid';
    case ProfilePhotoNotFound = 'profile.photo_not_found';
    case ProfilePhotoOrderInvalid = 'profile.photo_order_invalid';
    case ProfileNoFaceDetected = 'profile.no_face_detected';
    case ProfilePrimaryFaceRequired = 'profile.primary_face_required';
    case ProfilePrimaryPhotoNotDeletable = 'profile.primary_photo_not_deletable';
    case ProfilePrimaryRequiresFace = 'profile.primary_requires_face';

    case DiscoveryLoadInOrder = 'discovery.load_in_order';
    case DiscoveryCannotReportSelf = 'discovery.cannot_report_self';
    case DiscoveryCannotSeenSelf = 'discovery.cannot_seen_self';
    case DiscoveryAlreadyReported = 'discovery.already_reported';

    case MemberSearchExpired = 'member_search.expired';
    case MemberSearchNoFilters = 'member_search.no_filters';
    case MemberSearchCityProvinceMismatch = 'member_search.city_province_mismatch';

    case SafetyCannotBlockSelf = 'safety.cannot_block_self';
    case SafetyBlocked = 'safety.blocked';

    case ReferralAlreadyApplied = 'referral.already_applied';
    case ReferralInvalidCode = 'referral.invalid_code';
    case ReferralSelfReferral = 'referral.self_referral';
    case ReferralGraceExpired = 'referral.grace_expired';

    case VerificationAlreadyVerified = 'verification.already_verified';
    case VerificationFailed = 'verification.failed';

    case AnonymousLinkSelfMessage = 'anonymous_link.self_message';
    case AnonymousLinkNotAllowed = 'anonymous_link.not_allowed';
    case AnonymousLinkBlockTargetRequired = 'anonymous_link.block_target_required';
    case AnonymousLinkSenderBlocked = 'anonymous_link.sender_blocked';
    case AnonymousLinkInvalidThread = 'anonymous_link.invalid_thread';
    case AnonymousLinkNoAccess = 'anonymous_link.no_access';

    case DirectChatSelfMessage = 'direct_chat.self_message';
    case DirectChatNotPending = 'direct_chat.not_pending';
    case DirectChatOnlyRecipient = 'direct_chat.only_recipient';
    case DirectChatDeclined = 'direct_chat.declined';
    case DirectChatAwaitingAcceptance = 'direct_chat.awaiting_acceptance';

    case AccountPlatformNotLinked = 'account.platform_not_linked';
    case AccountInvalidPlatform = 'account.invalid_platform';

    case OnboardingAlreadyCompleted = 'onboarding.already_completed';
    case OnboardingNoSession = 'onboarding.no_session';
    case OnboardingRequirementsNotMet = 'onboarding.requirements_not_met';
    case OnboardingPhotoFaceMissing = 'onboarding.photo_face_missing';
    case OnboardingPhotoNotSkippable = 'onboarding.photo_not_skippable';
    case OnboardingPhotoNotActive = 'onboarding.photo_not_active';
    case OnboardingTagRestartNotAvailable = 'onboarding.tag_restart_not_available';
    case OnboardingTagRestartNotCompleted = 'onboarding.tag_restart_not_completed';
    case OnboardingForcedReonboardingNotCompleted = 'onboarding.forced_reonboarding_not_completed';
    case OnboardingFullRestartForbidden = 'onboarding.full_restart_forbidden';

    case LocationInvalidCity = 'location.invalid_city';

    case AiOnboardingNoDefault = 'ai_onboarding.no_default';
    case AiOnboardingStepNotFound = 'ai_onboarding.step_not_found';

    case AiMatchProfileLocked = 'ai_match.profile_locked';
    case AiMatchCandidateNotFound = 'ai_match.candidate_not_found';
    case AiMatchAlreadyUnlocked = 'ai_match.already_unlocked';

    case TagPairMatchNoneFound = 'tag_pair_match.none_found';
    case TagPairMatchRunNotFound = 'tag_pair_match.run_not_found';

    case LikeSelf = 'like.self';
    case LikeAlreadyLiked = 'like.already_liked';
    case LikeNotFound = 'like.not_found';
    case LikeAlreadyUnlocked = 'like.already_unlocked';

    case ProfileViewSelf = 'profile_view.self';
    case ProfileViewNotFound = 'profile_view.not_found';
    case ProfileViewAlreadyUnlocked = 'profile_view.already_unlocked';

    case PaymentPlanInactive = 'payment.plan_inactive';
    case PaymentAmountTooLow = 'payment.amount_too_low';
    case PaymentGatewayError = 'payment.gateway_error';

    case GameNotEligibleSession = 'game.not_eligible_session';
    case GameAlreadyActive = 'game.already_active';
    case GameNotActive = 'game.not_active';
    case GameInvalidAction = 'game.invalid_action';
    case GameInvalidCategory = 'game.invalid_category';
    case GameNoQuestions = 'game.no_questions';
    case GameAlreadyInQueue = 'game.already_in_queue';
    case GameAiUnavailable = 'game.ai_unavailable';

    case FeatureDisabled = 'feature.disabled';

    case HttpMemberRetired = 'http.member_retired';
    case RpcHttpOnly = 'rpc.http_only';
    case RpcInternalError = 'rpc.internal_error';

    case AdminDiscoveryRuleTemplateProtected = 'admin.discovery_rule_template_protected';
    case AdminMessageNoActivePlatform = 'admin.message_no_active_platform';
    case AdminMessageDeliveryFailed = 'admin.message_delivery_failed';
    case AdminBroadcastMediaNotFound = 'admin.broadcast_media_not_found';
    case AdminFaceDetectionScanInProgress = 'admin.face_detection_scan_in_progress';
    case AdminMemberRepairNotNeeded = 'admin.member_repair_not_needed';
    case AdminMemberRepairNoTranscript = 'admin.member_repair_no_transcript';
    case AdminAiUnavailable = 'admin.ai_unavailable';
    case AdminTagInUse = 'admin.tag_in_use';
    case AdminTagMergeSame = 'admin.tag_merge_same';
    case AdminTagMergeTypeMismatch = 'admin.tag_merge_type_mismatch';
    case AdminTagDuplicateName = 'admin.tag_duplicate_name';
    case AdminCityDuplicateName = 'admin.city_duplicate_name';
    case AdminProvinceDuplicateName = 'admin.province_duplicate_name';
}
