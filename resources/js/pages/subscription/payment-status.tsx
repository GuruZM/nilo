import {
    Panel,
    PillButton,
    SoftTile,
    TotalRow,
    pillButtonClass,
} from '@/components/dashboard/primitives';
import NiloSpinner from '@/components/nilo-spinner';
import { GateShell } from '@/components/subscription/gate-shell';
import { formatMoney } from '@/lib/money';
import { toast } from '@/lib/toast';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePoll } from '@inertiajs/react';
import { CheckCircle2, Clock3, Smartphone, XCircle } from 'lucide-react';
import { useEffect, useRef } from 'react';

interface PaymentStatusProps {
    payment: {
        id: number;
        /** The plan this payment is for, so an abandoned checkout can be paid again. */
        plan_id: number | null;
        amount: string;
        currency_code: string;
        charged_amount: string | null;
        charged_currency_code: string | null;
        payment_method: string;
        status: string;
        gateway_status: string | null;
        /** The mobile money number a Redstone prompt went to. */
        phone_number: string | null;
        created_at: string;
        plan: { name: string } | null;
    } | null;
    subscription: {
        status: string;
        plan: { name: string } | null;
    } | null;
    /**
     * The gateway's explanation of a failure, safe to show the customer. For
     * Redstone it is already written for them and replaces the stock copy.
     */
    gatewayMessage?: string | null;
    /**
     * For a mobile money payment that failed or timed out: a short headline
     * and what to do next, written from Redstone's own answer.
     */
    guidance?: { title: string; message: string } | null;
}

const AMBER =
    'bg-amber-500/10 text-amber-700 dark:bg-amber-500/15 dark:text-amber-400';
const EMERALD =
    'bg-emerald-500/10 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-400';
const ROSE =
    'bg-rose-500/10 text-rose-700 dark:bg-rose-500/15 dark:text-rose-400';

const STATUS_CONFIG = {
    pending: {
        icon: Clock3,
        wellClass: AMBER,
        title: 'Payment pending confirmation',
        description:
            'Your payment has been submitted and is awaiting confirmation. This usually takes a few hours.',
    },
    confirmed: {
        icon: CheckCircle2,
        wellClass: EMERALD,
        title: 'Payment confirmed',
        description:
            'Your payment has been confirmed and your subscription is now active.',
    },
    rejected: {
        icon: XCircle,
        wellClass: ROSE,
        title: 'Payment rejected',
        description:
            'Your payment could not be verified. Please try again or contact support.',
    },
} as const;

/**
 * DPO was the card gateway before Redstone. Nothing new is opened there, but
 * the payments it settled still have to read, and a checkout abandoned on its
 * hosted page can no longer be resumed — the customer pays by mobile money
 * instead. These key off what DPO said rather than off the admin queue.
 */
const DPO_CONFIG = {
    pending: {
        icon: XCircle,
        wellClass: AMBER,
        title: 'Payment not completed',
        description:
            'This checkout was started with our previous card provider and cannot be resumed. Pay with mobile money instead.',
    },
    paid: STATUS_CONFIG.confirmed,
    cancelled: {
        icon: XCircle,
        wellClass: AMBER,
        title: 'Payment cancelled',
        description: 'You cancelled before the payment went through.',
    },
    expired: {
        icon: XCircle,
        wellClass: ROSE,
        title: 'Payment expired',
        description:
            'The payment session timed out before it was completed. Please start again.',
    },
    failed: {
        icon: XCircle,
        wellClass: ROSE,
        title: 'Payment was not completed',
        description:
            'Your bank or mobile money provider did not approve the payment.',
    },
} as const;

/**
 * A Redstone payment is answered on the phone, not on a hosted page, so the
 * waiting copy points at the handset and the failures are closed with the
 * plain-language reason the server already wrote.
 */
const REDSTONE_CONFIG = {
    pending: {
        icon: Smartphone,
        wellClass: AMBER,
        title: 'Approve the payment on your phone',
        description:
            'Enter your mobile money PIN on your phone to approve the request. This page updates on its own.',
    },
    paid: STATUS_CONFIG.confirmed,
    cancelled: {
        icon: XCircle,
        wellClass: AMBER,
        title: 'Payment request replaced',
        description: 'This request was replaced by a newer one.',
    },
    expired: {
        icon: XCircle,
        wellClass: ROSE,
        title: 'Payment request timed out',
        description:
            'The request was not approved in time. Nothing was charged.',
    },
    failed: {
        icon: XCircle,
        wellClass: ROSE,
        title: 'Payment was not completed',
        description:
            'Your mobile money provider did not approve the payment. Nothing was charged.',
    },
} as const;

const METHOD_LABELS: Record<string, string> = {
    mobile_money: 'Mobile money',
    /** Retired in favour of mobile_money; kept so old payments still read. */
    airtel_money: 'Airtel Money',
    bank_transfer: 'Bank transfer',
    coupon: 'Coupon',
    dpo: 'Card / mobile money',
    redstone: 'Mobile money',
};

/** 260971234567 as the customer typed it: 0971234567. */
function localMobileNumber(msisdn: string): string {
    for (const code of ['260', '233']) {
        if (msisdn.startsWith(code)) {
            return `0${msisdn.slice(code.length)}`;
        }
    }

    return msisdn;
}

