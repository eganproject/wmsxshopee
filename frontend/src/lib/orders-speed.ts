import "server-only";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";

const SPEED_COOKIE = "optima_orders_speed";
const SOURCE_COOKIE = "optima_orders_source";
const SPEED_GROUPS = ["fast", "regular"];
const SOURCE_GROUPS = ["marketplace", "manual"];

/**
 * Daftar pesanan dibuka POLOS dari menu (tanpa parameter apa pun), tapi pengguna pernah memilih
 * Instan / Reguler atau Marketplace / Manual di saklar: alihkan ke kelompok yang diingat (cookie).
 * Memilih "Semua" mengosongkan cookie itu. Tautan yang sudah membawa filter (notifikasi, Cek Resi
 * Pending, pencarian tersimpan, tautan dari Blade) tidak dipersempit, supaya isinya sesuai judul tautannya.
 */
export async function redirectToRememberedSpeed(base: string, params: Record<string, string | string[] | undefined>): Promise<void> {
  if (Object.keys(params).length > 0) return;
  const jar = await cookies();
  const query = new URLSearchParams();
  const speed = jar.get(SPEED_COOKIE)?.value ?? "";
  const source = jar.get(SOURCE_COOKIE)?.value ?? "";
  if (SPEED_GROUPS.includes(speed)) query.set("speed", speed);
  if (SOURCE_GROUPS.includes(source)) query.set("platform", source);
  if (query.size === 0) return;

  redirect(`${base}?${query}`);
}
