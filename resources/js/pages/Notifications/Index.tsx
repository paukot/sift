import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Bell, FlaskConical, MessageSquare } from 'lucide-react';
import EmptyState from '@/components/EmptyState';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { Alert, AlertTitle } from '@/components/ui/alert';
import type {
    NotificationChannelItem,
    NotificationChannelType,
    NotificationOutboxItem,
    NotificationRuleItem,
    NotificationsIndexPageProps,
} from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

const OUTBOX_STATUS_BADGE: Record<string, string> = {
    SENT: 'border-success/30 bg-success/10 text-success',
    PENDING: 'border-border bg-muted text-foreground/90',
    DEFERRED_QUIET_HOURS: 'border-warning/30 bg-warning/10 text-warning',
    SENDING: 'border-primary/30 bg-primary/10 text-primary',
    RETRYABLE_FAILURE: 'border-warning/30 bg-warning/10 text-warning',
    PERMANENT_FAILURE: 'border-destructive/30 bg-destructive/10 text-destructive',
    SUPPRESSED_DUPLICATE: 'border-border bg-muted/40 text-muted-foreground',
    SUPPRESSED_COOLDOWN: 'border-border bg-muted/40 text-muted-foreground',
};

function ChannelCard({
    channel,
    webhookFallbacks,
}: {
    channel: NotificationChannelItem;
    webhookFallbacks: NotificationChannelItem[];
}) {
    const verifyForm = useForm({ code: '' });
    const updateForm = useForm({
        name: channel.name,
        enabled: channel.enabled,
        fallback_channel_id: channel.fallbackChannelId ?? '',
        webhook_url: '',
    });

    return (
        <li className="rounded-xl border bg-card p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="font-semibold text-foreground">{channel.name}</h3>
                        <span className="rounded-full border border-border bg-muted/40 px-2 py-0.5 text-xs font-medium text-muted-foreground">
                            {channel.type === 'discord_dm' ? 'Discord DM' : 'Discord Webhook'}
                        </span>
                        {channel.isVerified ? (
                            <span className="rounded-full border border-success/30 bg-success/10 px-2 py-0.5 text-xs font-medium text-success">
                                Verified
                            </span>
                        ) : (
                            <span className="rounded-full border border-warning/30 bg-warning/10 px-2 py-0.5 text-xs font-medium text-warning">
                                Pending verification
                            </span>
                        )}
                        {!channel.enabled && (
                            <span className="rounded-full border border-input bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">
                                Disabled
                            </span>
                        )}
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {channel.type === 'discord_dm'
                            ? `Discord User ID: ${channel.discordUserId ?? 'unset'}`
                            : channel.hasSecret
                              ? 'Encrypted webhook secret stored at rest'
                              : 'Missing webhook secret'}
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        onClick={() => router.post(channel.urls.test)}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Send test
                    </button>
                    <button
                        type="button"
                        onClick={() => router.delete(channel.urls.destroy)}
                        className={buttonVariants({ variant: 'destructive' })}
                    >
                        Delete
                    </button>
                </div>
            </div>

            {channel.lastErrorMessage !== null && (
                <div
                    role="alert"
                    className="mt-3 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive"
                >
                    <span className="font-semibold">
                        Delivery error ({channel.lastErrorCode ?? 'unknown'}):
                    </span>{' '}
                    {channel.lastErrorMessage}
                    {channel.lastFailedAt !== null && (
                        <span className="ml-2 text-destructive">
                            (<LocalTime value={channel.lastFailedAt} />)
                        </span>
                    )}
                </div>
            )}

            {channel.type === 'discord_dm' && !channel.isVerified && (
                <div className="mt-3 rounded-md border border-warning/30 bg-warning/10 p-3">
                    <p className="text-xs font-medium text-warning">
                        Enter the 6-character verification code sent to your Discord DM.
                    </p>
                    <form
                        className="mt-2 flex flex-wrap items-center gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            verifyForm.post(channel.urls.verify, {
                                onSuccess: () => verifyForm.reset('code'),
                            });
                        }}
                    >
                        <input
                            type="text"
                            aria-label="Verification code"
                            placeholder="ABC234"
                            value={verifyForm.data.code}
                            onChange={(event) => verifyForm.setData('code', event.target.value)}
                            className="field"
                        />
                        <button type="submit" disabled={verifyForm.processing} className={buttonVariants()}>
                            Verify DM
                        </button>
                        <button
                            type="button"
                            onClick={() => router.post(channel.urls.resendVerification)}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Resend code
                        </button>
                    </form>
                </div>
            )}

            <form
                className="mt-3 grid gap-3 border-t border-border pt-3 sm:grid-cols-3"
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
                <label className="text-xs font-medium text-muted-foreground">
                    Label
                    <input
                        type="text"
                        value={updateForm.data.name}
                        onChange={(event) => updateForm.setData('name', event.target.value)}
                        className="mt-1 block w-full field"
                    />
                </label>

                {channel.type === 'discord_dm' ? (
                    <label className="text-xs font-medium text-muted-foreground">
                        Explicit webhook fallback
                        <select
                            value={updateForm.data.fallback_channel_id}
                            onChange={(event) => updateForm.setData('fallback_channel_id', event.target.value)}
                            className="mt-1 block w-full field"
                        >
                            <option value="">None (never silently reroute)</option>
                            {webhookFallbacks.map((fallback) => (
                                <option key={fallback.id} value={fallback.id}>
                                    {fallback.name}
                                </option>
                            ))}
                        </select>
                    </label>
                ) : (
                    <label className="text-xs font-medium text-muted-foreground">
                        Rotate webhook URL (optional)
                        <input
                            type="password"
                            placeholder="https://discord.com/api/webhooks/..."
                            value={updateForm.data.webhook_url}
                            onChange={(event) => updateForm.setData('webhook_url', event.target.value)}
                            className="mt-1 block w-full field"
                        />
                    </label>
                )}

                <div className="flex items-end justify-between gap-3">
                    <label className="flex items-center gap-2 text-sm text-foreground/90">
                        <input
                            type="checkbox"
                            checked={updateForm.data.enabled}
                            onChange={(event) => updateForm.setData('enabled', event.target.checked)}
                            className="size-4 rounded accent-primary text-primary"
                        />
                        Enabled
                    </label>
                    <button type="submit" disabled={updateForm.processing} className={buttonVariants({ variant: 'outline' })}>
                        Save
                    </button>
                </div>
            </form>
        </li>
    );
}

