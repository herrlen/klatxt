import { describe, expect, it } from "vitest";
import { mapPayment, mollie } from "./mollie";

function fakeFetch(responses: Record<string, unknown>) {
  const calls: { url: string; method: string; body: unknown; headers: Record<string, string> }[] = [];
  const f = (async (url: string, init: RequestInit) => {
    calls.push({ url, method: init.method!, body: init.body ? JSON.parse(String(init.body)) : null, headers: init.headers as Record<string, string> });
    const key = `${init.method} ${new URL(url).pathname}`;
    const r = responses[key];
    if (r === 204) return new Response(null, { status: 204 });
    if (typeof r === "number") return new Response(JSON.stringify({ detail: "x" }), { status: r });
    return new Response(JSON.stringify(r ?? {}), { status: 200 });
  }) as unknown as typeof fetch;
  return { f, calls };
}

describe("Mollie-Adapter", () => {
  it("erste Zahlung: Betrag als String, sequenceType first, Webhook nur wenn gesetzt", async () => {
    const { f, calls } = fakeFetch({ "POST /v2/payments": { id: "tr_1", _links: { checkout: { href: "https://mollie/checkout" } } } });
    const m = mollie("test_abc", f);
    expect(m.testMode).toBe(true);
    const r = await m.createFirstPayment({
      customerId: "cst_1",
      amountCents: 799,
      description: "Klatxt Pro (monatlich)",
      redirectUrl: "https://chat.klatxt.de/tarife?abo=x",
      webhookUrl: null,
      metadata: { userId: "u1" },
    });
    expect(r).toEqual({ id: "tr_1", checkoutUrl: "https://mollie/checkout" });
    expect(calls[0]!.body).toMatchObject({ amount: { currency: "EUR", value: "7.99" }, sequenceType: "first", customerId: "cst_1", locale: "de_DE" });
    expect(calls[0]!.body).not.toHaveProperty("webhookUrl");
    expect(calls[0]!.headers.authorization).toBe("Bearer test_abc");
  });

  it("Abo: Intervall, Startdatum, Idempotency-Key", async () => {
    const { f, calls } = fakeFetch({ "POST /v2/customers/cst_1/subscriptions": { id: "sub_1" } });
    const id = await mollie("test_abc", f).createSubscription({
      customerId: "cst_1",
      amountCents: 19_900,
      interval: "year",
      startDate: "2027-11-09",
      description: "Klatxt Pro (jährlich) – seit 2026-11-09",
      webhookUrl: "https://chat.klatxt.de/api/billing/webhook",
      metadata: {},
      idempotencyKey: "klatxt-sub-s1",
    });
    expect(id).toBe("sub_1");
    expect(calls[0]!.body).toMatchObject({ amount: { value: "199.00" }, interval: "12 months", startDate: "2027-11-09" });
    expect(calls[0]!.headers["idempotency-key"]).toBe("klatxt-sub-s1");
  });

  it("Kündigen: schon gekündigt (422) oder unbekannt (404) ist kein Fehler, 500 schon", async () => {
    for (const status of [404, 422]) {
      const { f } = fakeFetch({ "DELETE /v2/customers/c/subscriptions/s": status });
      await expect(mollie("test_x", f).cancelSubscription("c", "s")).resolves.toBeUndefined();
    }
    const { f } = fakeFetch({ "DELETE /v2/customers/c/subscriptions/s": 500 });
    await expect(mollie("test_x", f).cancelSubscription("c", "s")).rejects.toThrow(/Mollie 500/);
  });

  it("Kunde vorhanden: 200 → ja, 404/410 (anderer Modus) → nein, 500 → Fehler", async () => {
    await expect(mollie("live_x", fakeFetch({ "GET /v2/customers/c": { id: "c" } }).f).hasCustomer("c")).resolves.toBe(true);
    for (const status of [404, 410]) {
      await expect(mollie("live_x", fakeFetch({ "GET /v2/customers/c": status }).f).hasCustomer("c")).resolves.toBe(false);
    }
    await expect(mollie("live_x", fakeFetch({ "GET /v2/customers/c": 500 }).f).hasCustomer("c")).rejects.toThrow(/Mollie 500/);
  });

  it("Aufpreis über das Mandat: sequenceType recurring, ohne Checkout, mit Idempotency-Key", async () => {
    const { f, calls } = fakeFetch({ "POST /v2/payments": { id: "tr_up" } });
    const r = await mollie("test_x", f).createMandatePayment({
      customerId: "cst_1",
      amountCents: 500,
      description: "Wechsel auf Klatxt Max (anteilig bis 2026-12-01)",
      webhookUrl: "https://chat.klatxt.de/api/billing/webhook",
      metadata: { upgradeTo: "max" },
      idempotencyKey: "klatxt-upg-1",
    });
    expect(r).toEqual({ id: "tr_up" });
    expect(calls[0]!.body).toMatchObject({ amount: { value: "5.00" }, sequenceType: "recurring", customerId: "cst_1" });
    expect(calls[0]!.body).not.toHaveProperty("redirectUrl");
    expect(calls[0]!.headers["idempotency-key"]).toBe("klatxt-upg-1");
  });

  it("Abo-Betrag ändern: PATCH mit neuem Betrag", async () => {
    const { f, calls } = fakeFetch({ "PATCH /v2/customers/cst_1/subscriptions/sub_1": {} });
    await mollie("test_x", f).updateSubscription("cst_1", "sub_1", { amountCents: 1990, description: "Klatxt Max (monatlich)" });
    expect(calls[0]).toMatchObject({ method: "PATCH", body: { amount: { currency: "EUR", value: "19.90" }, description: "Klatxt Max (monatlich)" } });
  });

  it("Live-Schlüssel spricht immer die echte API an, auch mit Test-Adresse", async () => {
    const { f, calls } = fakeFetch({ "GET /v2/payments/tr_1": { id: "tr_1", status: "paid", amount: { value: "7.99" } } });
    await mollie("live_abc", f, "http://localhost:4499/v2").getPayment("tr_1");
    expect(calls[0]!.url).toBe("https://api.mollie.com/v2/payments/tr_1");
  });

  it("Zahlung abbilden: Cent, Rückbuchung, Abo-ID", () => {
    expect(
      mapPayment({
        id: "tr_2",
        status: "paid",
        sequenceType: "recurring",
        subscriptionId: "sub_1",
        customerId: "cst_1",
        amount: { value: "19.99", currency: "EUR" },
        amountChargedBack: { value: "19.99" },
        paidAt: "2026-12-09T10:00:00+00:00",
      }),
    ).toMatchObject({ amountCents: 1999, chargedBackCents: 1999, subscriptionId: "sub_1", sequenceType: "recurring" });
  });

  it("Erstattung: Betrag und Idempotency-Key", async () => {
    const { f, calls } = fakeFetch({ "POST /v2/payments/tr_9/refunds": { id: "re_1" } });
    await mollie("test_abc", f).refundPayment("tr_9", 990, "klatxt-refund-tr_9");
    expect(calls[0]!.body).toEqual({ amount: { currency: "EUR", value: "9.90" } });
    expect(calls[0]!.headers["idempotency-key"]).toBe("klatxt-refund-tr_9");
  });
});
