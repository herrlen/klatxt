import { describe, expect, it } from "vitest";
import { AI_HEADERS, aiLabel, EXPORT_KENNZEICHNUNG } from "./ai-label";

describe("KI-Kennzeichnung in der Web-App (K2)", () => {
  it("Header und Feld mit IPTC-Vokabular, Alias statt Modell-ID", () => {
    expect(AI_HEADERS).toEqual({ "x-ai-generated": "true", "x-ai-source-type": "trainedAlgorithmicMedia" });
    expect(aiLabel("fast")).toEqual({ ki_erzeugt: true, digital_source_type: "trainedAlgorithmicMedia", modell: "fast" });
    expect(EXPORT_KENNZEICHNUNG.digital_source_type_uri).toBe(
      "http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia",
    );
  });
});