function RuleRow({ rule }: { rule: NotificationRuleItem }) {
    return (
        <li className="rounded-xl border bg-card p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold text-foreground">
                            {rule.presetName !== null ? rule.presetName : 'Source Health Alerts'}
                        </span>
                        <span className="rounded-full border border-border bg-muted/40 px-2 py-0.5 text-xs font-medium text-muted-foreground">
                            → {rule.channelName}
                        </span>
                        <span className="rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                            {rule.deliveryMode}
                        </span>
                        {!rule.enabled && (
                            <span className="rounded-full border border-input bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">
                                Disabled
                            </span>
                        )}
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Events: {rule.eventTypes.join(', ')}
                        {rule.presetName !== null && ` · Min score: ${rule.minScore}/100`}
                        {rule.deliveryMode === 'daily_digest' && ` · Digest hour: ${rule.digestHour}:00`}
                        {rule.quietHoursEnabled &&
                            ` · Quiet hours: ${rule.quietHoursStart}–${rule.quietHoursEnd} (${rule.quietHoursTimezone})`}
                        {` · Caps: ${rule.maxImmediatePerHour}/hr, ${rule.maxImmediatePerDay}/day · Cooldown: ${rule.materialChangeCooldownMinutes}m`}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <button
                        type="button"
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
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        {rule.enabled ? 'Disable' : 'Enable'}
                    </button>
                    <button
                        type="button"
                        onClick={() => router.delete(rule.urls.destroy)}
                        className={buttonVariants({ variant: 'destructive' })}
                    >
                        Delete
                    </button>
                </div>
            </div>
        </li>
    );
}

function OutboxRow({ item }: { item: NotificationOutboxItem }) {
    const badgeClass = OUTBOX_STATUS_BADGE[item.status] ?? 'border-border bg-muted text-foreground/90';

    return (
        <tr className="border-t border-border text-sm">
            <td className="py-3 pr-3 align-top">
                <span className={`inline-block rounded-full border px-2 py-0.5 text-xs font-medium ${badgeClass}`}>
                    {item.status}
                </span>
                <div className="mt-1 text-xs text-muted-foreground">{item.eventType}</div>
            </td>
            <td className="py-3 pr-3 align-top">
                <div className="font-medium text-foreground">{item.summaryTitle}</div>
                <div className="text-xs text-muted-foreground">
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
                    <div className="mt-1 text-xs text-destructive">
                        {item.lastErrorCode ?? 'error'}: {item.lastErrorMessage}
                    </div>
                )}
            </td>
            <td className="py-3 pr-3 align-top text-xs text-muted-foreground">
                <div>{item.attempts} attempts</div>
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
            <td className="py-3 align-top text-right">
                {item.canRetry && item.urls.retry !== null && (
                    <button
                        type="button"
                        onClick={() => router.post(item.urls.retry ?? '')}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Retry
                    </button>
                )}
            </td>
        </tr>
    );
}

