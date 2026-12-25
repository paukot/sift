import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Bell,
    Bot,
    Check,
    CircleAlert,
    CircleCheck,
    Copy,
    ExternalLink,
    FlaskConical,
    MessageSquare,
    RotateCw,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import Pagination from '@/components/Pagination';
import SectionedPage from '@/components/SectionedPage';
import SectionHeader from '@/components/SectionHeader';
import { ChannelTypeBadge, OutboxStatusBadge, StatusPill } from '@/components/StatusBadges';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Switch } from '@/components/ui/switch';
import type {
    DiscordBotInvite,
    NotificationChannelItem,
    NotificationChannelType,
    NotificationOutboxItem,
    NotificationRuleItem,
    NotificationsIndexPageProps,
} from '@/contracts/pages';

function ChannelCard({
    channel,
    webhookFallbacks,
    onDelete,
}: {
    channel: NotificationChannelItem;
    webhookFallbacks: NotificationChannelItem[];
    onDelete: (channel: NotificationChannelItem) => void;
}) {
    const ids = useId();
    const verifyForm = useForm({ code: '' });
    const updateForm = useForm({
        name: channel.name,
        enabled: channel.enabled,
        fallback_channel_id: channel.fallbackChannelId ?? '',
        webhook_url: '',
    });

    return (
        <li className="flex flex-col gap-4 p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="text-base font-semibold text-foreground">{channel.name}</h3>
                        <ChannelTypeBadge type={channel.type} />
                        {channel.isVerified ? (
                            <StatusPill tone="success" icon={CircleCheck}>
                                Verified
                            </StatusPill>
                        ) : (
                            <StatusPill tone="warning" icon={TriangleAlert}>
                                Pending verification
                            </StatusPill>
                        )}
                        {!channel.enabled && <StatusPill tone="neutral">Disabled</StatusPill>}
                    </div>
                    <p className="text-xs leading-5 text-muted-foreground">
                        {channel.type === 'discord_dm'
                            ? <>Discord User ID: <span className="num">{channel.discordUserId ?? 'unset'}</span></>
                            : channel.hasSecret
                              ? 'Encrypted webhook secret stored at rest'
                              : 'Missing webhook secret'}
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Button type="button" variant="outline" size="sm" onClick={() => router.post(channel.urls.test)}>
                        Send test
                    </Button>
                    <Button type="button" variant="destructive" size="sm" onClick={() => onDelete(channel)}>
                        <Trash2 aria-hidden="true" />
                        Delete
                    </Button>
                </div>
            </div>

            {channel.lastErrorMessage !== null && (
                <Alert variant="destructive">
                    <CircleAlert aria-hidden="true" />
                    <AlertDescription>
                        <span className="font-semibold text-foreground">
                            Delivery error ({channel.lastErrorCode ?? 'unknown'}):
                        </span>{' '}
                        {channel.lastErrorMessage}
                        {channel.lastFailedAt !== null && (
                            <span className="ml-2 text-muted-foreground">
                                (<LocalTime value={channel.lastFailedAt} />)
                            </span>
                        )}
                    </AlertDescription>
                </Alert>
            )}

            {channel.type === 'discord_dm' && !channel.isVerified && (
                <Alert variant="warning">
                    <TriangleAlert aria-hidden="true" />
                    <AlertTitle>Enter the 6-character verification code sent to your Discord DM.</AlertTitle>
                    <AlertDescription>
                        <form
                            className="mt-2 flex flex-wrap items-center gap-2.5"
                            onSubmit={(event) => {
                                event.preventDefault();
                                verifyForm.post(channel.urls.verify, {
                                    onSuccess: () => verifyForm.reset('code'),
                                });
                            }}
                        >
                            <Input
                                type="text"
                                aria-label="Verification code"
                                placeholder="ABC234"
                                value={verifyForm.data.code}
                                onChange={(event) => verifyForm.setData('code', event.target.value)}
                                className="w-40"
                            />
                            <Button type="submit" disabled={verifyForm.processing}>
                                Verify DM
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => router.post(channel.urls.resendVerification)}
                            >
                                Resend code
                            </Button>
                        </form>
                    </AlertDescription>
                </Alert>
            )}

            <form
                className="grid gap-4 sm:grid-cols-2 sm:items-end lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]"
                onSubmit={(event) => {
                    event.preventDefault();
                    updateForm.transform((data) => ({
                        name: data.name,
                        enabled: data.enabled,
                        fallback_channel_id: data.fallback_channel_id === '' ? null : data.fallback_channel_id,
                        webhook_url: data.webhook_url.trim() === '' ? null : data.webhook_url.trim(),
                    }));
                    updateForm.patch(channel.urls.update, {
                        onSuccess: () => updateForm.setData('webhook_url', ''),
                    });
                }}
            >
                <FormField label="Label" htmlFor={`${ids}-name`}>
                    <Input
                        id={`${ids}-name`}
                        type="text"
                        value={updateForm.data.name}
                        onChange={(event) => updateForm.setData('name', event.target.value)}
                    />
                </FormField>

                {channel.type === 'discord_dm' ? (
                    <FormField label="Explicit webhook fallback" htmlFor={`${ids}-fallback`}>
                        <NativeSelect
                            id={`${ids}-fallback`}
                            className="w-full"
                            value={updateForm.data.fallback_channel_id}
                            onChange={(event) => updateForm.setData('fallback_channel_id', event.target.value)}
                        >
                            <NativeSelectOption value="">None (never silently reroute)</NativeSelectOption>
                            {webhookFallbacks.map((fallback) => (
                                <NativeSelectOption key={fallback.id} value={fallback.id}>
                                    {fallback.name}
                                </NativeSelectOption>
                            ))}
                        </NativeSelect>
                    </FormField>
                ) : (
                    <FormField label="Rotate webhook URL (optional)" htmlFor={`${ids}-webhook`}>
                        <Input
                            id={`${ids}-webhook`}
                            type="password"
                            placeholder="https://discord.com/api/webhooks/..."
                            value={updateForm.data.webhook_url}
                            onChange={(event) => updateForm.setData('webhook_url', event.target.value)}
                        />
                    </FormField>
                )}

                <div className="flex h-9 items-center justify-between gap-5 sm:max-lg:col-span-2">
                    <div className="flex items-center gap-2.5">
                        <Switch
                            id={`${ids}-enabled`}
                            checked={updateForm.data.enabled}
                            onCheckedChange={(checked) => updateForm.setData('enabled', checked)}
                        />
                        <Label htmlFor={`${ids}-enabled`} className="cursor-pointer font-normal text-foreground-secondary">
                            Enabled
                        </Label>
                    </div>
                    <Button type="submit" variant="outline" disabled={updateForm.processing}>
                        Save
                    </Button>
                </div>
            </form>
        </li>
    );
}

