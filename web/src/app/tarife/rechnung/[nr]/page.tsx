import { notFound } from "next/navigation";
import { getInvoice } from "@/lib/billing/service";
import { euro, VAT_RATE, vatOf } from "@/lib/billing/plans";
import { OPERATOR } from "@/lib/company";
import { requireUser } from "@/lib/session";
import { PrintButton } from "./PrintButton";

export const dynamic = "force-dynamic";
export const metadata = { title: "Rechnung – Klatxt" };

const dateDe = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(d);

/**
 * Rechnung als Kleinbetragsrechnung (§ 33 UStDV, bis 250 € brutto): Leistender, Datum, Leistung,
 * Bruttobetrag und Steuersatz. Alle Klatxt-Preise liegen darunter. Mit Firmendaten (Konto) steht
 * zusätzlich der Empfänger darauf – Stand zum Zeitpunkt der Rechnung. Zum Speichern: Drucken → PDF.
 */
export default async function RechnungPage({ params }: { params: Promise<{ nr: string }> }) {
  const user = await requireUser();
  const { nr } = await params;
  const inv = /^KX-\d{4}-\d{6}$/.test(nr) ? await getInvoice(user.id, nr) : null;
  if (!inv || !inv.paidAt) notFound();
  const vat = vatOf(inv.amountCents);

  return (
    <main className="mx-auto max-w-2xl px-6 py-10 text-sm leading-relaxed print:px-0 print:py-0">
      <div className="flex justify-between gap-6">
        <div>
          <p className="font-semibold">{OPERATOR.name}</p>
          {OPERATOR.anschrift.map((l) => (
            <p key={l}>{l}</p>
          ))}
          <p>{OPERATOR.land}</p>
        </div>
        <div className="text-right">
          <p className="text-lg font-semibold">Rechnung</p>
          <p>Nr. {inv.invoiceNumber}</p>
          <p>Datum: {dateDe(inv.paidAt)}</p>
        </div>
      </div>

      <div className="mt-8">
        <p className="text-muted">Rechnung an:</p>
        {inv.recipient ? (
          inv.recipient.split("\n").map((l) => <p key={l}>{l}</p>)
        ) : (
          <p>{user.email}</p>
        )}
      </div>

      <table className="mt-6 w-full border-collapse">
        <thead>
          <tr className="border-b border-line text-left">
            <th className="py-2">Leistung</th>
            <th className="py-2 text-right">Betrag</th>
          </tr>
        </thead>
        <tbody>
          <tr className="border-b border-line">
            <td className="py-2">
              {inv.description}
              <br />
              <span className="text-muted">KI-Chat-Dienst, Leistungszeitraum ab {dateDe(inv.paidAt)}</span>
            </td>
            <td className="py-2 text-right">{euro(inv.amountCents)}</td>
          </tr>
        </tbody>
      </table>
      <div className="mt-3 flex flex-col items-end gap-1">
        <p>Nettobetrag: {euro(inv.amountCents - vat)}</p>
        <p>
          zzgl. {VAT_RATE} % USt.: {euro(vat)}
        </p>
        <p className="text-base font-semibold">Gesamtbetrag: {euro(inv.amountCents)}</p>
      </div>
      <p className="mt-6">Der Betrag wurde über Mollie bezahlt. Vielen Dank!</p>

      <footer className="mt-10 border-t border-line pt-3 text-xs text-muted">
        {OPERATOR.name} · {OPERATOR.anschrift.join(", ")} · Geschäftsführer: {OPERATOR.geschaeftsfuehrer} · {OPERATOR.registergericht},{" "}
        {OPERATOR.registernummer} · USt-IdNr. {OPERATOR.ustId}
      </footer>
      <PrintButton />
    </main>
  );
}
