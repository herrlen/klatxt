import "server-only";
import { headers } from "next/headers";
import { redirect } from "next/navigation";
import { auth } from "@/lib/auth";

export async function currentUser() {
  const s = await auth().api.getSession({ headers: await headers() });
  // Beim Sperren werden die Sitzungen gelöscht; das hier fängt eine Anfrage ab, die gerade noch lief.
  if (!s?.user || (s.user as { bannedAt?: Date | null }).bannedAt) return null;
  return s.user;
}

/** Für Seiten: ohne Anmeldung zum Login. */
export async function requireUser() {
  const user = await currentUser();
  if (!user) redirect("/login");
  return user;
}
