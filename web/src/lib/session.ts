import "server-only";
import { headers } from "next/headers";
import { redirect } from "next/navigation";
import { auth } from "@/lib/auth";

export async function currentUser() {
  const s = await auth().api.getSession({ headers: await headers() });
  return s?.user ?? null;
}

/** Für Seiten: ohne Anmeldung zum Login. */
export async function requireUser() {
  const user = await currentUser();
  if (!user) redirect("/login");
  return user;
}