const SEARCH_REMINDER = 'search_reminder';

/**
 * The daily message about the user's own search. It is one rule behind the scenes; here it is a switch, a channel and
 * an hour, each saved as soon as it changes. Turning it off keeps the channel and the hour.
 */
function DailyReminder({ rule, channels, storeUrl }: { rule: NotificationRuleItem | null; channels: NotificationChannelItem[]; storeUrl: string }) {
    const ids = useId();
    const [draft, setDraft] = useState({ channelId: channels[0]?.id ?? '', hour: 8 });
    const [busy, setBusy] = useState(false);
    const channelId = rule?.channelId ?? draft.channelId;
    const hour = rule?.digestHour ?? draft.hour;
    const enabled = rule?.enabled === true;

    const save = (next: { channelId?: string; hour?: number; enabled?: boolean }) => {
        const data = {
            channel_id: next.channelId ?? channelId,
            role_preset_id: null,
            event_types: [SEARCH_REMINDER],
            min_score: 0,
            delivery_mode: 'daily_digest',
            digest_hour: next.hour ?? hour,
            quiet_hours_enabled: false,
            quiet_hours_start: rule?.quietHoursStart ?? '22:00',
            quiet_hours_end: rule?.quietHoursEnd ?? '07:00',
            quiet_hours_timezone: rule?.quietHoursTimezone ?? 'UTC',
            max_immediate_per_hour: rule?.maxImmediatePerHour ?? 5,
            max_immediate_per_day: rule?.maxImmediatePerDay ?? 20,
            material_change_cooldown_minutes: rule?.materialChangeCooldownMinutes ?? 360,
            enabled: next.enabled ?? enabled,
        };
        const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

        if (rule !== null) {
            router.patch(rule.urls.update, data, options);
        } else if (next.enabled === true) {
            router.post(storeUrl, data, options);
        } else {
            setDraft({ channelId: data.channel_id, hour: data.digest_hour });
        }
    };

    return (
        <section className="flex flex-col gap-5" aria-labelledby="reminder-heading">
            <SectionHeader
                id="reminder-heading"
                title="Daily reminder"
                description="One Discord message a day about your own search: follow-ups that are due, saved jobs closing within three days, and jobs you applied to that were taken down. On quiet days nothing is sent. Your notes and next actions are never included."
            />
            {channels.length === 0 ? (
                <EmptyState compact icon={Bell} title="Add a Discord channel above to turn this on." />
            ) : (
                <div className="flex flex-col gap-5 rounded-xl border border-border p-4 sm:p-5">
                    <div className="flex items-center gap-3">
                        <Switch id={`${ids}-enabled`} checked={enabled} disabled={busy} onCheckedChange={(checked) => save({ enabled: checked })} />
                        <Label htmlFor={`${ids}-enabled`}>Send the daily reminder</Label>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Channel" htmlFor={`${ids}-channel`}>
                            <NativeSelect
                                id={`${ids}-channel`}
                                className="w-full"
                                value={channelId}
                                disabled={busy}
                                onChange={(event) => save({ channelId: event.target.value })}
                            >
                                {channels.map((channel) => (
                                    <NativeSelectOption key={channel.id} value={channel.id}>
                                        {channel.name}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Send at (your account's timezone)" htmlFor={`${ids}-hour`}>
                            <NativeSelect
                                id={`${ids}-hour`}
                                className="w-full"
                                value={hour}
                                disabled={busy}
                                onChange={(event) => save({ hour: Number(event.target.value) })}
                            >
                                {Array.from({ length: 24 }, (_, value) => (
                                    <NativeSelectOption key={value} value={value}>
                                        {`${String(value).padStart(2, '0')}:00`}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                        </FormField>
                    </div>
                </div>
            )}
        </section>
    );
}

function RuleRow({ rule, onDelete }: { rule: NotificationRuleItem; onDelete: (rule: NotificationRuleItem) => void }) {
    return (
        <li className="p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex flex-col gap-1.5">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold text-foreground">
                            {rule.presetName !== null ? rule.presetName : 'Source Health Alerts'}
                        </span>
                        <StatusPill tone="neutral">→ {rule.channelName}</StatusPill>
                        <StatusPill tone="neutral">{rule.deliveryMode}</StatusPill>
                        {!rule.enabled && <StatusPill tone="neutral">Disabled</StatusPill>}
                    </div>
                    <p className="text-xs leading-5 text-muted-foreground">
                        Events: {rule.eventTypes.join(', ')}
                        {rule.presetName !== null && ` · Min score: ${rule.minScore}/100`}
                        {rule.deliveryMode === 'daily_digest' && ` · Digest hour: ${rule.digestHour}:00`}
                        {rule.quietHoursEnabled &&
                            ` · Quiet hours: ${rule.quietHoursStart}–${rule.quietHoursEnd} (${rule.quietHoursTimezone})`}
                        {` · Caps: ${rule.maxImmediatePerHour}/hr, ${rule.maxImmediatePerDay}/day · Cooldown: ${rule.materialChangeCooldownMinutes}m`}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.patch(rule.urls.update, {
                                channel_id: rule.channelId,
                                role_preset_id: rule.rolePresetId,
                                event_types: rule.eventTypes,
                                min_score: rule.minScore,
                                delivery_mode: rule.deliveryMode,
                                digest_hour: rule.digestHour,
                                quiet_hours_enabled: rule.quietHoursEnabled,
                                quiet_hours_start: rule.quietHoursStart,
                                quiet_hours_end: rule.quietHoursEnd,
                                quiet_hours_timezone: rule.quietHoursTimezone,
                                max_immediate_per_hour: rule.maxImmediatePerHour,
                                max_immediate_per_day: rule.maxImmediatePerDay,
                                material_change_cooldown_minutes: rule.materialChangeCooldownMinutes,
                                enabled: !rule.enabled,
                            })
                        }
                    >
                        {rule.enabled ? 'Disable' : 'Enable'}
                    </Button>
                    <Button type="button" variant="destructive" size="sm" onClick={() => onDelete(rule)}>
                        <Trash2 aria-hidden="true" />
                        Delete
                    </Button>
                </div>
            </div>
        </li>
    );
}

const EVENT_LABELS: Record<string, string> = {
    new_match: 'New match',
    material_change: 'Changed match',
    hourly_batch: 'Hourly batch',
    daily_digest: 'Daily digest',
    source_health: 'Source health',
    search_reminder: 'Daily reminder',
    test: 'Test message',
};

function OutboxRow({ item }: { item: NotificationOutboxItem }) {
    return (
        <tr>
            <td>
                <div className="flex flex-col gap-1">
                    <OutboxStatusBadge status={item.status} />
                    <div className="text-xs leading-5 text-muted-foreground">{EVENT_LABELS[item.eventType] ?? item.eventType}</div>
                </div>
            </td>
            <td>
                <div className="font-medium text-foreground">{item.summaryTitle}</div>
                <div className="mt-0.5 text-xs leading-5 text-muted-foreground">
                    {item.channelName}
                    {item.urls.cluster !== null && (
                        <>
                            {' · '}
                            <Link href={item.urls.cluster} className="link">
                                View cluster
                            </Link>
                        </>
                    )}
                    {item.urls.source !== null && (
                        <>
                            {' · '}
                            <Link href={item.urls.source} className="link">
                                View source
                            </Link>
                        </>
                    )}
                </div>
                {item.lastErrorMessage !== null && (
                    <div className="mt-1 flex items-start gap-1.5 text-xs leading-5 text-destructive">
                        <CircleAlert className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        <span>
                            {item.lastErrorCode ?? 'error'}: {item.lastErrorMessage}
                        </span>
                    </div>
                )}
            </td>
            <td className="text-xs leading-5 text-muted-foreground">
                <div>
                    <span className="num">{item.attempts}</span> {item.attempts === 1 ? 'attempt' : 'attempts'}
                </div>
                {item.sentAt !== null ? (
                    <div>
                        Sent <LocalTime value={item.sentAt} />
                    </div>
                ) : item.notBefore !== null ? (
                    <div>
                        Next <LocalTime value={item.notBefore} />
                    </div>
                ) : null}
            </td>
            <td className="text-right">
                {item.canRetry && item.urls.retry !== null && (
                    <Button type="button" variant="outline" size="sm" onClick={() => router.post(item.urls.retry ?? '')}>
                        <RotateCw aria-hidden="true" />
                        Retry
                    </Button>
                )}
            </td>
        </tr>
    );
}

function DiscordBotInviteBanner({ botInvite }: { botInvite: DiscordBotInvite }) {
    const [copied, setCopied] = useState(false);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(botInvite.installUrl);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            // Clipboard access may be restricted in non-secure contexts.
        }
    };

    return (
        <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-border p-4 sm:p-5">
            <div className="flex min-w-0 items-start gap-3">
                <Bot className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h3 className="text-sm font-semibold text-foreground">Add the Sift bot on Discord</h3>
                    <p className="text-xs leading-5 text-muted-foreground">
                        To receive Direct Messages, add the bot to your Discord apps or to a server you share with it.
                    </p>
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <a
                    href={botInvite.installUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className={buttonVariants({ variant: 'outline', size: 'sm' })}
                >
                    <ExternalLink aria-hidden="true" />
                    Add bot to Discord
                </a>
                <a
                    href={botInvite.serverUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className={buttonVariants({ variant: 'outline', size: 'sm' })}
                >
                    <ExternalLink aria-hidden="true" />
                    Add to a server
                </a>
                <Button type="button" variant="outline" size="sm" onClick={copy}>
                    {copied ? <Check className="text-success" aria-hidden="true" /> : <Copy aria-hidden="true" />}
                    {copied ? 'Copied' : 'Copy invite link'}
                </Button>
            </div>
        </div>
    );
}

type PendingDelete =
    | { kind: 'channel'; item: NotificationChannelItem }
    | { kind: 'rule'; item: NotificationRuleItem };

export default function NotificationsIndex({
    fakeMode,
    botInvite,
    channels,
    rules,
    presets,
    outbox,
    outboxPagination,
    urls,
}: NotificationsIndexPageProps) {
    const ids = useId();
    const reminderRule = rules.find((rule) => rule.eventTypes.includes(SEARCH_REMINDER)) ?? null;
    const alertRules = rules.filter((rule) => rule !== reminderRule);
    const [ruleKind, setRuleKind] = useState<'match' | 'source_health'>('match');
    const [pendingDelete, setPendingDelete] = useState<PendingDelete | null>(null);
    const [deleting, setDeleting] = useState(false);
    const { auth, nav } = usePage().props;
    const isAdmin = auth.user?.isAdmin === true;

    const channelForm = useForm<{
        type: NotificationChannelType;
        name: string;
        discord_user_id: string;
        webhook_url: string;
        fallback_channel_id: string;
    }>({
        type: 'discord_dm',
        name: '',
        discord_user_id: '',
        webhook_url: '',
        fallback_channel_id: '',
    });

    const ruleForm = useForm<{
        channel_id: string;
        role_preset_id: string;
        event_types: string[];
        min_score: number;
        delivery_mode: 'immediate' | 'hourly_batch' | 'daily_digest';
        digest_hour: number;
        quiet_hours_enabled: boolean;
        quiet_hours_start: string;
        quiet_hours_end: string;
        quiet_hours_timezone: string;
        max_immediate_per_hour: number;
        max_immediate_per_day: number;
        material_change_cooldown_minutes: number;
    }>({
        channel_id: channels[0]?.id ?? '',
        role_preset_id: presets[0]?.id ?? '',
        event_types: ['new_match', 'material_change'],
        min_score: 70,
        delivery_mode: 'immediate',
        digest_hour: 8,
        quiet_hours_enabled: true,
        quiet_hours_start: '22:00',
        quiet_hours_end: '07:00',
        quiet_hours_timezone: 'Europe/Warsaw',
        max_immediate_per_hour: 5,
        max_immediate_per_day: 20,
        material_change_cooldown_minutes: 360,
    });

    const webhookFallbacks = channels.filter(
        (channel) => channel.type === 'discord_webhook' && channel.enabled && channel.isVerified,
    );

    const confirmDelete = () => {
        if (pendingDelete === null) {
            return;
        }

        const url = pendingDelete.item.urls.destroy;
        router.delete(url, {
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onFinish: () => {
                setDeleting(false);
                setPendingDelete(null);
            },
        });
    };

    return (
        <>
            <Head title="Notifications" />

            <PageHeader
                title="Discord notifications"
                icon={Bell}
                description="Link a verified Discord DM or private server webhook, configure quiet hours and digests, and inspect delivery diagnostics."
            />

            {fakeMode && (
                <Alert role="status" variant="info">
                    <FlaskConical aria-hidden="true" />
                    <AlertTitle className="font-normal">
                        <span className="font-semibold text-foreground">Local fake Discord transport active</span> (test mode is on in
                        Settings). Messages are validated, rendered, and recorded in memory without calling Discord.
                    </AlertTitle>
                </Alert>
            )}

            <SectionedPage
                sections={[
                    { id: 'channels-heading', label: 'Channels' },
                    { id: 'reminder-heading', label: 'Daily reminder' },
                    { id: 'rules-heading', label: 'Rules' },
                    { id: 'outbox-heading', label: 'Deliveries' },
                ]}
            >
                <section className="flex flex-col gap-5" aria-labelledby="channels-heading">
                    <SectionHeader id="channels-heading" title="Channels" />

                    {channels.length === 0 ? (
                        <EmptyState compact icon={MessageSquare} title="No Discord channels configured yet.">
                            Add a DM user ID or private server webhook below.
                        </EmptyState>
                    ) : (
                        <ul className="divide-y divide-border rounded-xl border border-border">
                            {channels.map((channel) => (
                                <ChannelCard
                                    key={channel.id}
                                    channel={channel}
                                    webhookFallbacks={webhookFallbacks}
                                    onDelete={(item) => setPendingDelete({ kind: 'channel', item })}
                                />
                            ))}
                        </ul>
                    )}

                    {botInvite !== null && <DiscordBotInviteBanner botInvite={botInvite} />}

                    <form
                        className="flex flex-col gap-5 rounded-xl border border-border p-4 sm:p-5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            channelForm.transform((data) => ({
                                type: data.type,
                                name: data.name,
                                discord_user_id: data.type === 'discord_dm' ? data.discord_user_id : null,
                                webhook_url: data.type === 'discord_webhook' ? data.webhook_url : null,
                                fallback_channel_id:
                                    data.type === 'discord_dm' && data.fallback_channel_id !== ''
                                        ? data.fallback_channel_id
                                        : null,
                            }));
                            channelForm.post(urls.storeChannel, {
                                onSuccess: () => channelForm.reset('name', 'discord_user_id', 'webhook_url', 'fallback_channel_id'),
                            });
                        }}
                    >
                        <h3 className="text-base font-semibold text-foreground">Add Discord channel</h3>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Channel type" htmlFor={`${ids}-channel-type`}>
                                <NativeSelect
                                    id={`${ids}-channel-type`}
                                    className="w-full"
                                    value={channelForm.data.type}
                                    onChange={(event) =>
                                        channelForm.setData('type', event.target.value as NotificationChannelType)
                                    }
                                >
                                    <NativeSelectOption value="discord_dm">Discord Bot DM</NativeSelectOption>
                                    <NativeSelectOption value="discord_webhook">Private Server Webhook</NativeSelectOption>
                                </NativeSelect>
                            </FormField>

                            <FormField label="Name" htmlFor={`${ids}-channel-name`} required>
                                <Input
                                    id={`${ids}-channel-name`}
                                    type="text"
                                    required
                                    placeholder="Primary Discord"
                                    value={channelForm.data.name}
                                    onChange={(event) => channelForm.setData('name', event.target.value)}
                                />
                            </FormField>

                            {channelForm.data.type === 'discord_dm' ? (
                                <>
                                    <FormField label="Discord User ID (snowflake)" htmlFor={`${ids}-discord-id`} required>
                                        <Input
                                            id={`${ids}-discord-id`}
                                            type="text"
                                            required
                                            placeholder="123456789012345678"
                                            value={channelForm.data.discord_user_id}
                                            onChange={(event) => channelForm.setData('discord_user_id', event.target.value)}
                                        />
                                    </FormField>
                                    <FormField label="Fallback webhook (optional)" htmlFor={`${ids}-channel-fallback`}>
                                        <NativeSelect
                                            id={`${ids}-channel-fallback`}
                                            className="w-full"
                                            value={channelForm.data.fallback_channel_id}
                                            onChange={(event) =>
                                                channelForm.setData('fallback_channel_id', event.target.value)
                                            }
                                        >
                                            <NativeSelectOption value="">None</NativeSelectOption>
                                            {webhookFallbacks.map((fallback) => (
                                                <NativeSelectOption key={fallback.id} value={fallback.id}>
                                                    {fallback.name}
                                                </NativeSelectOption>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                </>
                            ) : (
                                <FormField label="Discord Webhook URL" htmlFor={`${ids}-webhook-url`} required className="sm:col-span-2">
                                    <Input
                                        id={`${ids}-webhook-url`}
                                        type="password"
                                        required
                                        placeholder="https://discord.com/api/webhooks/..."
                                        value={channelForm.data.webhook_url}
                                        onChange={(event) => channelForm.setData('webhook_url', event.target.value)}
                                    />
                                </FormField>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <Button type="submit" variant={channels.length === 0 ? 'default' : 'outline'} disabled={channelForm.processing}>
                                Create channel
                            </Button>
                            {botInvite === null && isAdmin && channelForm.data.type === 'discord_dm' && (
                                <p className="text-xs leading-5 text-muted-foreground">
                                    Tip: set your Bot Application ID in{' '}
                                    <Link href={`${nav.settings}#discord`} className="link">
                                        Discord settings
                                    </Link>{' '}
                                    to display a one-click bot invite link here.
                                </p>
                            )}
                        </div>
                    </form>
                </section>

                <DailyReminder rule={reminderRule} channels={channels} storeUrl={urls.storeRule} />

                <section className="flex flex-col gap-5" aria-labelledby="rules-heading">
                    <SectionHeader id="rules-heading" title="Notification rules" />

                    {alertRules.length === 0 ? (
                        <EmptyState compact icon={Bell} title="No notification rules configured yet." />
                    ) : (
                        <ul className="divide-y divide-border rounded-xl border border-border">
                            {alertRules.map((rule) => (
                                <RuleRow key={rule.id} rule={rule} onDelete={(item) => setPendingDelete({ kind: 'rule', item })} />
                            ))}
                        </ul>
                    )}

                    {channels.length > 0 && (
                        <form
                            className="flex flex-col gap-5 rounded-xl border border-border p-4 sm:p-5"
                            onSubmit={(event) => {
                                event.preventDefault();
                                ruleForm.transform((data) => ({
                                    channel_id: data.channel_id,
                                    role_preset_id: ruleKind === 'source_health' ? null : data.role_preset_id || null,
                                    event_types: ruleKind === 'source_health' ? ['source_health'] : data.event_types,
                                    min_score: ruleKind === 'source_health' ? 0 : data.min_score,
                                    delivery_mode: ruleKind === 'source_health' ? 'immediate' : data.delivery_mode,
                                    digest_hour: data.digest_hour,
                                    quiet_hours_enabled: data.quiet_hours_enabled,
                                    quiet_hours_start: data.quiet_hours_start,
                                    quiet_hours_end: data.quiet_hours_end,
                                    quiet_hours_timezone: data.quiet_hours_timezone,
                                    max_immediate_per_hour: data.max_immediate_per_hour,
                                    max_immediate_per_day: data.max_immediate_per_day,
                                    material_change_cooldown_minutes: data.material_change_cooldown_minutes,
                                }));
                                ruleForm.post(urls.storeRule);
                            }}
                        >
                            <h3 className="text-base font-semibold text-foreground">Add notification rule</h3>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField label="Rule scope" htmlFor={`${ids}-rule-scope`}>
                                    <NativeSelect
                                        id={`${ids}-rule-scope`}
                                        className="w-full"
                                        value={ruleKind}
                                        onChange={(event) =>
                                            setRuleKind(event.target.value as 'match' | 'source_health')
                                        }
                                    >
                                        <NativeSelectOption value="match">Job match alerts</NativeSelectOption>
                                        {isAdmin && <NativeSelectOption value="source_health">Source health warnings</NativeSelectOption>}
                                    </NativeSelect>
                                </FormField>

                                <FormField label="Channel" htmlFor={`${ids}-rule-channel`}>
                                    <NativeSelect
                                        id={`${ids}-rule-channel`}
                                        className="w-full"
                                        value={ruleForm.data.channel_id}
                                        onChange={(event) => ruleForm.setData('channel_id', event.target.value)}
                                    >
                                        {channels.map((channel) => (
                                            <NativeSelectOption key={channel.id} value={channel.id}>
                                                {channel.name}
                                            </NativeSelectOption>
                                        ))}
                                    </NativeSelect>
                                </FormField>

                                {ruleKind === 'match' && (
                                    <>
                                        <FormField label="Preset" htmlFor={`${ids}-rule-preset`}>
                                            <NativeSelect
                                                id={`${ids}-rule-preset`}
                                                className="w-full"
                                                value={ruleForm.data.role_preset_id}
                                                onChange={(event) => ruleForm.setData('role_preset_id', event.target.value)}
                                            >
                                                {presets.map((preset) => (
                                                    <NativeSelectOption key={preset.id} value={preset.id}>
                                                        {preset.name}
                                                    </NativeSelectOption>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField label="Min score" htmlFor={`${ids}-rule-min-score`}>
                                            <Input
                                                id={`${ids}-rule-min-score`}
                                                type="number"
                                                min={0}
                                                max={100}
                                                value={ruleForm.data.min_score}
                                                onChange={(event) => ruleForm.setData('min_score', Number(event.target.value))}
                                            />
                                        </FormField>
                                        <FormField label="Delivery mode" htmlFor={`${ids}-rule-mode`}>
                                            <NativeSelect
                                                id={`${ids}-rule-mode`}
                                                className="w-full"
                                                value={ruleForm.data.delivery_mode}
                                                onChange={(event) =>
                                                    ruleForm.setData(
                                                        'delivery_mode',
                                                        event.target.value as 'immediate' | 'hourly_batch' | 'daily_digest',
                                                    )
                                                }
                                            >
                                                <NativeSelectOption value="immediate">Immediate</NativeSelectOption>
                                                <NativeSelectOption value="hourly_batch">Hourly batch</NativeSelectOption>
                                                <NativeSelectOption value="daily_digest">Daily digest</NativeSelectOption>
                                            </NativeSelect>
                                        </FormField>
                                    </>
                                )}

                                <FormField label="Quiet start" htmlFor={`${ids}-quiet-start`}>
                                    <Input
                                        id={`${ids}-quiet-start`}
                                        type="text"
                                        value={ruleForm.data.quiet_hours_start}
                                        onChange={(event) => ruleForm.setData('quiet_hours_start', event.target.value)}
                                    />
                                </FormField>
                                <FormField label="Quiet end" htmlFor={`${ids}-quiet-end`}>
                                    <Input
                                        id={`${ids}-quiet-end`}
                                        type="text"
                                        value={ruleForm.data.quiet_hours_end}
                                        onChange={(event) => ruleForm.setData('quiet_hours_end', event.target.value)}
                                    />
                                </FormField>
                                <FormField label="Quiet timezone" htmlFor={`${ids}-quiet-tz`}>
                                    <Input
                                        id={`${ids}-quiet-tz`}
                                        type="text"
                                        value={ruleForm.data.quiet_hours_timezone}
                                        onChange={(event) => ruleForm.setData('quiet_hours_timezone', event.target.value)}
                                    />
                                </FormField>
                            </div>

                            <div>
                                <Button type="submit" disabled={ruleForm.processing}>
                                    Create rule
                                </Button>
                            </div>
                        </form>
                    )}
                </section>

                <section className="flex flex-col gap-5" aria-labelledby="outbox-heading">
                    <SectionHeader id="outbox-heading" title="Delivery diagnostics" />

                    {outbox.length === 0 ? (
                        <EmptyState compact icon={Bell} title="No notification deliveries recorded yet." />
                    ) : (
                        <DataTable label="Delivery diagnostics table, scrollable">
                            <thead>
                                <tr>
                                    <th scope="col">Status</th>
                                    <th scope="col">Message &amp; target</th>
                                    <th scope="col">Attempts &amp; timing</th>
                                    <th scope="col" className="text-right">
                                        Action
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {outbox.map((item) => (
                                    <OutboxRow key={item.id} item={item} />
                                ))}
                            </tbody>
                        </DataTable>
                    )}

                    <Pagination label="Delivery diagnostics pages" pagination={outboxPagination} noun="deliveries" preserveScroll />
                </section>
            </SectionedPage>

            <ConfirmDialog
                open={pendingDelete !== null}
                title={
                    pendingDelete?.kind === 'channel'
                        ? `Delete channel "${pendingDelete.item.name}"?`
                        : 'Delete this notification rule?'
                }
                description={
                    pendingDelete?.kind === 'channel'
                        ? 'Rules targeting this channel stop sending notifications and the channel credentials are removed.'
                        : 'Alerts configured by this rule will no longer be delivered.'
                }
                confirmLabel="Delete"
                processing={deleting}
                onConfirm={confirmDelete}
                onCancel={() => setPendingDelete(null)}
            />
        </>
    );
}
