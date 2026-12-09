<?php

namespace App\Enums;

enum ConversationState: string
{
    case MainMenu = 'MainMenu';
    case OnboardingWizard = 'OnboardingWizard';
    case ProfileWizard = 'ProfileWizard';
    case RandomMatchMenu = 'RandomMatchMenu';
    case RandomMatchSearching = 'RandomMatchSearching';
    case ChatActive = 'ChatActive';
    case InboxList = 'InboxList';
    case InboxThread = 'InboxThread';
    case DiscoveryBrowse = 'DiscoveryBrowse';
    case DirectRequestIncoming = 'DirectRequestIncoming';
    case DirectRequestOutgoing = 'DirectRequestOutgoing';
    case AnonymousLinkMenu = 'AnonymousLinkMenu';
    case AnonymousLinkInbox = 'AnonymousLinkInbox';
    case AnonymousLinkThread = 'AnonymousLinkThread';
    case WalletMenu = 'WalletMenu';
    case ReferralMenu = 'ReferralMenu';
    case VerificationWizard = 'VerificationWizard';
    case SafetyMenu = 'SafetyMenu';
    case SettingsMenu = 'SettingsMenu';
    case NotificationsMenu = 'NotificationsMenu';
}
