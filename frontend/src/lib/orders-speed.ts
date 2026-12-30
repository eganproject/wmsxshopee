import "server-only";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";

const SPEED_COOKIE = "optima_orders_speed";
const GROUPS = ["fast", "regular"];

/**
 * Daftar pesanan dibuka tanpa parameter `speed`, tapi pengguna pernah memilih Instan / Ekspedisi
 * di saklar: alihkan ke kelompok yang diingat (cookie). Memilih "Semua" mengosongkan cookie.
 */
export async function redirectToRememberedSpeed(base: string, params: Record<string, string | string[] | undefined>): Promise<void> {
  if ("speed" in params) return;
  const remembered = (await cookies()).get(SPEED_COOKIE)?.value ?? "";
  if (!GROUPS.includes(remembered)) return;

  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (typeof value === "string" && value !== "") query.set(key, value);
  }
  query.set("speed", remembered);
  redirect(`${base}?${query}`);
}
