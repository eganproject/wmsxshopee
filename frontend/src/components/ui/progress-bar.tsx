"use client";

import { Suspense, useCallback, useEffect, useRef, useState } from "react";
import { usePathname, useSearchParams } from "next/navigation";
import clsx from "clsx";
import { progress } from "@/lib/progress";

/** Tunda tampil supaya aksi yang selesai seketika (halaman sudah di-prefetch) tidak berkedip. */
const SHOW_DELAY_MS = 120;
/** Batas aman navigasi lewat klik tautan yang ternyata tidak mengubah URL. */
const CLICK_TIMEOUT_MS = 20_000;

/**
 * Loading bar tipis di tepi atas layar (di atas navbar & sidebar). Tampil selama ada aksi yang
 * sedang diproses: klik tautan, router.push/refresh (lewat @/lib/use-router), request clientApi,
 * dan pindah ke halaman Blade (full load). Merambat pelan ke ~90% lalu melesat ke 100% saat selesai.
 */
export function ProgressBar() {
  return (
    <Suspense fallback={null}>
      <NavigationWatcher />
      <Bar />
    </Suspense>
  );
}

function Bar() {
  const [visible, setVisible] = useState(false);
  const [width, setWidth] = useState(0);
  const timers = useRef<{ show?: ReturnType<typeof setTimeout>; hide?: ReturnType<typeof setTimeout>; trickle?: ReturnType<typeof setInterval> }>({});

  useEffect(() => {
    const t = timers.current;
    const clear = () => {
      clearTimeout(t.show);
      clearTimeout(t.hide);
      clearInterval(t.trickle);
    };

    const unsubscribe = progress.subscribe((active) => {
      clear();
      if (active) {
        t.show = setTimeout(() => {
          setVisible(true);
          setWidth(12);
          t.trickle = setInterval(() => {
            // Mendekati 90% makin pelan, tidak pernah penuh sebelum selesai.
            setWidth((w) => (w >= 90 ? w : w + Math.max(0.5, (90 - w) / 12)));
          }, 200);
        }, SHOW_DELAY_MS);
      } else {
        setVisible((shown) => {
          if (!shown) return false;
          setWidth(100);
          t.hide = setTimeout(() => {
            setVisible(false);
            setWidth(0);
          }, 350);
          return true;
        });
      }
    });

    return () => {
      unsubscribe();
      clear();
    };
  }, []);

  return (
    <div
      role="progressbar"
      aria-label="Memproses"
      aria-hidden={!visible}
      aria-valuemin={0}
      aria-valuemax={100}
      aria-valuenow={visible ? Math.round(width) : undefined}
      className={clsx("pointer-events-none fixed inset-x-0 top-0 z-[80] h-[3px] transition-opacity duration-300", visible ? "opacity-100" : "opacity-0")}
    >
      <div
        className="h-full bg-brand-500 shadow-[0_0_8px_var(--color-brand-500)] transition-[width] duration-200 ease-out dark:bg-brand-400 dark:shadow-[0_0_8px_var(--color-brand-400)]"
        style={{ width: `${width}%` }}
      />
    </div>
  );
}

/** URL yang sama dengan yang sedang dibuka (tanpa hash)? */
function isCurrentUrl(url: URL): boolean {
  return url.origin === location.origin && url.pathname === location.pathname && url.search === location.search;
}

/**
 * Mulai bar saat tautan same-origin diklik (sebelum <Link> Next memprosesnya) dan selesaikan saat
 * pathname/query berubah. Pindah ke halaman Blade memicu beforeunload: bar tetap tampil sampai halaman
 * baru dimuat. Halaman yang dipulihkan dari bfcache mereset bar.
 */
function NavigationWatcher() {
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const pendingClick = useRef<ReturnType<typeof setTimeout> | null>(null);

  const finish = useCallback(() => {
    if (pendingClick.current === null) return;
    clearTimeout(pendingClick.current);
    pendingClick.current = null;
    progress.done();
  }, []);

  // Navigasi selesai: URL halaman sudah berganti.
  useEffect(() => {
    finish();
  }, [finish, pathname, searchParams]);

  useEffect(() => {
    const onClick = (event: MouseEvent) => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const anchor = (event.target as Element | null)?.closest?.("a[href]");
      if (!(anchor instanceof HTMLAnchorElement)) return;
      if (anchor.target && anchor.target !== "_self") return;
      if (anchor.hasAttribute("download") || anchor.getAttribute("href")?.startsWith("#")) return;
      let url: URL;
      try {
        url = new URL(anchor.href, location.href);
      } catch {
        return;
      }
      if (!/^https?:$/.test(url.protocol) || url.origin !== location.origin || isCurrentUrl(url)) return;

      if (pendingClick.current !== null) clearTimeout(pendingClick.current);
      else progress.start();
      pendingClick.current = setTimeout(finish, CLICK_TIMEOUT_MS);
    };
    const onBeforeUnload = () => progress.start();
    const onPageShow = (event: PageTransitionEvent) => {
      if (event.persisted) {
        pendingClick.current = null;
        progress.reset();
      }
    };

    document.addEventListener("click", onClick, true);
    window.addEventListener("beforeunload", onBeforeUnload);
    window.addEventListener("pageshow", onPageShow);

    return () => {
      document.removeEventListener("click", onClick, true);
      window.removeEventListener("beforeunload", onBeforeUnload);
      window.removeEventListener("pageshow", onPageShow);
    };
  }, [finish]);

  return null;
}

/**
 * Dipasang di tiap loading.tsx: selama kerangka pemuat (skeleton) tampil, URL sudah berganti tetapi
 * data halaman masih diambil, jadi bar tetap berjalan sampai halaman sesungguhnya menggantikannya.
 */
export function LoadingSignal() {
  useEffect(() => {
    progress.start();
    return () => progress.done();
  }, []);

  return null;
}
