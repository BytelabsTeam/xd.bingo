<?php

namespace App\Enums;

enum MemberEventType: string
{
    case MatchFound = 'MatchFound';
    case ChatMessageReceived = 'ChatMessageReceived';
    case ChatEnded = 'ChatEnded';
    case ChatRequestReceived = 'ChatRequestReceived';
    case ChatRequestUpdated = 'ChatRequestUpdated';
    case LikedYou = 'LikedYou';
    case LikesMatched = 'LikesMatched';
    case ProfileViewed = 'ProfileViewed';
    case AnonymousMessageReceived = 'AnonymousMessageReceived';
    case WalletBalanceChanged = 'WalletBalanceChanged';
    case DiscoveryListRefreshed = 'DiscoveryListRefreshed';
    case ProfileRevealed = 'ProfileRevealed';
    case ReferralQualified = 'ReferralQualified';
    case ReferralMilestoneReached = 'ReferralMilestoneReached';
    case AiMatchDailyReady = 'AiMatchDailyReady';
    case OnboardingIncompleteReminder = 'OnboardingIncompleteReminder';
    case GameStarted = 'GameStarted';
    case GameEnded = 'GameEnded';
    case TruthOrDareMatchFound = 'TruthOrDareMatchFound';
    case QuizBattleMatchFound = 'QuizBattleMatchFound';
    case QuizBattleYourTurnToAnswer = 'QuizBattleYourTurnToAnswer';
    case QuizBattleYourTurnToPickCategory = 'QuizBattleYourTurnToPickCategory';
    case SupportUserMessageReceived = 'SupportUserMessageReceived';
    case SupportAgentActivity = 'SupportAgentActivity';
    case PaymentInitiated = 'PaymentInitiated';
    case PaymentCompleted = 'PaymentCompleted';
    case AdminMessage = 'AdminMessage';
    case AdminLoginOtp = 'AdminLoginOtp';
}
