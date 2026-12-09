import type { VerificationStatus } from '@/types/api';

export function isVerifiedMember(status: VerificationStatus | null | undefined): boolean {
    return status === 'Verified';
}
