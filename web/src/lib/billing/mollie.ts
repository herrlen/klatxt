// Mollie-Adapter (Mollie B.V., Amsterdam) – API v2 direkt per fetch, ohne SDK.
// Testschlüssel (test_…) laufen im Testmodus; Live nur mit ausdrücklicher Freigabe (service.ts).
import type { PaymentStatus, ProviderPayment } from "./logic";
import { amountValue, providerInterval } from "./plans";
import type { BillingProvider } from "./provider";

const API = "https://api.mollie.com/v2";

export class MollieError extends Error {
  constructor(
    readonly status: number,
    readonly detail: string,
  ) {
    super(`Mollie ${status}: ${detail}`);
  }
}

const cents = (amount: { value?: string } | null | undefined) =>
  amount?.value ? Math.round(Number.parseFloat(amount.value) * 100) : 0;

type MolliePayment = {
  id: string;
  status: PaymentStatus;
  sequenceType?: "first" | "recurring" | "oneoff";
  customerId?: string | null;
  subscriptionId?: string | null;
  amount: { value: string; currency: string };
  amountChargedBack?: { value: string } | null;
  amountRefunded?: { value: string } | null;
  paidAt?: string | null;
  metadata?: Record<string, string> | null;
  _links?: { checkout?: { href: string } };
};

export function mapPayment(p: MolliePayment): ProviderPayment {
  return {
    id: p.id,
    status: p.status,
    sequenceType: p.sequenceType ?? "oneoff",
    customerId: p.customerId ?? null,
    subscriptionId: p.subscriptionId ?? null,
    amountCents: cents(p.amount),
    chargedBackCents: cents(p.amountChargedBack),
    refundedCents: cents(p.amountRefunded),
    paidAt: p.paidAt ? new Date(p.paidAt) : null,
    metadata: p.metadata ?? {},
  };
}

/**
 * @param apiUrl nur für lokale Tests (Nachbau der API); mit Live-Schlüssel immer die echte API
 */
export function mollie(apiKey: string, fetchImpl: typeof fetch = fetch, apiUrl = API): BillingProvider {
  const base = apiKey.startsWith("live_") ? API : apiUrl;
  async function call<T>(method: string, path: string, body?: unknown, idempotencyKey?: string): Promise<T> {
    const res = await fetchImpl(`${base}${path}`, {
      method,
      headers: {
        authorization: `Bearer ${apiKey}`,
        ...(body ? { "content-type": "application/json" } : {}),
        // Wiederholte Aufrufe (z. B. nach Abbruch) legen nichts doppelt an
        ...(idempotencyKey ? { "idempotency-key": idempotencyKey } : {}),
      },
      body: body ? JSON.stringify(body) : undefined,
      signal: AbortSignal.timeout(15_000),
    });
    if (res.status === 204) return undefined as T;
    const data = (await res.json().catch(() => ({}))) as { detail?: string };
    if (!res.ok) throw new MollieError(res.status, data.detail ?? res.statusText);
    return data as T;
  }
  const eur = (c: number) => ({ currency: "EUR", value: amountValue(c) });

  return {
    name: "mollie",
    testMode: apiKey.startsWith("test_"),
    async createCustomer({ name, email, userId }) {
      return (await call<{ id: string }>("POST", "/customers", { name, email, locale: "de_DE", metadata: { userId } })).id;
    },
    async hasCustomer(customerId) {
      try {
        await call("GET", `/customers/${encodeURIComponent(customerId)}`);
        return true;
      } catch (err) {
        // Kunde aus dem anderen Modus (Test/Live) oder gelöscht
        if (err instanceof MollieError && (err.status === 404 || err.status === 410)) return false;
        throw err;
      }
    },
    async createFirstPayment(o) {
      const p = await call<MolliePayment>("POST", "/payments", {
        amount: eur(o.amountCents),
        description: o.description,
        redirectUrl: o.redirectUrl,
        ...(o.webhookUrl ? { webhookUrl: o.webhookUrl } : {}),
        customerId: o.customerId,
        sequenceType: "first",
        locale: "de_DE",
        metadata: o.metadata,
      });
      const checkoutUrl = p._links?.checkout?.href;
      if (!checkoutUrl) throw new MollieError(502, "keine Checkout-Adresse");
      return { id: p.id, checkoutUrl };
    },
    async getPayment(id) {
      return mapPayment(await call<MolliePayment>("GET", `/payments/${encodeURIComponent(id)}`));
    },
    async createSubscription(o) {
      const s = await call<{ id: string }>("POST", `/customers/${encodeURIComponent(o.customerId)}/subscriptions`, {
        amount: eur(o.amountCents),
        interval: providerInterval(o.interval),
        startDate: o.startDate,
        description: o.description,
        ...(o.webhookUrl ? { webhookUrl: o.webhookUrl } : {}),
        metadata: o.metadata,
      }, o.idempotencyKey);
      return s.id;
    },
    async createMandatePayment(o) {
      const p = await call<MolliePayment>(
        "POST",
        "/payments",
        {
          amount: eur(o.amountCents),
          description: o.description,
          ...(o.webhookUrl ? { webhookUrl: o.webhookUrl } : {}),
          customerId: o.customerId,
          sequenceType: "recurring",
          metadata: o.metadata,
        },
        o.idempotencyKey,
      );
      return { id: p.id };
    },
    async updateSubscription(customerId, subscriptionId, o) {
      await call("PATCH", `/customers/${encodeURIComponent(customerId)}/subscriptions/${encodeURIComponent(subscriptionId)}`, {
        amount: eur(o.amountCents),
        description: o.description,
      });
    },
    async refundPayment(paymentId, amountCents, idempotencyKey) {
      await call("POST", `/payments/${encodeURIComponent(paymentId)}/refunds`, { amount: eur(amountCents) }, idempotencyKey);
    },
    async cancelSubscription(customerId, subscriptionId) {
      try {
        await call("DELETE", `/customers/${encodeURIComponent(customerId)}/subscriptions/${encodeURIComponent(subscriptionId)}`);
      } catch (err) {
        // schon gekündigt (422) oder unbekannt (404): Ziel erreicht
        if (err instanceof MollieError && (err.status === 404 || err.status === 422)) return;
        throw err;
      }
    },
  };
}
