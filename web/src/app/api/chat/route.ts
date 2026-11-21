import { z } from "zod";
import {
  addMessage,
  createConversation,
  deleteMessage,
  getConversation,
  getMessages,
  getSettings,
  updateConversation,
} from "@/lib/conversations";
import { AI_HEADERS, aiLabel } from "@/lib/ai-label";
import { memoryContext } from "@/lib/memories";
import { chatLimiter } from "@/lib/rate-limit";
import { chatOnce, chatStream, usage, userMessage, webSearch } from "@/lib/gateway";
import { isPaidTier } from "@/lib/billing/plans";
import { CHOICES, factorOf, labelOf, resolveTask, type Choice, type Mode } from "@/lib/models";
import { after } from "next/server";
import { embedMissing, getProject, projectContext } from "@/lib/projects";
import { buildMessages, cleanTitle, HISTORY_CHARS, modePrompt, nowLine, TITLE_PROMPT } from "@/lib/prompt";
import { buildWebContext, cleanQuery, needsWebSearch, QUERY_PROMPT } from "@/lib/web-search";
import { currentUser } from "@/lib/session";
import { createSseParser, sse } from "@/lib/sse";

export const dynamic = "force-dynamic";

const MAX_TEXT = 20_000;
/** Kommt vom KI-Dienst so lange nichts mehr (auch keine Überlegungen), gilt die Antwort als hängengeblieben. */
const IDLE_MS = 120_000;
/** NUL-Zeichen nimmt Postgres in Texten nicht an (sonst 500 beim Speichern). */
const noNul = (s: string) => s.replace(/\u0000/g, "");

const body = z.object({
  conversationId: z.uuid().optional(),
  text: z.string().transform(noNul).pipe(z.string().trim().min(1).max(MAX_TEXT)).optional(),
  model: z.enum(CHOICES as [Choice, ...Choice[]]),
  regenerate: z.boolean().optional(),
  /** Vergessen-Modus: nichts wird gespeichert; der Verlauf kommt vom Browser. */
  ephemeral: z.boolean().optional(),
  history: z
    .array(z.object({ role: z.enum(["user", "assistant"]), content: z.string().max(MAX_TEXT).transform(noNul) }))
    .max(200)
    .optional(),
  /** Projekt für eine neue (oder vergessene) Unterhaltung */
  projectId: z.uuid().optional(),
  /** Websuche für diese Nachricht (über das Gateway, SearXNG in Deutschland) */
  web: z.boolean().optional(),
  /** Bereich einer neuen (oder vergessenen) Unterhaltung */
  mode: z.enum(["chat", "code"]).optional(),
  /** Gegenrede-Modus (E4); wird an der Unterhaltung gespeichert */
  gegenrede: z.boolean().optional(),
  /** Löschfrist für eine neue Unterhaltung (sonst die Standard-Frist des Kontos) */
  retentionDays: z.union([z.literal(7), z.literal(30), z.null()]).optional(),
});

const json = (status: number, code: string, message: string) =>
  Response.json({ error: { code, message } }, { status });

/**
 * POST /api/chat → SSE: meta, delta*, done | error, title?
 * Frage speichern, Modell wählen, Antwort vom Gateway streamen, Antwort speichern (auch
 * abgebrochen als „stopped“), beim ersten Austausch einen Titel erzeugen.
 */
