import { GithubError, listRepos, userToken } from "@/lib/github";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

export async function GET() {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const token = await userToken(user.id);
  if (!token) return Response.json({ connected: false, repos: [] });
  try {
    return Response.json({ connected: true, repos: await listRepos(token) });
  } catch (err) {
    if (err instanceof GithubError) return Response.json({ error: { code: err.code, message: err.message } }, { status: err.status });
    throw err;
  }
}
