import "server-only";
import nodemailer, { type Transporter } from "nodemailer";
import { env } from "@/lib/env";

let transport: Transporter | undefined;

function transporter(): Transporter {
  const e = env();
  transport ??= nodemailer.createTransport({
    host: e.SMTP_HOST,
    port: e.SMTP_PORT,
    secure: e.SMTP_PORT === 465,
    auth: e.SMTP_USER ? { user: e.SMTP_USER, pass: e.SMTP_PASSWORD } : undefined,
  });
  return transport;
}

const esc = (s: string) =>
  s.replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);

/** Mail mit einem Knopf: Text- und HTML-Fassung, ohne externe Bilder oder Tracking. */
export function buttonMail(opts: { heading: string; intro: string; button: string; url: string; outro: string }) {
  const text = `${opts.heading}\n\n${opts.intro}\n\n${opts.url}\n\n${opts.outro}\n\n– Klatxt, KI betrieben in Deutschland`;
  const html = `<!doctype html><html lang="de"><body style="margin:0;background:#faf8f5;font-family:system-ui,-apple-system,Segoe UI,sans-serif;color:#1c1b19">
<div style="max-width:520px;margin:0 auto;padding:32px 20px">
<p style="font-weight:700;font-size:18px;margin:0 0 24px">Klatxt</p>
<h1 style="font-size:20px;margin:0 0 12px">${esc(opts.heading)}</h1>
<p style="line-height:1.55;margin:0 0 20px">${esc(opts.intro)}</p>
<p style="margin:0 0 20px"><a href="${esc(opts.url)}" style="display:inline-block;background:#1f5f4a;color:#fff;text-decoration:none;padding:12px 20px;border-radius:10px;font-weight:600">${esc(opts.button)}</a></p>
<p style="line-height:1.55;color:#6b6862;font-size:14px;margin:0 0 8px">${esc(opts.outro)}</p>
<p style="color:#6b6862;font-size:12px;word-break:break-all;margin:16px 0 0">${esc(opts.url)}</p>
</div></body></html>`;
  return { text, html };
}

export async function sendMail(to: string, subject: string, body: { text: string; html: string }) {
  await transporter().sendMail({ from: env().MAIL_FROM, to, subject, ...body });
}
