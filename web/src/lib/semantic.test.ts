import { describe, expect, it } from "vitest";
import { dot, EMBED_DIM, fuse, normalize, packVector, queryText, topBySimilarity, unpackVector } from "./semantic";

describe("Bedeutungssuche – Rechenteil", () => {
  it("packt Vektoren normalisiert und verlustfrei (float32)", () => {
    const v = Array.from({ length: EMBED_DIM }, (_, i) => Math.sin(i));
    const b = packVector(v);
    expect(b.byteLength).toBe(EMBED_DIM * 4);
    const back = unpackVector(b);
    expect(back).toHaveLength(EMBED_DIM);
    expect(dot(back, back)).toBeCloseTo(1, 5);
    expect(dot(back, normalize(v))).toBeCloseTo(1, 5);
  });

  it("liest auch Bytes mit ungerader Startposition (Buffer aus der Datenbank)", () => {
    const b = packVector([3, 4]);
    const shifted = Buffer.concat([Buffer.from([0]), b]).subarray(1);
    expect(Array.from(unpackVector(shifted))).toEqual([expect.closeTo(0.6, 5), expect.closeTo(0.8, 5)]);
  });

  it("sortiert nach Ähnlichkeit und lässt Unähnliches weg", () => {
    const q = normalize([1, 0]);
    const items = [
      { id: "quer", vec: normalize([0, 1]) },
      { id: "nah", vec: normalize([1, 0.1]) },
      { id: "mittel", vec: normalize([1, 1]) },
    ];
    expect(topBySimilarity(q, items).map((i) => i.id)).toEqual(["nah", "mittel"]);
  });

  it("führt Ranglisten zusammen: in beiden Listen oben gewinnt", () => {
    expect(fuse([["a", "b", "c"], ["b", "d"]])).toEqual(["b", "a", "d", "c"]);
    expect(fuse([[], ["x"]])).toEqual(["x"]);
  });

  it("stellt Suchanfragen die Aufgabe voran, gekürzt", () => {
    const t = queryText("x".repeat(5000));
    expect(t.startsWith("Instruct: ")).toBe(true);
    expect(t.length).toBeLessThan(2_200);
  });
});
