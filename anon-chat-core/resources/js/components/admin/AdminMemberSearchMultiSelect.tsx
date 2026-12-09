import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { Search, X } from 'lucide-react';
import { adminMembersApi } from '@/api/admin/members';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { UserDisplayName, VerifiedBadge } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { cn } from '@/lib/utils';
import type { AdminMemberSummary } from '@/types/admin';

export interface AdminMemberPickerValue {
    id: number;
    display_name: string | null;
    verification_status?: string | null;
}

interface AdminMemberSearchMultiSelectProps {
    value: AdminMemberPickerValue[];
    onChange: (next: AdminMemberPickerValue[]) => void;
    disabled?: boolean;
    className?: string;
}

function memberLabel(member: AdminMemberPickerValue): string {
    return member.display_name?.trim() || `#${member.id}`;
}

function initials(name: string | null, id: number): string {
    const source = name?.trim() || String(id);
    return source.slice(0, 2).toUpperCase();
}

export function AdminMemberSearchMultiSelect({
    value,
    onChange,
    disabled = false,
    className,
}: AdminMemberSearchMultiSelectProps) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const [debouncedQuery, setDebouncedQuery] = useState('');
    const [open, setOpen] = useState(false);

    useEffect(() => {
        const timer = window.setTimeout(() => setDebouncedQuery(query.trim()), 300);
        return () => window.clearTimeout(timer);
    }, [query]);

    const selectedIds = useMemo(() => new Set(value.map((m) => m.id)), [value]);

    const { data, isFetching } = useQuery({
        queryKey: ['admin-member-picker', debouncedQuery],
        queryFn: () =>
            adminMembersApi.search({
                q: debouncedQuery || undefined,
                per_page: 8,
            }),
        enabled: open && debouncedQuery.length >= 2,
    });

    const results = (data?.data ?? []).filter((member) => !selectedIds.has(member.id));

    const addMember = (member: AdminMemberSummary) => {
        onChange([
            ...value,
            {
                id: member.id,
                display_name: member.display_name,
                verification_status: member.verification_status,
            },
        ]);
        setQuery('');
        setOpen(false);
    };

    const removeMember = (id: number) => {
        onChange(value.filter((member) => member.id !== id));
    };

    return (
        <div className={cn('space-y-3', className)}>
            <div className="flex flex-wrap gap-2">
                {value.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('admin.betaUsers.emptySelection')}</p>
                ) : (
                    value.map((member) => (
                        <Badge
                            key={member.id}
                            variant="secondary"
                            className="flex items-center gap-2 rounded-full py-1.5 pl-1.5 pr-2"
                        >
                            <Avatar className="h-6 w-6">
                                <AvatarFallback className="text-[10px]">
                                    {initials(member.display_name, member.id)}
                                </AvatarFallback>
                            </Avatar>
                            <span className="max-w-[160px] truncate text-xs font-medium">
                                {memberLabel(member)}
                            </span>
                            <button
                                type="button"
                                className="rounded-full p-0.5 text-muted-foreground hover:bg-background hover:text-foreground"
                                onClick={() => removeMember(member.id)}
                                disabled={disabled}
                                aria-label={t('common.remove')}
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        </Badge>
                    ))
                )}
            </div>

            <div className="relative">
                <Search className="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    value={query}
                    onChange={(e) => {
                        setQuery(e.target.value);
                        setOpen(true);
                    }}
                    onFocus={() => setOpen(true)}
                    placeholder={t('admin.betaUsers.searchPlaceholder')}
                    className="ps-9"
                    disabled={disabled}
                />

                {open && debouncedQuery.length >= 2 && (
                    <div className="absolute z-20 mt-2 w-full overflow-hidden rounded-xl border border-border bg-card shadow-lg">
                        {isFetching ? (
                            <div className="space-y-2 p-3">
                                <Skeleton className="h-10 w-full" />
                                <Skeleton className="h-10 w-full" />
                            </div>
                        ) : results.length === 0 ? (
                            <p className="px-4 py-3 text-sm text-muted-foreground">
                                {t('admin.betaUsers.noResults')}
                            </p>
                        ) : (
                            <ul className="max-h-64 overflow-y-auto py-1">
                                {results.map((member) => (
                                    <li key={member.id}>
                                        <button
                                            type="button"
                                            className="flex w-full items-center gap-3 px-4 py-2.5 text-start transition-colors hover:bg-muted/60"
                                            onClick={() => addMember(member)}
                                        >
                                            <Avatar className="h-9 w-9">
                                                <AvatarFallback>
                                                    {initials(member.display_name, member.id)}
                                                </AvatarFallback>
                                            </Avatar>
                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-center gap-1.5">
                                                    <UserDisplayName
                                                        name={member.display_name}
                                                        verified={isVerifiedMember(member)}
                                                        className="truncate text-sm font-medium"
                                                    />
                                                    {isVerifiedMember(member) ? <VerifiedBadge /> : null}
                                                </div>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    #{member.id}
                                                    {member.platforms?.[0]
                                                        ? ` · ${member.platforms[0].platform}`
                                                        : ''}
                                                </p>
                                            </div>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
            </div>

            {open && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="text-muted-foreground"
                    onClick={() => setOpen(false)}
                >
                    {t('common.close')}
                </Button>
            )}
        </div>
    );
}
