import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, CheckCircle2, ExternalLink, Eye, Paperclip, RefreshCw, Reply, Send, Trash } from 'lucide-react';

// ─── Types ────────────────────────────────────────────────────────────────────

interface Attachment {
    name: string;
    mime: string;
    size: number;
    path: string;
}

interface ThreadMessage {
    id: number;
    direction: 'inbound' | 'outbound';
    from_email: string;
    from_name?: string | null;
    recipient_email: string;
    subject: string;
    body: string;
    status: string;
    attachments?: Attachment[] | null;
    message_id?: string | null;
    created_at: string;
    read_at?: string | null;
    is_read: boolean;
}

interface EmailDetail {
    id: number;
    direction: 'inbound' | 'outbound';
    from_email: string;
    from_name?: string | null;
    recipient_email: string;
    subject: string;
    body: string;
    status: string;
    message_id?: string | null;
    in_reply_to?: string | null;
    attachments?: Attachment[] | null;
    created_at: string;
    sent_at?: string | null;
    read_at?: string | null;
    is_read: boolean;
    delivered_at?: string | null;
    opened_at?: string | null;
    bounced_at?: string | null;
    error_message?: string | null;
    account?: { id: number; name: string; account_number: string; email?: string; phone?: string } | null;
}

interface ShowEmailProps {
    email: EmailDetail;
    thread: ThreadMessage[];
    can: { reply: boolean; canReply: boolean; claim: boolean; delete: boolean };
    conversation: { is_shared: boolean; claimed_by: string | null; claimed_by_me: boolean };
}

// ─── Helpers ──────────────────────────────────────────────────────────────────

const STATUS_CLASS: Record<string, string> = {
    sent: 'bg-blue-100 text-blue-700',
    delivered: 'bg-green-100 text-green-700',
    opened: 'bg-emerald-100 text-emerald-700',
    failed: 'bg-red-100 text-red-700',
    bounced: 'bg-red-100 text-red-700',
    complained: 'bg-orange-100 text-orange-700',
    queued: 'bg-yellow-100 text-yellow-700',
    received: 'bg-sky-100 text-sky-700',
    read: 'bg-muted text-muted-foreground',
    clicked: 'bg-purple-100 text-purple-700',
};

function fmtBytes(b: number): string {
    if (b < 1024) return `${b} B`;
    if (b < 1048576) return `${(b / 1024).toFixed(1)} KB`;
    return `${(b / 1048576).toFixed(1)} MB`;
}

// ─── Component ────────────────────────────────────────────────────────────────

