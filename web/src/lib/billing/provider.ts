// Anbieterneutrale Schnittstelle der Bezahlung (SPRINTPLAN Sprint 4). Ein Wechsel des Anbieters
// betrifft nur den Adapter (heute: mollie.ts).
import type { ProviderPayment } from "./logic";
import type { Interval } from "./plans";

export interface BillingProvider {
  readonly name: string;
  readonly testMode: boolean;
  createCustomer(opts: { name: string; email: string; userId: string }): Promise<string>;
  /** Erste Zahlung, die zugleich das Mandat für Folgezahlungen anlegt */
  createFirstPayment(opts: {
    customerId: string;
    amountCents: number;
    description: string;
    redirectUrl: string;
    webhookUrl: string | null;
    metadata: Record<string, string>;
  }): Promise<{ id: string; checkoutUrl: string }>;
  getPayment(id: string): Promise<ProviderPayment>;
  createSubscription(opts: {
    customerId: string;
    amountCents: number;
    interval: Interval;
    /** erste Folgezahlung (YYYY-MM-DD) */
    startDate: string;
    description: string;
    webhookUrl: string | null;
    metadata: Record<string, string>;
    /** gleicher Schlüssel → kein zweites Abo */
    idempotencyKey: string;
  }): Promise<string>;
  /** Abo beenden; schon beendet → kein Fehler */
  cancelSubscription(customerId: string, subscriptionId: string): Promise<void>;
}
