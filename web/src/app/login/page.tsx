import { redirect } from "next/navigation";
import { Logo } from "@/components/Logo";
import { currentUser } from "@/lib/session";
import { LoginForm } from "./LoginForm";

export const dynamic = "force-dynamic";

export default async function LoginPage() {
  if (await currentUser()) redirect("/");
  return (
    <main className="flex min-h-full flex-col items-center justify-center px-4 py-12">
      <div className="w-full max-w-sm">
        <div className="mb-8 flex flex-col items-center gap-3 text-center">
          <Logo className="size-12" />
          <h1 className="text-2xl font-semibold">Willkommen bei Klatxt</h1>
          <p className="text-sm text-muted">Die KI aus Deutschland – melde dich an, um weiterzuschreiben.</p>
        </div>
        <LoginForm />
        <p className="mt-8 text-center text-xs text-muted">
          Klatxt ist derzeit eine geschlossene Testphase. Zugang auf Einladung.
        </p>
      </div>
    </main>
  );
}
