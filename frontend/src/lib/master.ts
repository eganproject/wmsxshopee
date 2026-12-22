import "server-only";
import { cache } from "react";
import { notFound } from "next/navigation";
import { ApiError, apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";

/** Data form tambah (tanpa id) atau ubah (dengan id) dari /api/master/{resource}/form; 404 → halaman tidak ditemukan. */
export const loadMasterForm = cache(async <T>(resource: string, id?: string, params: Record<string, string | string[] | undefined> = {}): Promise<T> => {
  if (id !== undefined && !/^\d+$/.test(id)) notFound();
  try {
    return await apiFetch<T>(`/master/${resource}/${id !== undefined ? `${id}/` : ""}form${toQuery(params)}`);
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) notFound();
    throw err;
  }
});

export async function loadMasterList<T>(resource: string, params: Record<string, string | string[] | undefined>): Promise<T> {
  return apiFetch<T>(`/master/${resource}${toQuery(params)}`);
}

/** Detail / form dokumen dari path API apa pun; id non-angka atau 404 → halaman tidak ditemukan. */
export const loadDoc = cache(async <T>(path: string, id?: string): Promise<T> => {
  if (id !== undefined && !/^\d+$/.test(id)) notFound();
  try {
    return await apiFetch<T>(path);
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) notFound();
    throw err;
  }
});
