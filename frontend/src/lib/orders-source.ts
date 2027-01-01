import "server-only";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";

const SOURCE_COOKIE = "optima_orders_source";
const SOURCE_GROUPS = ["marketplace", "manual"];

/**
 * Daftar pesanan dibuka POLOS dari menu (tanpa parameter apa pun), tapi pengguna pernah memilih
 * Marketplace / Manual di saklar Sumber: alihkan ke kelompok yang diingat (cookie). Memilih "Semua"
 * mengosongkan cookie. Tautan yang sudah membawa filter (notifikasi, Cek Resi Pending, pencarian
 * tersimpan, tautan dari Blade) tidak dipersempit, supaya isinya sesuai judul tautannya.
 */
export async function redirectToRememberedSource(base: string, params: Record<string, string | string[] | undefined>): Promise<void> {
  if (Object.keys(params).length > 0) return;
  const source = (await cookies()).get(SOURCE_COOKIE)?.value ?? "";
  if (!SOURCE_GROUPS.includes(source)) return;

  redirect(`${base}?platform=${source}`);
}
