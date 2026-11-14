import { createServer } from "node:http";
import type { AddressInfo } from "node:net";
import { describe, expect, it } from "vitest";
import { createSearch, fetchPageText, htmlToText, isPublicIp, parseSearx } from "../src/search.js";
import { setup, TOKENS } from "./helpers.js";

describe("isPublicIp", () => {
  it("lässt öffentliche Adressen zu", () => {
    for (const ip of ["8.8.8.8", "93.184.216.34", "2a00:1450:4001:82a::200e"]) expect(isPublicIp(ip)).toBe(true);
  });
  it("sperrt interne und besondere Adressen", () => {
    for (const ip of ["127.0.0.1", "10.1.2.3", "172.20.0.5", "192.168.1.1", "169.254.169.254", "100.64.0.1", "0.0.0.0", "::1", "fd00::1", "fe80::1", "::ffff:10.0.0.1", "kein-ip"]) {
      expect(isPublicIp(ip)).toBe(false);
    }
  });
});

describe("htmlToText", () => {
  it("nimmt Text ohne Skripte, Stile und Navigation", () => {
    const html = `<html><head><title>T</title><style>.x{}</style></head><body><nav>Menü</nav><script>alert(1)</script>
      <p>Erster &amp; Absatz.</p><ul><li>Punkt</li></ul><footer>Fuß</footer></body></html>`;
    const t = htmlToText(html);
    expect(t).toContain("Erster & Absatz.");
    expect(t).toContain("- Punkt");
    for (const bad of ["alert", "Menü", "Fuß", ".x{}"]) expect(t).not.toContain(bad);
  });
  it("kürzt auf die Höchstlänge", () => {
    expect(htmlToText(`<p>${"a".repeat(100)}</p>`, 10)).toBe("aaaaaaaaaa …");
  });
});

describe("parseSearx", () => {
  it("liefert höchstens sechs eindeutige http(s)-Treffer", () => {
    const results = [
      { title: "A &amp; B", url: "https://a.de/", content: "Text  mit\\nUmbruch" },
      { title: "A doppelt", url: "https://a.de/" },
      { title: "FTP", url: "ftp://x.de" },
      ...Array.from({ length: 10 }, (_, i) => ({ title: `T${i}`, url: `https://t${i}.de` })),
    ];
    const out = parseSearx({ results });
    expect(out).toHaveLength(6);
    expect(out[0]).toEqual({ title: "A & B", url: "https://a.de/", snippet: "Text mit\\nUmbruch" });
    expect(out.map((r) => r.url)).not.toContain("ftp://x.de");
  });
});

describe("fetchPageText", () => {
  it("holt keine Seiten aus dem internen Netz", async () => {
    const server = createServer((_q, r) => r.end("<p>" + "geheim ".repeat(100) + "</p>"));
    await new Promise<void>((ok) => server.listen(0, "127.0.0.1", ok));
    const { port } = server.address() as AddressInfo;
    try {
      expect(await fetchPageText(`http://127.0.0.1:${port}/`)).toBeNull();
      expect(await fetchPageText(`http://localhost:${port}/`)).toBeNull();
      expect(await fetchPageText("file:///etc/passwd")).toBeNull();
      expect(await fetchPageText("http://user:pw@example.com/")).toBeNull();
    } finally {
      server.close();
    }
  });
});

describe("createSearch", () => {
  it("fragt SearXNG im JSON-Format und hängt den Seitentext an", async () => {
    let asked = "";
    const server = createServer((q, r) => {
      asked = q.url ?? "";
      r.setHeader("content-type", "application/json");
      r.end(JSON.stringify({ results: [{ title: "Eins", url: "https://eins.de", content: "s1" }, { title: "Zwei", url: "https://zwei.de", content: "s2" }] }));
    });
    await new Promise<void>((ok) => server.listen(0, "127.0.0.1", ok));
    const { port } = server.address() as AddressInfo;
    try {
      const search = createSearch(`http://127.0.0.1:${port}/`, async (url) => (url === "https://eins.de" ? "Volltext" : null));
      const r = await search("wetter hamburg", { fetch: 1, language: "de-DE" });
      expect(asked).toContain("format=json");
      expect(asked).toContain("q=wetter+hamburg");
      expect(r[0]).toMatchObject({ title: "Eins", content: "Volltext" });
      expect(r[1]!.content).toBeUndefined();
    } finally {
      server.close();
    }
  });
});

describe("POST /v1/search", () => {
  const body = { app: "klatxt", tenant_id: "u1", query: "Bundesliga Tabelle", fetch: 2 };

  it("liefert Treffer der Suche", async () => {
    const calls: unknown[] = [];
    const { post } = setup({
      search: async (q, o) => {
        calls.push([q, o]);
        return [{ title: "T", url: "https://x.de", snippet: "s", content: "c" }];
      },
    });
    const res = await post("/v1/search", body, TOKENS.klatxt);
    expect(res.status).toBe(200);
    expect(await res.json()).toEqual({ results: [{ title: "T", url: "https://x.de", snippet: "s", content: "c" }] });
    expect(calls).toEqual([["Bundesliga Tabelle", { fetch: 2, language: "de-DE" }]]);
  });

  it("meldet 503, wenn die Suche nicht eingerichtet ist", async () => {
    const { post } = setup();
    expect((await post("/v1/search", body, TOKENS.klatxt)).status).toBe(503);
  });

  it("prüft App-Token und Begrenzung", async () => {
    const { post } = setup({ search: async () => [] });
    expect((await post("/v1/search", body, TOKENS.wawisys)).status).toBe(403);
    for (let i = 0; i < 20; i++) expect((await post("/v1/search", body, TOKENS.klatxt)).status).toBe(200);
    expect((await post("/v1/search", body, TOKENS.klatxt)).status).toBe(429);
  });

  it("meldet 502, wenn SearXNG ausfällt", async () => {
    const { post } = setup({
      search: async () => {
        throw new Error("down");
      },
    });
    expect((await post("/v1/search", body, TOKENS.klatxt)).status).toBe(502);
  });
});
