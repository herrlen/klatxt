export interface StreamUsage {
  prompt_tokens: number;
  completion_tokens: number;
}

/**
 * Reicht einen SSE-Stream unverändert durch und liest dabei mit: die
 * `usage` aus dem letzten Chunk (stream_options.include_usage) und die Länge
 * des erzeugten Textes als Ersatz, falls keine usage kommt. Inhalte werden
 * nicht gespeichert. `onDone` läuft genau einmal – am Ende, bei einem Fehler
 * oder wenn der Client abbricht.
 */
export function tapSse(
  upstream: ReadableStream<Uint8Array>,
  onDone: (usage: StreamUsage | null, completionChars: number) => void,
  /** Optional: jedes JSON-Chunk umschreiben (z. B. KI-Kennzeichnung anhängen). Ohne: Bytes unverändert. */
  annotate?: (chunk: Record<string, unknown>) => Record<string, unknown>,
): ReadableStream<Uint8Array> {
  const reader = upstream.getReader();
  const decoder = new TextDecoder();
  const encoder = new TextEncoder();
  let buffer = "";
  let usage: StreamUsage | null = null;
  let chars = 0;
  let done = false;

  const finish = () => {
    if (done) return;
    done = true;
    onDone(usage, chars);
  };

  /** Liest eine Zeile mit und gibt sie (ggf. umgeschrieben) zurück. */
  const inspect = (line: string): string => {
    if (!line.startsWith("data:")) return line;
    const data = line.slice(5).trim();
    if (!data || data === "[DONE]") return line;
    try {
      const chunk = JSON.parse(data);
      const count = (v: unknown) => (typeof v === "number" && Number.isFinite(v) && v >= 0 ? v : undefined);
      const prompt = count(chunk.usage?.prompt_tokens);
      if (prompt !== undefined) {
        usage = { prompt_tokens: prompt, completion_tokens: count(chunk.usage.completion_tokens) ?? 0 };
      }
      for (const choice of chunk.choices ?? []) {
        const d = choice?.delta;
        if (typeof d?.content === "string") chars += d.content.length;
        if (typeof d?.reasoning_content === "string") chars += d.reasoning_content.length;
      }
      if (annotate && chunk && typeof chunk === "object" && !Array.isArray(chunk)) {
        return `data: ${JSON.stringify(annotate(chunk))}`;
      }
    } catch {
      // kein JSON – unverändert durchreichen
    }
    return line;
  };

  /** Zeile ohne \r prüfen, Zeilenende wie im Original zurückgeben. */
  const process = (raw: string) => {
    const cr = raw.endsWith("\r");
    const out = inspect(cr ? raw.slice(0, -1) : raw);
    return cr ? `${out}\r` : out;
  };

  return new ReadableStream<Uint8Array>({
    async pull(controller) {
      try {
        // Weiterlesen, bis etwas auszugeben ist – sonst hängt der Stream, wenn ein Chunk
        // keine vollständige Zeile enthält (pull würde nicht erneut aufgerufen).
        for (;;) {
          const { value, done: end } = await reader.read();
          if (end) {
            buffer += decoder.decode();
            if (buffer) {
              const last = process(buffer);
              if (annotate) controller.enqueue(encoder.encode(last));
            }
            controller.close();
            finish();
            return;
          }
          buffer += decoder.decode(value, { stream: true });
          const lines = buffer.split("\n");
          buffer = lines.pop() ?? "";
          const out = lines.map(process);
          if (!annotate) {
            controller.enqueue(value);
            return;
          }
          if (out.length > 0) {
            controller.enqueue(encoder.encode(`${out.join("\n")}\n`));
            return;
          }
        }
      } catch (err) {
        controller.error(err);
        finish();
      }
    },
    async cancel(reason) {
      finish();
      await reader.cancel(reason);
    },
  });
}
