import "server-only";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";

const SPEED_COOKIE = "optima_orders_speed";
const GROUPS = ["fast", "regular"];

/**
 * Daftar pesanan dibuka POLOS dari menu (tanpa parameter apa pun), tapi pengguna pernah memilih
 * Instan / Ekspedisi di saklar: alihkan ke kelompok yang diingat (cookie). Memilih "Semua"
 * mengosongkan cookie. Tautan yang sudah membawa filter (notifikasi, Cek Resi Pending, pencarian
 * tersimpan, tautan dari Blade) tidak dipersempit, supaya isinya sesuai judul tautannya.
 */
export async function redirectToRememberedSpeed(base: string, params: Record<string, string | string[] | undefined>): Promise<void> {
  if (Object.keys(params).length > 0) return;
  const remembered = (await cookies()).get(SPEED_COOKIE)?.value ?? "";
  if (!GROUPS.includes(remembered)) return;

  redirect(`${base}?speed=${remembered}`);
}
