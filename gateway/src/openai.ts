/**
 * Antworten im OpenAI-Format, die das Gateway selbst erzeugt – für Sperren
 * (Tarif, Kontingent), die eine Chat-Oberfläche wie LibreChat als normale
 * Nachricht anzeigen soll. Es wird nichts an mittwald geschickt und nichts gebucht.
 */
export function blockedCompletion(model: string, text: string, stream: boolean, reason: string): Response {
  const id = `chatcmpl-gateway-${Date.now()}`;
  const created = Math.floor(Date.now() / 1000);
  const usage = { prompt_tokens: 0, completion_tokens: 0, total_tokens: 0 };
  // Vom Gateway selbst geschriebener Hinweis (Tarif/Kontingent), nicht von einem Modell erzeugt
  const headers = { "x-gateway-blocked": reason, "x-ai-generated": "false" };

  if (!stream) {
    return Response.json(
      {
        id,
        object: "chat.completion",
        created,
        model,
        choices: [{ index: 0, message: { role: "assistant", content: text }, finish_reason: "stop" }],
        usage,
      },
      { headers },
    );
  }
  const chunk = (delta: object, finish: string | null) =>
    `data: ${JSON.stringify({ id, object: "chat.completion.chunk", created, model, choices: [{ index: 0, delta, finish_reason: finish }] })}\n\n`;
  const body = [
    chunk({ role: "assistant", content: text }, null),
    chunk({}, "stop"),
    `data: ${JSON.stringify({ id, object: "chat.completion.chunk", created, model, choices: [], usage })}\n\n`,
    "data: [DONE]\n\n",
  ].join("");
  return new Response(body, {
    headers: { ...headers, "content-type": "text/event-stream; charset=utf-8", "cache-control": "no-cache" },
  });
}
