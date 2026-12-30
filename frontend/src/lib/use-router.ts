"use client";

import { useRouter as useNextRouter } from "next/navigation";
import { useEffect, useMemo, useTransition } from "react";
import { progress } from "@/lib/progress";

type AppRouter = ReturnType<typeof useNextRouter>;

/**
 * Pengganti useRouter dari next/navigation: push/replace/refresh/back/forward dijalankan dalam
 * transisi React sehingga loading bar di atas halaman tampil sampai data halaman baru siap.
 * Tanda tangan sama persis, cukup ganti sumber import.
 */
export function useRouter(): AppRouter {
  const router = useNextRouter();
  const [pending, startTransition] = useTransition();

  useEffect(() => {
    if (!pending) return;
    progress.start();
    return () => progress.done();
  }, [pending]);

  return useMemo<AppRouter>(
    () => ({
      ...router,
      push: (href, options) => startTransition(() => router.push(href, options)),
      replace: (href, options) => startTransition(() => router.replace(href, options)),
      refresh: () => startTransition(() => router.refresh()),
      back: () => startTransition(() => router.back()),
      forward: () => startTransition(() => router.forward()),
    }),
    [router, startTransition],
  );
}
