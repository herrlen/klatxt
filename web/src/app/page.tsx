import { ChatApp } from "@/components/ChatApp";
import { loadShell } from "@/lib/shell";

export const dynamic = "force-dynamic";

export default async function Home() {
  const shell = await loadShell();
  return <ChatApp key="new" {...shell} conversation={null} messages={[]} />;
}