export async function POST(req: Request) {
  const user = await currentUser();
  if (!user) return json(401, "unauthorized", "Bitte melde dich an.");

  if (!chatLimiter.take(user.id)) {
    return json(429, "rate_limited", "Du schreibst gerade sehr schnell. Bitte warte einen Moment.");
  }

  let input: z.output<typeof body>;
  try {
    input = body.parse(await req.json());
  } catch {
    return json(400, "invalid_request", "Die Anfrage ist ungültig.");
  }

  // Tarif vorab prüfen: Bei einer Sperre wird nichts gespeichert, die Frage bleibt im Eingabefeld.
  // Das Gateway bleibt die letzte Instanz; diese Prüfung spart nur leere Unterhaltungen.
  let allowed: string[] = ["fast"];
  let tier: string | null = null;
  try {
    const u = await usage(user.id);
    allowed = u.tasks ?? allowed;
    tier = u.tier;
    if (u.remaining !== null && u.remaining <= 0) {
      const when = u.period === "day" ? "für heute" : "für diesen Monat";
      return json(429, "quota_exhausted", `Dein Kontingent ${when} ist aufgebraucht.`);
    }
  } catch {
    // ohne Auskunft: „Schnell“ geht in jedem Tarif; das Gateway entscheidet
  }
  if (input.model !== "auto" && !allowed.includes(input.model)) {
    return json(403, "task_not_in_tier", `${labelOf(input.model)} ist in deinem Tarif nicht enthalten. Ab Klatxt Pro kannst du alle Modelle nutzen – oder wähle „Klatxt wählt“.`);
  }

  // Vergessen-Modus: keine Unterhaltung, keine Nachrichten, kein Titel in der Datenbank.
  const ephemeral = input.ephemeral === true;
  let conv: Awaited<ReturnType<typeof getConversation>> = null;
  let replacedId: string | null = null;
  let history: { id: string; role: "user" | "assistant"; content: string }[];
  if (ephemeral) {
    history = (input.history ?? []).map((m, i) => ({ id: `e${i}`, ...m }));
    if (input.regenerate) {
      if (history.at(-1)?.role === "assistant") history.pop();
      if (history.at(-1)?.role !== "user") return json(400, "nothing_to_regenerate", "Es gibt nichts neu zu erzeugen.");
    } else {
      if (!input.text) return json(400, "invalid_request", "Bitte gib eine Nachricht ein.");
      history.push({ id: "e-question", role: "user", content: input.text });
    }
  } else {
    if (!input.conversationId && input.projectId && !(await getProject(user.id, input.projectId))) {
      return json(404, "not_found", "Dieses Projekt gibt es nicht.");
    }
    conv = input.conversationId
      ? await getConversation(user.id, input.conversationId)
      : await createConversation(
          user.id,
          input.model,
          input.retentionDays !== undefined ? input.retentionDays : (await getSettings(user.id)).defaultRetentionDays,
          input.projectId ?? null,
          input.mode ?? "chat",
        );
    if (!conv) return json(404, "not_found", "Diese Unterhaltung gibt es nicht.");
    if (conv.model !== input.model) await updateConversation(conv.id, { model: input.model });
    if (input.gegenrede !== undefined && conv.gegenrede !== input.gegenrede) await updateConversation(conv.id, { gegenrede: input.gegenrede });

    history = await getMessages(conv.id);
    if (input.regenerate) {
      const last = history.at(-1);
      if (last?.role === "assistant") {
        // Die alte Antwort wird erst gelöscht, wenn die neue gespeichert ist – scheitert das
        // Erzeugen (Dienst weg, Kontingent leer, Abbruch vor dem ersten Wort), bleibt sie erhalten.
        replacedId = last.id;
        history.pop();
      }
      if (history.at(-1)?.role !== "user") return json(400, "nothing_to_regenerate", "Es gibt nichts neu zu erzeugen.");
    } else {
      if (!input.text) return json(400, "invalid_request", "Bitte gib eine Nachricht ein.");
      history.push(await addMessage({ conversationId: conv.id, role: "user", content: input.text }));
    }
  }
  const question = history.at(-1)!;

  const mode: Mode = conv ? conv.mode : (input.mode ?? "chat");
  const gegenrede = input.gegenrede ?? conv?.gegenrede ?? false;
  const task = resolveTask(input.model, question.content, history.length, allowed, mode);
  // Projektanweisungen und -dateien (nur eigene Projekte; projectContext prüft den Besitz)
  const projectId = conv ? conv.projectId : (input.projectId ?? null);
  // Dateisuche (ab Pro): große Projekte nach den letzten beiden Fragen durchsuchen
  const searchText =
    isPaidTier(tier)
      ? history
          .filter((m) => m.role === "user")
          .slice(-2)
          .map((m) => m.content)
          .join("\n")
          .slice(-2_000)
      : null;
  const ctx = projectId ? await projectContext(user.id, projectId, mode, searchText) : null;
  if (ephemeral && input.projectId && !ctx) return json(404, "not_found", "Dieses Projekt gibt es nicht.");
  // Bedeutungssuche: noch nicht eingebettete Abschnitte (z. B. ältere Uploads) im Hintergrund nachholen
  if (ctx?.searched && projectId) after(() => embedMissing(user.id, projectId).catch(() => undefined));
  // Gedächtnis nur, wenn eingeschaltet – im Vergessen-Modus nie (Entscheidung Len, 08.11.2026)
  const mem = ephemeral ? null : await memoryContext(user.id);
  const build = (web = "") =>
    buildMessages(
      history.map((m) => ({ role: m.role, content: m.content })),
      HISTORY_CHARS,
      [nowLine(), web, mem?.text ?? "", modePrompt(mode, gegenrede), ctx?.text ?? ""].filter(Boolean).join("\n\n") ||
        undefined,
    );
  let messages = build();

  const upstream = new AbortController();
  req.signal.addEventListener("abort", () => upstream.abort(), { once: true });
  const encoder = new TextEncoder();
  // Solange es keinen Titel gibt – auch wenn die erste Antwort gescheitert war.
  const needsTitle = conv !== null && !conv.title;

  const stream = new ReadableStream<Uint8Array>({
    async start(controller) {
      let open = true;
      const send = (event: string, data: unknown) => {
        if (!open) return;
        try {
          controller.enqueue(encoder.encode(sse(event, data)));
        } catch {
          open = false;
        }
      };

      send("meta", {
        conversationId: conv?.id ?? null,
        task,
        questionId: ephemeral ? null : question.id,
        ephemeral,
        // Dateisuche: welche Abschnitte mitgegangen sind (Transparenz)
        ...(ctx?.searched ? { quellen: ctx.sources ?? [] } : {}),
      });

      // Websuche: Suchanfrage bilden, Treffer holen und als Material vor die Frage stellen
      // Mit Schalter „Web“ immer, sonst automatisch bei Fragen nach aktuellen Daten
      if (input.web || needsWebSearch(question.content)) {
        send("status", { text: "Sucht im Web …" });
        let query = cleanQuery(question.content) ?? question.content.slice(0, 300);
        const earlier = history.filter((m) => m.role === "user").length > 1;
        if (earlier) {
          try {
            const transcript = history
              .slice(-6)
              .map((m) => `${m.role === "user" ? "Person" : "Klatxt"}: ${m.content.slice(0, 600)}`)
              .join("\n");
            query =
              cleanQuery(
                await chatOnce({
                  tenant: user.id,
                  task: "classify",
                  messages: [
                    { role: "system", content: QUERY_PROMPT },
                    { role: "user", content: transcript },
                  ],
                }),
              ) ?? query;
          } catch {
            // dann eben die Frage selbst
          }
        }
        try {
          const results = await webSearch({ tenant: user.id, query, fetch: 3 });
          send("web", { query, quellen: results.map((r) => ({ titel: r.title, url: r.url })) });
          messages = build(buildWebContext(query, results));
        } catch {
          send("web", { query, quellen: [], fehler: "Die Websuche ist gerade nicht erreichbar – Klatxt antwortet ohne." });
          messages = build("## Websuche\nDie Websuche war gerade nicht erreichbar. Sag das kurz und antworte aus deinem Wissen mit dem Hinweis, dass es veraltet sein kann.");
        }
      }

      let text = "";
      let thinking = false;
      let tokens: { prompt: number; completion: number } | null = null;
      let status: "done" | "stopped" | "error" = "done";
      let idle = false;
      let upstreamError = false;
      let watchdog: ReturnType<typeof setTimeout> | undefined;
      const alive = () => {
        clearTimeout(watchdog);
        watchdog = setTimeout(() => {
          idle = true;
          upstream.abort();
        }, IDLE_MS);
      };
      try {
        alive();
        const body = await chatStream({ tenant: user.id, task, messages, signal: upstream.signal });
        const decoder = new TextDecoder();
        const parser = createSseParser((_event, data) => {
          if (data === "[DONE]") return;
          try {
            const chunk = JSON.parse(data) as {
              choices?: { delta?: { content?: string; reasoning_content?: string; reasoning?: string } }[];
              usage?: { prompt_tokens?: number; completion_tokens?: number };
              error?: unknown;
            };
            // Fehler mitten im Stream (der KI-Dienst meldet ihn als Datenzeile, nicht als Statuscode)
            if (chunk.error) upstreamError = true;
            const d = chunk.choices?.[0]?.delta;
            // Denkende Modelle (Qwen, gpt-oss) liefern erst Überlegungen – die zeigen wir nicht,
            // melden aber einmal, dass das Modell nachdenkt, statt still zu warten.
            if (!thinking && !text && (d?.reasoning_content || d?.reasoning)) {
              thinking = true;
              send("thinking", {});
            }
            // Leerzeilen am Anfang der Antwort weglassen
            const delta = text ? d?.content : d?.content?.trimStart();
            if (delta) {
              text += delta;
              send("delta", { text: delta });
            }
            if (chunk.usage?.prompt_tokens !== undefined) {
              tokens = { prompt: chunk.usage.prompt_tokens, completion: chunk.usage.completion_tokens ?? 0 };
            }
          } catch {
            // kein JSON – überspringen
          }
        });
        const reader = body.getReader();
        for (;;) {
          const { value, done } = await reader.read();
          if (done) break;
          alive();
          parser.push(decoder.decode(value, { stream: true }));
        }
        parser.end();
        // Ein Stream, der ohne ein Wort endet oder einen Fehler meldet, ist keine fertige Antwort.
        if (upstreamError || !text.trim()) {
          status = "error";
          send("error", {
            code: "empty_answer",
            message: text.trim()
              ? "Die Antwort wurde vom KI-Dienst abgebrochen. Du kannst sie neu erzeugen."
              : "Der KI-Dienst hat keine Antwort geliefert. Bitte versuch es noch einmal.",
          });
        }
      } catch (err) {
        if (idle) {
          status = "error";
          send("error", { code: "timeout", message: "Der KI-Dienst antwortet gerade nicht. Bitte versuch es noch einmal." });
        } else if (upstream.signal.aborted) {
          status = "stopped";
        } else {
          status = "error";
          send("error", userMessage(err));
        }
      } finally {
        clearTimeout(watchdog);
      }

      const t = tokens as { prompt: number; completion: number } | null;
      const credits = t ? Math.round((t.prompt + t.completion) * factorOf(task)) : null;
      let answerId: string | null = null;
      if (ephemeral && text.trim()) {
        answerId = `e-${Date.now()}`;
      } else if (conv && text.trim()) {
        const saved = await addMessage({
          conversationId: conv.id,
          role: "assistant",
          content: text,
          task,
          credits,
          status: status === "error" ? "stopped" : status,
        });
        answerId = saved.id;
        if (replacedId) await deleteMessage(replacedId);
      }
      send("done", { messageId: answerId, credits, task, status, ...(text.trim() ? { kennzeichnung: aiLabel(task) } : {}) });

      if (conv && needsTitle && status === "done" && open) {
        try {
          const raw = await chatOnce({
            tenant: user.id,
            task: "classify",
            messages: [
              { role: "system", content: TITLE_PROMPT },
              { role: "user", content: `Frage: ${question.content.slice(0, 1000)}\n\nAntwort: ${text.slice(0, 1000)}` },
            ],
          });
          const title = cleanTitle(raw);
          if (title) {
            await updateConversation(conv.id, { title });
            send("title", { title });
          }
        } catch {
          // kein Titel – kein Problem
        }
      }
      if (open) controller.close();
    },
    cancel() {
      upstream.abort();
    },
  });

  return new Response(stream, {
    headers: {
      ...AI_HEADERS,
      "content-type": "text/event-stream; charset=utf-8",
      "cache-control": "no-cache, no-transform",
      "x-accel-buffering": "no",
    },
  });
}