export default function ShowEmail() {
    const { email, thread, can, conversation } = usePage<SharedData & ShowEmailProps>().props;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Emails', href: route('emails.index') },
        { title: email.subject, href: '#' },
    ];

    const handleDelete = () => {
        if (confirm('Delete this email from logs?')) router.delete(route('emails.destroy', email.id));
    };

    const handleClaim = () => {
        router.post(route('emails.claim', email.id), {}, { preserveScroll: true });
    };

    // Delivery timeline shown for outbound emails
    const timeline =
        email.direction === 'outbound'
            ? [
                  { label: 'Sent', time: email.sent_at, icon: Send, done: !!email.sent_at, warn: false },
                  { label: 'Delivered', time: email.delivered_at, icon: CheckCircle2, done: !!email.delivered_at, warn: false },
                  { label: 'Opened', time: email.opened_at, icon: Eye, done: !!email.opened_at, warn: false },
                  { label: 'Bounced', time: email.bounced_at, icon: AlertCircle, done: !!email.bounced_at, warn: true },
                  { label: 'Failed', time: null, icon: AlertCircle, done: email.status === 'failed', warn: true },
                  { label: 'Complaint', time: null, icon: AlertCircle, done: email.status === 'complained', warn: true },
                  { label: 'Clicked', time: null, icon: ExternalLink, done: email.status === 'clicked', warn: false },
              ]
            : [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={email.subject} />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                {/* ── Header ── */}
                <div className="flex items-start justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-3">
                        <Link href={route('emails.index', { tab: email.direction === 'inbound' ? 'inbox' : 'sent' })}>
                            <Button variant="outline" size="sm">
                                <ArrowLeft size={14} className="mr-1" /> Back
                            </Button>
                        </Link>
                        <h1 className="truncate text-lg font-semibold">{email.subject}</h1>
                    </div>
                    <div className="flex shrink-0 gap-2">
                        {can.reply && can.canReply && email.direction === 'inbound' && (
                            <Link href={route('emails.reply', email.id)}>
                                <Button size="sm">
                                    <Reply size={14} className="mr-1" /> Reply
                                </Button>
                            </Link>
                        )}
                        {can.delete && (
                            <Button variant="destructive" size="sm" onClick={handleDelete}>
                                <Trash size={14} className="mr-1" /> Delete
                            </Button>
                        )}
                    </div>
                </div>

                {/* ── Main grid ── */}
                <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
                    {conversation.is_shared && (
                        <Card className="lg:col-span-3">
                            <CardContent className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="text-sm">
                                    <p className="font-medium">Shared inbox conversation</p>
                                    <p className="text-muted-foreground">
                                        {conversation.claimed_by
                                            ? `Claimed by ${conversation.claimed_by}${conversation.claimed_by_me ? ' (you)' : ''}`
                                            : 'Unclaimed — claim it before replying so teammates do not duplicate responses.'}
                                    </p>
                                </div>
                                {can.claim && !conversation.claimed_by && <Button onClick={handleClaim}>Claim conversation</Button>}
                            </CardContent>
                        </Card>
                    )}

                    {/* Thread / body column */}
                    <div className="space-y-3 lg:col-span-2">
                        {thread.map((msg) => (
                            <Card key={msg.id} className={msg.id === email.id ? 'ring-2 ring-blue-500/40' : 'opacity-75'}>
                                <CardHeader className="px-4 pt-4 pb-2">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            {msg.direction === 'inbound' ? (
                                                <p className="truncate text-sm font-medium">
                                                    {msg.from_name ? (
                                                        <>
                                                            {msg.from_name}{' '}
                                                            <span className="text-muted-foreground font-normal">&lt;{msg.from_email}&gt;</span>
                                                        </>
                                                    ) : (
                                                        msg.from_email
                                                    )}
                                                </p>
                                            ) : (
                                                <p className="text-muted-foreground truncate text-sm">
                                                    You &rarr; <span className="text-foreground font-medium">{msg.recipient_email}</span>
                                                </p>
                                            )}
                                            <p className="text-muted-foreground mt-0.5 text-xs">{new Date(msg.created_at).toLocaleString()}</p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-1.5">
                                            {msg.direction === 'outbound' && (
                                                <Badge className={`text-xs ${STATUS_CLASS[msg.status] || ''}`}>{msg.status}</Badge>
                                            )}
                                            {msg.direction === 'inbound' && !msg.is_read && (
                                                <Badge className="bg-blue-600 text-xs text-white">Unread</Badge>
                                            )}
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent className="px-4 pb-4">
                                    {/* Email body */}
                                    <div
                                        className="prose prose-sm dark:prose-invert bg-muted/20 max-w-none overflow-auto rounded-md border p-3 text-sm leading-relaxed"
                                        dangerouslySetInnerHTML={{ __html: msg.body }}
                                    />

                                    {/* Attachments */}
                                    {msg.attachments && msg.attachments.length > 0 && (
                                        <div className="mt-3 space-y-1.5">
                                            <p className="text-muted-foreground flex items-center gap-1 text-xs font-medium">
                                                <Paperclip size={12} />
                                                {msg.attachments.length} attachment{msg.attachments.length !== 1 ? 's' : ''}
                                            </p>
                                            {msg.attachments.map((att, i) => (
                                                <a
                                                    key={i}
                                                    href={`/storage/${att.path}`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="bg-muted flex items-center gap-2 rounded px-2.5 py-1.5 text-xs text-blue-600 hover:underline"
                                                >
                                                    <Paperclip size={11} />
                                                    <span className="flex-1 truncate">{att.name}</span>
                                                    <span className="text-muted-foreground shrink-0">{fmtBytes(att.size)}</span>
                                                    <ExternalLink size={10} className="shrink-0" />
                                                </a>
                                            ))}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>

                    {/* Sidebar */}
                    <div className="space-y-4">
                        {/* Account card */}
                        {email.account && (
                            <Card>
                                <CardHeader className="px-4 pt-4 pb-2">
                                    <CardTitle className="text-sm">Account</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-1.5 px-4 pb-4">
                                    <Link
                                        href={route('accounts.show', email.account.id)}
                                        className="flex items-center gap-1 text-sm font-medium text-blue-600 hover:underline"
                                    >
                                        {email.account.name} <ExternalLink size={11} />
                                    </Link>
                                    <p className="text-muted-foreground text-xs">{email.account.account_number}</p>
                                    {email.account.email && <p className="text-xs">{email.account.email}</p>}
                                    {email.account.phone && <p className="text-xs">{email.account.phone}</p>}
                                </CardContent>
                            </Card>
                        )}

                        {/* Delivery timeline — outbound only */}
                        {email.direction === 'outbound' && (
                            <Card>
                                <CardHeader className="flex flex-row items-center justify-between px-4 pt-4 pb-2">
                                    <CardTitle className="text-sm">Delivery Tracking</CardTitle>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Refresh delivery status"
                                        onClick={() => router.reload({ only: ['email', 'thread'] })}
                                    >
                                        <RefreshCw size={14} />
                                    </Button>
                                </CardHeader>
                                <CardContent className="space-y-2 px-4 pb-4">
                                    {timeline.map(({ label, time, icon: Icon, done, warn }) => (
                                        <div key={label} className={`flex items-center gap-2 text-sm ${done ? '' : 'opacity-35'}`}>
                                            <Icon size={14} className={done ? (warn ? 'text-red-500' : 'text-green-600') : 'text-muted-foreground'} />
                                            <span className={done ? 'font-medium' : ''}>{label}</span>
                                            {time && (
                                                <span className="text-muted-foreground ml-auto text-xs">{new Date(time).toLocaleDateString()}</span>
                                            )}
                                        </div>
                                    ))}
                                    {email.status === 'sent' && !email.delivered_at && (
                                        <p className="text-muted-foreground pt-1 text-xs">
                                            Accepted by the email provider; delivery confirmation is still pending.
                                        </p>
                                    )}
                                    {email.error_message && (
                                        <p className="bg-destructive/10 text-destructive rounded-md p-2 text-xs">{email.error_message}</p>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {/* Metadata */}
                        <Card>
                            <CardHeader className="px-4 pt-4 pb-2">
                                <CardTitle className="text-sm">Details</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2.5 px-4 pb-4">
                                {[
                                    ['Direction', email.direction],
                                    ['From', email.from_email],
                                    ['To', email.recipient_email],
                                    ['Date', new Date(email.created_at).toLocaleString()],
                                    ...(email.message_id ? [['Message-Id', email.message_id]] : []),
                                ].map(([label, value]) => (
                                    <div key={label}>
                                        <p className="text-muted-foreground text-[11px] tracking-wide uppercase">{label}</p>
                                        <p className="text-xs break-all">{value}</p>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
