// Betreiber von Klatxt – gleiche Angaben wie in wawisys (packages/legal/src/company.ts). Rechnungen
// und Rechtstexte lesen von hier.
export const OPERATOR = {
  name: "Studio Luy UG (haftungsbeschränkt)",
  anschrift: ["Norderreihe 21", "22767 Hamburg"],
  land: "Deutschland",
  geschaeftsfuehrer: "Len Messerschmidt",
  registergericht: "Amtsgericht Hamburg",
  registernummer: "HRB 195975",
  ustId: "DE459298622",
} as const;

export const operatorLine = () => `${OPERATOR.name}, ${OPERATOR.anschrift.join(", ")}`;
