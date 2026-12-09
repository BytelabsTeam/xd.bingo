import { useEffect, useRef, useState } from 'react';
import { Camera, Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { profileApi } from '@/api/profile';
import { locationApi } from '@/api/location';
import { ownTagsApi } from '@/api/ownTags';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { JalaliDatePicker } from '@/components/ui/jalali-date-picker';
import { Textarea } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useToast } from '@/components/ui/toast';
import { cn } from '@/lib/utils';
import { isValidDisplayName } from '@/lib/display-name';
import type {
    Gender,
    OwnTag,
    OwnTagGroup,
    ProfileMoreInfoEnumGroup,
    TagType,
} from '@/types/api';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

const OWN_TAG_CATEGORIES: Exclude<TagType, 'Behavior'>[] = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
];

/** Radix Select cannot use empty string; map clear ↔ null. */
const MORE_INFO_NONE = '__none__';

function chipClass(selected: boolean): string {
    return cn(
        'rounded-full border px-3 py-1.5 text-sm',
        selected ? 'border-brand bg-brand/10 text-brand' : 'border-border bg-card text-foreground',
    );
}

function enumSelectValue(value: string | null | undefined): string {
    return value && value !== '' ? value : MORE_INFO_NONE;
}

function enumSelectToNull(value: string): string | null {
    return value === MORE_INFO_NONE ? null : value;
}

