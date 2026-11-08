// Next.js ruft register() in jeder Laufzeit auf; der Start-Code mit Node-Modulen liegt deshalb
// in einer eigenen Datei, die nur in der Node-Laufzeit geladen wird.
export async function register() {
  if (process.env.NEXT_RUNTIME === "nodejs") await import("./startup.node");
}
