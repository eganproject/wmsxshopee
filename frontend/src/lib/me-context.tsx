"use client";

import { createContext, useContext, type ReactNode } from "react";
import type { Me } from "@/lib/types";

const MeContext = createContext<Me | null>(null);

/** Profil user dari /api/me untuk semua komponen client di bawah layout aplikasi. */
export function MeProvider({ me, children }: { me: Me; children: ReactNode }) {
  return <MeContext.Provider value={me}>{children}</MeContext.Provider>;
}

export function useMe(): Me {
  const me = useContext(MeContext);
  if (!me) throw new Error("useMe harus di dalam MeProvider");

  return me;
}

/** Cek hak akses di sisi klien (hanya untuk menyembunyikan tombol; penegakan tetap di server). */
export function useCan(): (permission: string) => boolean {
  const me = useMe();

  return (permission) => me.permissions.includes(permission);
}
