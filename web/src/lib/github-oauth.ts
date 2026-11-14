// OAuth-Rücksprung für „GitHub verbinden“ – rein, damit testbar.
export const STATE_COOKIE = "klatxt_gh";
/** Nur eigene Pfade als Rücksprung (kein offener Redirect). */
export const safeNext = (n: string | null) => (n && /^\/(?!\/)[\w\-./?=&%#]*$/.test(n) && !n.includes("\\") && n.length <= 200 ? n : "/konto#github");