export default function NotificationsIndex({
    fakeMode,
    channels,
    rules,
    presets,
    outbox,
    urls,
}: NotificationsIndexPageProps) {
    const [ruleKind, setRuleKind] = useState<'match' | 'source_health'>('match');
    const isAdmin = usePage().props.auth.user?.isAdmin === true;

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

    return (
        <>
            <Head title="Notifications" />

            <PageHeader
                title="Discord notifications"
                icon={Bell}
                description="Link a verified Discord DM or private server webhook, configure quiet hours and digests, and inspect delivery diagnostics."
            />

            {fakeMode && (
                <Alert role="status" className="border-info/30 bg-info/10 text-info">
                    <FlaskConical aria-hidden="true" />
                    <AlertTitle className="font-normal text-foreground">
                        <span className="font-semibold text-info">Local fake Discord transport active</span> (test mode is on in
                        Settings). Messages are validated, rendered, and recorded in memory without calling Discord.
                    </AlertTitle>
                </Alert>
            )}

            <section className="mt-6" aria-labelledby="channels-heading">
                <h2 id="channels-heading" className="text-base font-semibold">
                    Channels
                </h2>

                {channels.length === 0 ? (
                    <EmptyState className="mt-3" icon={MessageSquare} title="No Discord channels configured yet.">
                        Add a DM user ID or private server webhook below.
                    </EmptyState>
                ) : (
                    <ul className="mt-3 flex flex-col gap-3">
                        {channels.map((channel) => (
                            <ChannelCard
                                key={channel.id}
                                channel={channel}
                                webhookFallbacks={webhookFallbacks}
                            />
                        ))}
                    </ul>
                )}

                <form
                    className="mt-4 rounded-xl border bg-card p-5"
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
                    <h3 className="text-sm font-semibold text-foreground">Add Discord channel</h3>
                    <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <label className="text-xs font-medium text-muted-foreground">
                            Channel type
                            <select
                                value={channelForm.data.type}
                                onChange={(event) =>
                                    channelForm.setData('type', event.target.value as NotificationChannelType)
                                }
                                className="mt-1 block w-full field"
                            >
                                <option value="discord_dm">Discord Bot DM</option>
                                <option value="discord_webhook">Private Server Webhook</option>
                            </select>
                        </label>

                        <label className="text-xs font-medium text-muted-foreground">
                            Name
                            <input
                                type="text"
                                required
                                placeholder="Primary Discord"
                                value={channelForm.data.name}
                                onChange={(event) => channelForm.setData('name', event.target.value)}
                                className="mt-1 block w-full field"
                            />
                        </label>

                        {channelForm.data.type === 'discord_dm' ? (
                            <>
                                <label className="text-xs font-medium text-muted-foreground">
                                    Discord User ID (snowflake)
                                    <input
                                        type="text"
                                        required
                                        placeholder="123456789012345678"
                                        value={channelForm.data.discord_user_id}
                                        onChange={(event) =>
                                            channelForm.setData('discord_user_id', event.target.value)
                                        }
                                        className="mt-1 block w-full field"
                                    />
                                </label>
                                <label className="text-xs font-medium text-muted-foreground">
                                    Fallback webhook (optional)
                                    <select
                                        value={channelForm.data.fallback_channel_id}
                                        onChange={(event) =>
                                            channelForm.setData('fallback_channel_id', event.target.value)
                                        }
                                        className="mt-1 block w-full field"
                                    >
                                        <option value="">None</option>
                                        {webhookFallbacks.map((fallback) => (
                                            <option key={fallback.id} value={fallback.id}>
                                                {fallback.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </>
                        ) : (
                            <label className="text-xs font-medium text-muted-foreground sm:col-span-2">
                                Discord Webhook URL
                                <input
                                    type="password"
                                    required
                                    placeholder="https://discord.com/api/webhooks/..."
                                    value={channelForm.data.webhook_url}
                                    onChange={(event) => channelForm.setData('webhook_url', event.target.value)}
                                    className="mt-1 block w-full field"
                                />
                            </label>
                        )}
                    </div>
                    <div className="mt-3">
                        <button type="submit" disabled={channelForm.processing} className={buttonVariants()}>
                            Create channel
                        </button>
                    </div>
                </form>
            </section>

            <section className="mt-8" aria-labelledby="rules-heading">
                <h2 id="rules-heading" className="text-base font-semibold">
                    Notification rules
                </h2>

                {rules.length === 0 ? (
                    <div className="mt-3 rounded-xl border border-dashed bg-card/40 px-5 py-6 text-sm text-muted-foreground">
                        No notification rules configured yet.
                    </div>
                ) : (
                    <ul className="mt-3 flex flex-col gap-3">
                        {rules.map((rule) => (
                            <RuleRow key={rule.id} rule={rule} />
                        ))}
                    </ul>
                )}

                {channels.length > 0 && (
                    <form
                        className="mt-4 rounded-xl border bg-card p-5"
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
                        <h3 className="text-sm font-semibold text-foreground">Add notification rule</h3>
                        <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <label className="text-xs font-medium text-muted-foreground">
                                Rule scope
                                <select
                                    value={ruleKind}
                                    onChange={(event) =>
                                        setRuleKind(event.target.value as 'match' | 'source_health')
                                    }
                                    className="mt-1 block w-full field"
                                >
                                    <option value="match">Job match alerts</option>
                                    {isAdmin && <option value="source_health">Source health warnings</option>}
                                </select>
                            </label>

                            <label className="text-xs font-medium text-muted-foreground">
                                Channel
                                <select
                                    value={ruleForm.data.channel_id}
                                    onChange={(event) => ruleForm.setData('channel_id', event.target.value)}
                                    className="mt-1 block w-full field"
                                >
                                    {channels.map((channel) => (
                                        <option key={channel.id} value={channel.id}>
                                            {channel.name}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            {ruleKind === 'match' && (
                                <>
                                    <label className="text-xs font-medium text-muted-foreground">
                                        Preset
                                        <select
                                            value={ruleForm.data.role_preset_id}
                                            onChange={(event) =>
                                                ruleForm.setData('role_preset_id', event.target.value)
                                            }
                                            className="mt-1 block w-full field"
                                        >
                                            {presets.map((preset) => (
                                                <option key={preset.id} value={preset.id}>
                                                    {preset.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label className="text-xs font-medium text-muted-foreground">
                                        Min score
                                        <input
                                            type="number"
                                            min={0}
                                            max={100}
                                            value={ruleForm.data.min_score}
                                            onChange={(event) =>
                                                ruleForm.setData('min_score', Number(event.target.value))
                                            }
                                            className="mt-1 block w-full field"
                                        />
                                    </label>
                                    <label className="text-xs font-medium text-muted-foreground">
                                        Delivery mode
                                        <select
                                            value={ruleForm.data.delivery_mode}
                                            onChange={(event) =>
                                                ruleForm.setData(
                                                    'delivery_mode',
                                                    event.target.value as 'immediate' | 'hourly_batch' | 'daily_digest',
                                                )
                                            }
                                            className="mt-1 block w-full field"
                                        >
                                            <option value="immediate">Immediate</option>
                                            <option value="hourly_batch">Hourly batch</option>
                                            <option value="daily_digest">Daily digest</option>
                                        </select>
                                    </label>
                                </>
                            )}

                            <label className="text-xs font-medium text-muted-foreground">
                                Quiet start
                                <input
                                    type="text"
                                    value={ruleForm.data.quiet_hours_start}
                                    onChange={(event) =>
                                        ruleForm.setData('quiet_hours_start', event.target.value)
                                    }
                                    className="mt-1 block w-full field"
                                />
                            </label>
                            <label className="text-xs font-medium text-muted-foreground">
                                Quiet end
                                <input
                                    type="text"
                                    value={ruleForm.data.quiet_hours_end}
                                    onChange={(event) =>
                                        ruleForm.setData('quiet_hours_end', event.target.value)
                                    }
                                    className="mt-1 block w-full field"
                                />
                            </label>
                            <label className="text-xs font-medium text-muted-foreground">
                                Quiet timezone
                                <input
                                    type="text"
                                    value={ruleForm.data.quiet_hours_timezone}
                                    onChange={(event) =>
                                        ruleForm.setData('quiet_hours_timezone', event.target.value)
                                    }
                                    className="mt-1 block w-full field"
                                />
                            </label>
                        </div>

                        <div className="mt-3">
                            <button type="submit" disabled={ruleForm.processing} className={buttonVariants()}>
                                Create rule
                            </button>
                        </div>
                    </form>
                )}
            </section>

            <section className="mt-8" aria-labelledby="outbox-heading">
                <h2 id="outbox-heading" className="text-base font-semibold">
                    Delivery diagnostics
                </h2>

                {outbox.length === 0 ? (
                    <div className="mt-3 rounded-xl border border-dashed bg-card/40 px-5 py-6 text-sm text-muted-foreground">
                        No notification deliveries recorded yet.
                    </div>
                ) : (
                    <div className="relative mt-3 overflow-x-auto rounded-xl border bg-card px-4">
                        <table className="data-table text-left">
                            <thead>
                                <tr className="text-xs uppercase tracking-wide text-muted-foreground">
                                    <th className="py-3 pr-3">Status</th>
                                    <th className="py-3 pr-3">Message &amp; target</th>
                                    <th className="py-3 pr-3">Attempts &amp; timing</th>
                                    <th className="py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {outbox.map((item) => (
                                    <OutboxRow key={item.id} item={item} />
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </>
    );
}
