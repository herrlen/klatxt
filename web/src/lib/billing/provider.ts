// Anbieterneutrale Schnittstelle der Bezahlung (SPRINTPLAN Sprint 4). Ein Wechsel des Anbieters
// betrifft nur den Adapter (heute: mollie.ts).
import type { ProviderPayment } from "./logic";
import type { Interval } from "./plans";

export interface BillingProvider {
  readonly name: string;
  readonly testMode: boolean;
  createCustomer(opts: { name: string; email: string; userId: string }): Promise<string>;
  /** Kennt der Anbieter den Kunden in diesem Modus? Test- und Live-Kunden sind getrennt. */
  hasCustomer(customerId: string): Promise<boolean>;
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
  /**
   * Einmalige Zahlung über das bestehende Mandat (ohne Checkout), z. B. Aufpreis beim Hochstufen.
   * Bei Lastschrift kann „bezahlt“ einige Tage dauern.
   */
  createMandatePayment(opts: {
    customerId: string;
    amountCents: number;
    description: string;
    webhookUrl: string | null;
    metadata: Record<string, string>;
    idempotencyKey: string;
  }): Promise<{ id: string }>;
  /** Betrag und Beschreibung eines laufenden Abos ändern (gilt ab der nächsten Abbuchung) */
  updateSubscription(customerId: string, subscriptionId: string, opts: { amountCents: number; description: string }): Promise<void>;
  /** Zahlung erstatten (z. B. doppelt bezahlter Checkout); gleicher Schlüssel → keine zweite Erstattung */
  refundPayment(paymentId: string, amountCents: number, idempotencyKey: string): Promise<void>;
  /** Abo beenden; schon beendet → kein Fehler */
  cancelSubscription(customerId: string, subscriptionId: string): Promise<void>;
}
