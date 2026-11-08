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
): ReadableStream<Uint8Array> {
  const reader = upstream.getReader();
  const decoder = new TextDecoder();
  let buffer = "";
  let usage: StreamUsage | null = null;
  let chars = 0;
  let done = false;

  const finish = () => {
    if (done) return;
    done = true;
    onDone(usage, chars);
  };

  const inspect = (line: string) => {
    if (!line.startsWith("data:")) return;
    const data = line.slice(5).trim();
    if (!data || data === "[DONE]") return;
    try {
      const chunk = JSON.parse(data);
      if (chunk.usage && typeof chunk.usage.prompt_tokens === "number") {
        usage = { prompt_tokens: chunk.usage.prompt_tokens, completion_tokens: chunk.usage.completion_tokens ?? 0 };
      }
      for (const choice of chunk.choices ?? []) {
        const d = choice?.delta;
        if (typeof d?.content === "string") chars += d.content.length;
        if (typeof d?.reasoning_content === "string") chars += d.reasoning_content.length;
      }
    } catch {
      // kein JSON – unverändert durchreichen
    }
  };

  return new ReadableStream<Uint8Array>({
    async pull(controller) {
      try {
        const { value, done: end } = await reader.read();
        if (end) {
          if (buffer) inspect(buffer);
          controller.close();
          finish();
          return;
        }
        buffer += decoder.decode(value, { stream: true });
        const lines = buffer.split("\n");
        buffer = lines.pop() ?? "";
        for (const line of lines) inspect(line.replace(/\r$/, ""));
        controller.enqueue(value);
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
