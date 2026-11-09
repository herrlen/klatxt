// Entscheidungslogik der Bezahlung: was bei welcher Zahlung mit dem Abo passiert. Rein, ohne
// Datenbank und ohne Anbieter – alles Weitere führt billing/service.ts aus.

import { addInterval, type Interval, type Plan } from "./plans";

/** Zahlungsstatus wie bei Mollie */
export type PaymentStatus = "open" | "pending" | "authorized" | "paid" | "failed" | "canceled" | "expired";

/** Zahlung, wie sie der Anbieter meldet (bereits beim Anbieter nachgeschlagen, nicht aus dem Webhook) */
export type ProviderPayment = {
  id: string;
  status: PaymentStatus;
  sequenceType: "first" | "recurring" | "oneoff";
  customerId: string | null;
  subscriptionId: string | null;
  amountCents: number;
  chargedBackCents: number;
  refundedCents: number;
  paidAt: Date | null;
  metadata: { userId?: string; plan?: string; interval?: string };
};

export type SubState = "pending" | "active" | "canceled" | "ended" | "failed";

export type SubRow = {
  id: string;
  userId: string;
  plan: Plan;
  interval: Interval;
  status: SubState;
  providerSubscriptionId: string | null;
  periodEnd: Date | null;
};

export type Action =
  | { kind: "ignore"; reason: string }
  /** Erste Zahlung bezahlt: Abo beim Anbieter anlegen (Start = Ende des ersten Zeitraums), Tarif freischalten */
  | { kind: "activate"; periodStart: Date; periodEnd: Date }
  /** Erste Zahlung abgebrochen, abgelaufen oder fehlgeschlagen: Buchungsversuch beenden, nichts gebucht */
  | { kind: "abort" }
  /** Folgezahlung bezahlt: bezahlten Zeitraum verlängern */
  | { kind: "renew"; periodEnd: Date }
  /** Folgezahlung fehlgeschlagen oder Rückbuchung: Abo beenden, zurück auf Free */
  | { kind: "terminate"; status: "failed"; reason: "payment_failed" | "chargeback" };

const FINAL_FAIL: PaymentStatus[] = ["failed", "canceled", "expired"];

/**
 * @param alreadyPaid  Diese Zahlung wurde schon als bezahlt verbucht (Webhook kommt mehrfach).
 */
export function decide(payment: ProviderPayment, sub: SubRow | null, alreadyPaid: boolean, now: Date): Action {
  if (!sub) return { kind: "ignore", reason: "unbekanntes Abo" };

  // Rückbuchung schlägt alles: Leistung endet, auch wenn die Zahlung vorher bezahlt war
  if (payment.chargedBackCents > 0) {
    return sub.status === "failed" || sub.status === "ended"
      ? { kind: "ignore", reason: "schon beendet" }
      : { kind: "terminate", status: "failed", reason: "chargeback" };
  }

  if (payment.sequenceType === "first") {
    if (FINAL_FAIL.includes(payment.status)) {
      return sub.status === "pending" ? { kind: "abort" } : { kind: "ignore", reason: `erste Zahlung ${payment.status}` };
    }
    if (payment.status !== "paid") return { kind: "ignore", reason: `erste Zahlung ${payment.status}` };
    if (alreadyPaid || sub.status !== "pending") return { kind: "ignore", reason: "schon aktiviert" };
    const start = payment.paidAt ?? now;
    return { kind: "activate", periodStart: start, periodEnd: addInterval(start, sub.interval) };
  }

  if (payment.sequenceType === "recurring") {
    if (payment.status === "paid") {
      if (alreadyPaid) return { kind: "ignore", reason: "schon verlängert" };
      if (sub.status !== "active" && sub.status !== "canceled") return { kind: "ignore", reason: `Abo ${sub.status}` };
      const base = sub.periodEnd && sub.periodEnd > now ? sub.periodEnd : now;
      return { kind: "renew", periodEnd: addInterval(base, sub.interval) };
    }
    if (FINAL_FAIL.includes(payment.status)) {
      return sub.status === "active"
        ? { kind: "terminate", status: "failed", reason: "payment_failed" }
        : { kind: "ignore", reason: `Abo ${sub.status}` };
    }
  }
  return { kind: "ignore", reason: `Status ${payment.status}` };
}

/** Gekündigte Abos, deren bezahlter Zeitraum vorbei ist, enden (stündlicher Lauf). */
export const isExpiredCancellation = (sub: Pick<SubRow, "status" | "periodEnd">, now: Date) =>
  sub.status === "canceled" && sub.periodEnd !== null && sub.periodEnd <= now;