export default function PaymentStatus({
    payment,
    gatewayMessage,
    guidance,
}: PaymentStatusProps) {
    const status = payment?.status ?? 'pending';
    const isDpo = payment?.payment_method === 'dpo';
    const isRedstone = payment?.payment_method === 'redstone';
    const isGateway = isDpo || isRedstone;
    const gatewayStatus = payment?.gateway_status ?? 'pending';

    const config = isRedstone
        ? (REDSTONE_CONFIG[gatewayStatus as keyof typeof REDSTONE_CONFIG] ??
          REDSTONE_CONFIG.pending)
        : isDpo
          ? (DPO_CONFIG[gatewayStatus as keyof typeof DPO_CONFIG] ??
            DPO_CONFIG.pending)
          : (STATUS_CONFIG[status as keyof typeof STATUS_CONFIG] ??
            STATUS_CONFIG.pending);

    /**
     * A Redstone prompt is answered on the phone within a minute or two, so
     * the page keeps asking while it is out. Each reload asks Redstone on the
     * server, so the plan activates here even when the webhook cannot reach
     * this host. Stopped the moment there is an answer.
     */
    const waitingOnPhone =
        isRedstone && status === 'pending' && gatewayStatus === 'pending';

    const { stop } = usePoll(
        3000,
        { only: ['payment', 'subscription', 'gatewayMessage', 'guidance'] },
        { autoStart: waitingOnPhone },
    );

    useEffect(() => {
        if (!waitingOnPhone) {
            stop();
        }
    }, [waitingOnPhone, stop]);

    /**
     * When the request fails while the customer is watching, the reason and
     * the next step also pop up as a toast. Only on that change, so reopening
     * an old failed payment later does not raise it again.
     */
    const wasWaiting = useRef(waitingOnPhone);

    useEffect(() => {
        if (wasWaiting.current && !waitingOnPhone && guidance) {
            toast.error(guidance.title, {
                description: guidance.message,
                duration: 10000,
            });
        }

        wasWaiting.current = waitingOnPhone;
    }, [waitingOnPhone, guidance]);

    const Icon = config.icon;
    /**
     * A DPO checkout the customer walked away from cannot be picked up again
     * now that gateway is retired, so they are sent to pay for the same plan
     * by mobile money instead.
     */
    const abandonedAtDpo = isDpo && gatewayStatus === 'pending';
    const payAgainHref = payment?.plan_id
        ? `/subscription/payment/${payment.plan_id}`
        : '/subscription/select';
    const canRetry = isGateway
        ? ['failed', 'cancelled', 'expired'].includes(gatewayStatus)
        : status === 'rejected';

    const sentTo = payment?.phone_number
        ? localMobileNumber(payment.phone_number)
        : null;

    const title = guidance?.title ?? config.title;
    const description = isRedstone
        ? waitingOnPhone
            ? `We sent a payment request to ${sentTo ?? 'your mobile money number'}. ${config.description}`
            : (guidance?.message ?? gatewayMessage ?? config.description)
        : config.description;

    return (
        <GateShell title="Payment status">
            <Head title="Payment Status" />

            <Panel className="text-center">
                <span
                    className={cn(
                        'mx-auto grid h-16 w-16 place-items-center rounded-2xl',
                        config.wellClass,
                    )}
                >
                    <Icon className="h-8 w-8" />
                </span>

                <div className="mt-4 text-lg font-semibold">{title}</div>
                <p className="mx-auto mt-1 max-w-sm text-sm text-muted-foreground">
                    {description}
                </p>

                {waitingOnPhone ? (
                    <p className="mx-auto mt-3 inline-flex items-center gap-2 text-xs text-muted-foreground">
                        <NiloSpinner size={14} />
                        Waiting for your approval…
                    </p>
                ) : null}

                {gatewayMessage && !isRedstone ? (
                    <p className="mx-auto mt-2 max-w-sm text-xs text-muted-foreground">
                        Provider said: {gatewayMessage}
                    </p>
                ) : null}

                {payment ? (
                    <SoftTile className="mt-5 flex flex-col gap-2 text-left">
                        <TotalRow
                            label="Plan"
                            value={payment.plan?.name ?? '—'}
                        />
                        <TotalRow
                            label="Amount"
                            value={formatMoney(
                                payment.charged_amount ?? payment.amount,
                                payment.charged_currency_code ??
                                    payment.currency_code,
                            )}
                            strong
                        />
                        <TotalRow
                            label="Method"
                            value={
                                METHOD_LABELS[payment.payment_method] ??
                                payment.payment_method
                            }
                        />
                        <TotalRow
                            label="Submitted"
                            value={new Date(
                                payment.created_at,
                            ).toLocaleDateString()}
                        />
                    </SoftTile>
                ) : null}

                <div className="mt-5 flex flex-col items-center gap-2">
                    {status === 'confirmed' ? (
                        <Link
                            href="/dashboard"
                            className={pillButtonClass('solid', 'md', 'w-full')}
                        >
                            Go to dashboard
                        </Link>
                    ) : null}

                    {canRetry ? (
                        <Link
                            href={
                                isRedstone
                                    ? payAgainHref
                                    : '/subscription/select'
                            }
                            className={pillButtonClass('solid', 'md', 'w-full')}
                        >
                            Try again
                        </Link>
                    ) : null}

                    {abandonedAtDpo ? (
                        <Link
                            href={payAgainHref}
                            className={pillButtonClass('solid', 'md', 'w-full')}
                        >
                            <Smartphone className="h-4 w-4" />
                            Pay with mobile money
                        </Link>
                    ) : null}

                    {status === 'pending' && !abandonedAtDpo ? (
                        <>
                            <PillButton
                                variant="soft"
                                className="w-full"
                                onClick={() =>
                                    router.reload({ only: ['payment'] })
                                }
                            >
                                Refresh status
                            </PillButton>
                            <p className="text-xs text-muted-foreground">
                                You will be able to access the app once your
                                payment is confirmed.
                            </p>
                        </>
                    ) : null}
                </div>
            </Panel>
        </GateShell>
    );
}