export function ProfileEditPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { toast } = useToast();
    const [loading, setLoading] = useState(false);
    const ownTagsSeededForProfileId = useRef<number | null>(null);

    const { data: profile } = useQuery({
        queryKey: ['profile'],
        queryFn: profileApi.get,
    });

    const { data: ownTagsCatalog } = useQuery({
        queryKey: ['own-tags'],
        queryFn: () => ownTagsApi.list(),
    });

    const {
        data: moreInfoOptions,
        isError: moreInfoOptionsError,
        isLoading: moreInfoOptionsLoading,
    } = useQuery({
        queryKey: ['profile', 'more-info-options'],
        queryFn: profileApi.getMoreInfoOptions,
    });

    const [displayName, setDisplayName] = useState('');
    const [gender, setGender] = useState<Gender | ''>('');
    const [birthDate, setBirthDate] = useState('');
    const [height, setHeight] = useState('');
    const [provinceId, setProvinceId] = useState('');
    const [cityId, setCityId] = useState('');
    const [bio, setBio] = useState('');
    const [job, setJob] = useState('');
    const [education, setEducation] = useState<string | null>(null);
    const [fieldOfStudy, setFieldOfStudy] = useState('');
    const [exercise, setExercise] = useState<string | null>(null);
    const [drinking, setDrinking] = useState<string | null>(null);
    const [smoking, setSmoking] = useState<string | null>(null);
    const [selectedOwnTagIds, setSelectedOwnTagIds] = useState<number[]>([]);
    const [avatarPreview, setAvatarPreview] = useState<string | null>(null);
    const [uploadingAvatar, setUploadingAvatar] = useState(false);
    const [uploadingSecondary, setUploadingSecondary] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const secondaryInputRef = useRef<HTMLInputElement>(null);

    const isVerified = profile?.verification_status === 'Verified';
    const primaryPhoto = profile?.photos?.find((p) => p.is_primary) ?? null;
    const secondaryPhotos = (profile?.photos ?? []).filter((p) => !p.is_primary);
    const avatarUrl =
        avatarPreview ??
        primaryPhoto?.url ??
        (profile?.avatar_path ? `/storage/${profile.avatar_path}` : null);
    const initials = displayName.slice(0, 2).toUpperCase() || '?';
    const catalogTags = ownTagsCatalog?.data ?? [];
    const catalogById = new Map(catalogTags.map((tag) => [tag.id, tag]));
    const appearanceGroups = (ownTagsCatalog?.groups ?? []).filter((group) => {
        if (group.category !== 'Appearance') return false;
        if (!group.visible_to_gender) return true;
        return gender !== '' && group.visible_to_gender === gender;
    });
    const jobMax = moreInfoOptions?.text_fields.job.max_length ?? 20;
    const fieldOfStudyMax = moreInfoOptions?.text_fields.field_of_study.max_length ?? 20;

    const handlePrimaryPhotoChange = async (file: File) => {
        setUploadingAvatar(true);
        try {
            await profileApi.uploadOrReplacePrimary(file);
            setAvatarPreview(URL.createObjectURL(file));
            await queryClient.invalidateQueries({ queryKey: ['profile'] });
            await queryClient.invalidateQueries({ queryKey: ['member'] });
            toast({ title: t('profile.avatarSaved') });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setUploadingAvatar(false);
        }
    };

    const handleSecondaryPhotosChange = async (files: FileList | null) => {
        if (!files || files.length === 0) return;
        setUploadingSecondary(true);
        try {
            await profileApi.uploadSecondaryPhotos(Array.from(files));
            await queryClient.invalidateQueries({ queryKey: ['profile'] });
            await queryClient.invalidateQueries({ queryKey: ['member'] });
            toast({ title: t('profile.photosSaved', { defaultValue: 'Photos saved' }) });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setUploadingSecondary(false);
        }
    };

    const handleDeleteSecondary = async (photoId: number) => {
        try {
            await profileApi.deletePhoto(photoId);
            await queryClient.invalidateQueries({ queryKey: ['profile'] });
            await queryClient.invalidateQueries({ queryKey: ['member'] });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        }
    };

    useEffect(() => {
        if (profile) {
            setDisplayName(profile.display_name ?? '');
            setGender(profile.gender ?? '');
            setBirthDate(profile.birth_date ?? '');
            setHeight(profile.height != null ? String(profile.height) : '');
            setProvinceId(profile.province ? String(profile.province.id) : '');
            setCityId(profile.city ? String(profile.city.id) : '');
            setBio(profile.bio ?? '');
            const more = profile.more_info;
            setJob(more?.job ?? '');
            setEducation(more?.education ?? null);
            setFieldOfStudy(more?.field_of_study ?? '');
            setExercise(more?.exercise ?? null);
            setDrinking(more?.drinking ?? null);
            setSmoking(more?.smoking ?? null);
        }
    }, [profile]);

    useEffect(() => {
        if (!profile || !ownTagsCatalog) return;
        if (ownTagsSeededForProfileId.current === profile.id) return;
        const activeIds = new Set(ownTagsCatalog.data.map((tag) => tag.id));
        setSelectedOwnTagIds(
            (profile.own_tags ?? []).map((tag) => tag.id).filter((id) => activeIds.has(id)),
        );
        ownTagsSeededForProfileId.current = profile.id;
    }, [profile, ownTagsCatalog]);

    const { data: provinces = [] } = useQuery({
        queryKey: ['provinces'],
        queryFn: locationApi.provinces,
    });

    const { data: cities = [] } = useQuery({
        queryKey: ['cities', provinceId],
        queryFn: () => locationApi.cities(Number(provinceId)),
        enabled: !!provinceId,
    });

    const toggleGroupedOwnTag = (tag: OwnTag, group: OwnTagGroup) => {
        const groupTagIds = new Set((group.tags ?? []).map((item) => item.id));
        setSelectedOwnTagIds((prev) => {
            const selectedInGroup = prev.filter((id) => groupTagIds.has(id));
            if (prev.includes(tag.id)) {
                return prev.filter((id) => id !== tag.id);
            }
            if (group.selection_mode === 'single') {
                return [...prev.filter((id) => !groupTagIds.has(id)), tag.id];
            }
            if (selectedInGroup.length >= group.max_selections) {
                toast({
                    title: t('profile.ownTagsGroupMax', {
                        group: group.name,
                        max: group.max_selections,
                    }),
                    variant: 'destructive',
                });
                return prev;
            }
            return [...prev, tag.id];
        });
    };

    const toggleUngroupedOwnTag = (id: number) => {
        setSelectedOwnTagIds((prev) => {
            if (prev.includes(id)) {
                return prev.filter((x) => x !== id);
            }
            return [...prev, id];
        });
    };

    const handleSave = async () => {
        const trimmedName = displayName.trim();
        if (!isValidDisplayName(trimmedName)) {
            toast({
                title: t('common.error'),
                description: t('validation.displayNameCharset'),
                variant: 'destructive',
            });
            return;
        }

        setLoading(true);
        try {
            const heightValue = height.trim() === '' ? null : Number(height);
            const visibleGroupIds = new Set(appearanceGroups.map((group) => group.id));
            const payloadIds = selectedOwnTagIds.filter((id) => {
                const tag = catalogById.get(id);
                if (!tag) return false;
                if (tag.category !== 'Appearance') return true;
                return tag.group_id != null && visibleGroupIds.has(tag.group_id);
            });
            await profileApi.update({
                display_name: trimmedName,
                ...(!isVerified && gender ? { gender: gender as Gender } : {}),
                ...(!isVerified && birthDate ? { birth_date: birthDate } : {}),
                province_id: provinceId ? Number(provinceId) : undefined,
                city_id: cityId ? Number(cityId) : undefined,
                bio: bio.trim() || null,
                height: heightValue,
                own_tag_ids: payloadIds,
                job: job.trim() || null,
                education,
                field_of_study: fieldOfStudy.trim() || null,
                exercise,
                drinking,
                smoking,
            });
            await queryClient.invalidateQueries({ queryKey: ['profile'] });
            await queryClient.invalidateQueries({ queryKey: ['member'] });
            toast({ title: t('profile.saved') });
            navigate('/profile');
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setLoading(false);
        }
    };

    const renderTagChip = (tag: OwnTag, onToggle: () => void) => {
        const selected = selectedOwnTagIds.includes(tag.id);
        return (
            <button key={tag.id} type="button" onClick={onToggle} className={chipClass(selected)}>
                {tag.name}
            </button>
        );
    };

    const renderEnumSelect = (
        label: string,
        value: string | null,
        onChange: (next: string | null) => void,
        group: ProfileMoreInfoEnumGroup | undefined,
    ) => (
        <div className="space-y-2">
            <label className="text-sm font-medium">{label}</label>
            <Select
                value={enumSelectValue(value)}
                onValueChange={(v) => onChange(enumSelectToNull(v))}
                disabled={!group}
            >
                <SelectTrigger>
                    <SelectValue placeholder={t('profile.moreInfoNone')} />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={MORE_INFO_NONE}>{t('profile.moreInfoNone')}</SelectItem>
                    {(group?.options ?? []).map((option) => (
                        <SelectItem key={option.id} value={option.id}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );

    return (
        <PageTransition>
            <TopBar title={t('profile.editTitle')} />

            <PageScroll className="flex flex-col gap-5 p-6">
                <div className="flex flex-col items-center gap-4">
                    <div className="flex w-full items-start justify-center gap-3">
                        <button
                            type="button"
                            className="relative shrink-0"
                            onClick={() => fileInputRef.current?.click()}
                            disabled={uploadingAvatar}
                        >
                            {avatarUrl ? (
                                <Avatar className="h-28 w-28">
                                    <AvatarImage src={avatarUrl} alt="" />
                                    <AvatarFallback className="text-lg">{initials}</AvatarFallback>
                                </Avatar>
                            ) : (
                                <div className="flex h-28 w-28 flex-col items-center justify-center rounded-full border-2 border-dashed border-brand/40 bg-brand/5 px-3 text-center">
                                    <Camera className="mb-1 h-5 w-5 text-brand" />
                                    <span className="text-[11px] leading-tight text-brand">
                                        {t('profile.primaryFaceRequired', {
                                            defaultValue: 'عکس با چهره باید اینجا قرار بگیرد',
                                        })}
                                    </span>
                                </div>
                            )}
                            <span className="absolute bottom-0 end-0 flex h-8 w-8 items-center justify-center rounded-full border-2 border-background bg-brand text-brand-foreground">
                                {uploadingAvatar ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <Camera className="h-4 w-4" />
                                )}
                            </span>
                        </button>
                        <div className="flex max-w-[9rem] flex-wrap gap-2">
                            {secondaryPhotos.map((photo) => (
                                <div key={photo.id} className="relative">
                                    <img
                                        src={photo.url}
                                        alt=""
                                        className="h-14 w-14 rounded-xl object-cover"
                                    />
                                    <button
                                        type="button"
                                        className="absolute -end-1 -top-1 flex h-5 w-5 items-center justify-center rounded-full bg-destructive text-[10px] text-destructive-foreground"
                                        onClick={() => void handleDeleteSecondary(photo.id)}
                                        aria-label="Delete"
                                    >
                                        ×
                                    </button>
                                </div>
                            ))}
                            <button
                                type="button"
                                className="flex h-14 w-14 items-center justify-center rounded-xl border border-dashed border-border text-muted-foreground"
                                onClick={() => secondaryInputRef.current?.click()}
                                disabled={uploadingSecondary}
                            >
                                {uploadingSecondary ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    '+'
                                )}
                            </button>
                        </div>
                    </div>
                    <input
                        ref={fileInputRef}
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={(e) => {
                            const file = e.target.files?.[0];
                            if (file) void handlePrimaryPhotoChange(file);
                            e.target.value = '';
                        }}
                    />
                    <input
                        ref={secondaryInputRef}
                        type="file"
                        accept="image/*"
                        multiple
                        className="hidden"
                        onChange={(e) => {
                            void handleSecondaryPhotosChange(e.target.files);
                            e.target.value = '';
                        }}
                    />
                    <p className="text-xs text-muted-foreground">
                        {t('profile.primaryFaceHint', {
                            defaultValue: 'عکس اصلی باید چهره داشته باشد؛ بقیه عکس‌ها اختیاری‌اند.',
                        })}
                    </p>
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium">{t('onboarding.nameTitle')}</label>
                    <Input value={displayName} onChange={(e) => setDisplayName(e.target.value)} maxLength={255} />
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium">{t('onboarding.genderTitle')}</label>
                    {isVerified ? (
                        <p className="text-sm text-muted-foreground">{t('profile.lockedField')}</p>
                    ) : (
                        <div className="grid grid-cols-3 gap-2">
                            {(['Male', 'Female', 'Other'] as const).map((value) => (
                                <button
                                    key={value}
                                    type="button"
                                    onClick={() => setGender(value)}
                                    className={cn(
                                        'rounded-xl border py-3 text-sm font-medium',
                                        gender === value
                                            ? 'border-brand bg-brand/5 text-brand'
                                            : 'border-border bg-card text-foreground',
                                    )}
                                >
                                    {t(`onboarding.${value === 'Male' ? 'male' : value === 'Female' ? 'female' : 'other'}`)}
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium">{t('onboarding.birthDateTitle')}</label>
                    {isVerified ? (
                        <p className="text-sm text-muted-foreground">{t('profile.lockedField')}</p>
                    ) : (
                        <JalaliDatePicker value={birthDate} onChange={setBirthDate} />
                    )}
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium">{t('profile.height')}</label>
                    <Input
                        type="number"
                        inputMode="numeric"
                        min={100}
                        max={250}
                        value={height}
                        onChange={(e) => setHeight(e.target.value)}
                        placeholder={t('profile.heightPlaceholder')}
                    />
                    <p className="text-xs text-muted-foreground">{t('profile.heightHint')}</p>
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium">{t('onboarding.province')}</label>
                    <Select value={provinceId} onValueChange={(v) => { setProvinceId(v); setCityId(''); }}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('onboarding.selectProvince')} />
                        </SelectTrigger>
                        <SelectContent>
                            {provinces.map((p) => (
                                <SelectItem key={p.id} value={String(p.id)}>{p.name}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium">{t('onboarding.city')}</label>
                    <Select value={cityId} onValueChange={setCityId} disabled={!provinceId}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('onboarding.selectCity')} />
                        </SelectTrigger>
                        <SelectContent>
                            {cities.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium">{t('profile.bio')}</label>
                    <Textarea value={bio} onChange={(e) => setBio(e.target.value)} maxLength={2000} />
                </div>

                <div className="space-y-4 rounded-xl border border-border p-4">
                    <div>
                        <p className="text-sm font-medium">{t('profile.moreInfo')}</p>
                        <p className="text-xs text-muted-foreground">{t('profile.moreInfoHint')}</p>
                    </div>

                    {moreInfoOptionsLoading ? (
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Loader2 className="h-4 w-4 animate-spin" />
                            {t('common.loading')}
                        </div>
                    ) : moreInfoOptionsError ? (
                        <p className="text-sm text-destructive">{t('profile.moreInfoOptionsError')}</p>
                    ) : (
                        <>
                            <div className="space-y-2">
                                <label className="text-sm font-medium">{t('profile.job')}</label>
                                <Input
                                    value={job}
                                    onChange={(e) => setJob(e.target.value.slice(0, jobMax))}
                                    maxLength={jobMax}
                                    placeholder={t('profile.jobPlaceholder')}
                                />
                            </div>

                            {renderEnumSelect(
                                t('profile.education'),
                                education,
                                setEducation,
                                moreInfoOptions?.education,
                            )}

                            <div className="space-y-2">
                                <label className="text-sm font-medium">{t('profile.fieldOfStudy')}</label>
                                <Input
                                    value={fieldOfStudy}
                                    onChange={(e) => setFieldOfStudy(e.target.value.slice(0, fieldOfStudyMax))}
                                    maxLength={fieldOfStudyMax}
                                    placeholder={t('profile.fieldOfStudyPlaceholder')}
                                />
                            </div>

                            {renderEnumSelect(
                                t('profile.exercise'),
                                exercise,
                                setExercise,
                                moreInfoOptions?.exercise,
                            )}
                            {renderEnumSelect(
                                t('profile.drinking'),
                                drinking,
                                setDrinking,
                                moreInfoOptions?.drinking,
                            )}
                            {renderEnumSelect(
                                t('profile.smoking'),
                                smoking,
                                setSmoking,
                                moreInfoOptions?.smoking,
                            )}
                        </>
                    )}
                </div>

                <div className="space-y-3">
                    <div>
                        <label className="text-sm font-medium">{t('profile.ownTags')}</label>
                        <p className="text-xs text-muted-foreground">
                            {t('profile.ownTagsHint', {
                                count: selectedOwnTagIds.length,
                            })}
                        </p>
                    </div>
                    {catalogTags.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('profile.ownTagsEmpty')}</p>
                    ) : (
                        OWN_TAG_CATEGORIES.map((category) => {
                            if (category === 'Appearance') {
                                if (appearanceGroups.length === 0) return null;
                                return (
                                    <div key={category} className="space-y-3">
                                        <p className="text-xs font-medium text-muted-foreground">
                                            {t(`admin.member360.tags.types.${category}`)}
                                        </p>
                                        {appearanceGroups.map((group) => {
                                            const tags = group.tags ?? [];
                                            if (tags.length === 0) return null;
                                            return (
                                                <div key={group.id} className="space-y-2">
                                                    <p className="text-xs text-muted-foreground">
                                                        {group.name}
                                                        {group.selection_mode === 'multi'
                                                            ? t('profile.ownTagsGroupMultiHint', {
                                                                  min: group.min_selections,
                                                                  max: group.max_selections,
                                                              })
                                                            : t('profile.ownTagsGroupSingleHint')}
                                                    </p>
                                                    <div className="flex flex-wrap gap-2">
                                                        {tags.map((tag) =>
                                                            renderTagChip(tag, () =>
                                                                toggleGroupedOwnTag(tag, group),
                                                            ),
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                );
                            }

                            const tags = catalogTags.filter(
                                (tag) => tag.category === category && !tag.group_id,
                            );
                            if (tags.length === 0) return null;
                            return (
                                <div key={category} className="space-y-2">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {t(`admin.member360.tags.types.${category}`)}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {tags.map((tag) =>
                                            renderTagChip(tag, () => toggleUngroupedOwnTag(tag.id)),
                                        )}
                                    </div>
                                </div>
                            );
                        })
                    )}
                </div>

                <div className="mt-auto flex gap-3">
                    <Button variant="outline" className="flex-1" onClick={() => navigate('/profile')}>
                        {t('common.cancel')}
                    </Button>
                    <Button className="flex-1" onClick={() => void handleSave()} disabled={loading}>
                        {loading ? <Loader2 className="h-4 w-4 animate-spin" /> : t('common.save')}
                    </Button>
                </div>
            </PageScroll>
        </PageTransition>
    );
}
