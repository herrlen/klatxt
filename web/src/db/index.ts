import "server-only";
import { drizzle } from "drizzle-orm/postgres-js";
import postgres from "postgres";
import { env } from "@/lib/env";
import { schema } from "./schema";

function create() {
  return drizzle(postgres(env().DATABASE_URL, { max: 10, onnotice: () => {} }), {
    schema,
    casing: "camelCase",
  });
}

let instance: ReturnType<typeof create> | undefined;

export function db() {
  instance ??= create();
  return instance;
}
