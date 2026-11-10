import "server-only";
import { eq } from "drizzle-orm";
import { db } from "@/db";
import { billingProfile } from "@/db/schema";
import type { BillingProfile } from "./profile-rules";

export async function getBillingProfile(userId: string): Promise<BillingProfile | null> {
  const [p] = await db().select().from(billingProfile).where(eq(billingProfile.userId, userId)).limit(1);
  if (!p) return null;
  return { company: p.company, street: p.street, postalCode: p.postalCode, city: p.city, country: "DE", vatId: p.vatId };
}

export async function saveBillingProfile(userId: string, p: BillingProfile) {
  const values = { ...p, updatedAt: new Date() };
  await db()
    .insert(billingProfile)
    .values({ userId, ...values })
    .onConflictDoUpdate({ target: billingProfile.userId, set: values });
}

export async function deleteBillingProfile(userId: string) {
  await db().delete(billingProfile).where(eq(billingProfile.userId, userId));
}
