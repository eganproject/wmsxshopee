"use client";

import { useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import clsx from "clsx";
import {
  ArrowRightStartOnRectangleIcon,
  Bars3Icon,
  ChevronDoubleLeftIcon,
  ChevronDoubleRightIcon,
  ChevronDownIcon,
  ChevronRightIcon,
  Cog6ToothIcon,
  ComputerDesktopIcon,
  MoonIcon,
  SunIcon,
  UserCircleIcon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import type { Me, NavEntry } from "@/lib/types";
import { Icon } from "@/components/icon";
import { Avatar } from "@/components/avatar";
import { NotificationBell } from "@/components/notifications/bell";
import { AppLink } from "@/components/ui/app-link";
import { AppLogo } from "@/components/ui/app-logo";
import { logout } from "@/lib/session";
import { useStored } from "@/lib/use-stored";

type Theme = "light" | "dark" | "system";
const themeLabels: Record<Theme, string> = { light: "Tema terang", dark: "Tema gelap", system: "Ikuti sistem" };

function navPath(entry: { url: string }): string {
  return entry.url.replace(/^\/app/, "") || "/";
}

function matches(path: string, pathname: string): boolean {
  return path === "/" ? pathname === "/" : pathname === path || pathname.startsWith(path + "/");
}

/**
 * Halaman Next.js yang sedang dibuka cocok dengan item menu ini? (pathname tanpa basePath)
 * Bila ada item menu lain yang jalurnya lebih spesifik (mis. /pesanan/resi-pending di bawah /pesanan),
 * hanya item yang paling spesifik yang aktif.
 */
function isActive(entry: { app: boolean; url: string }, pathname: string, paths: string[]): boolean {
  if (!entry.app) return false;
  const path = navPath(entry);
  if (!matches(path, pathname)) return false;

  return !paths.some((other) => other.length > path.length && matches(other, pathname));
}

export function AppShell({ me, breadcrumb, children }: { me: Me; breadcrumb?: ReactNode; children: ReactNode }) {
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const [menu, setMenu] = useState(false);
  const menuRef = useRef<HTMLDivElement>(null);
  const [sidebarPref, setSidebarPref] = useStored("sidebar");
  const [themePref, setThemePref] = useStored("theme", "system");
  const [groupsPref, setGroupsPref] = useStored("sidebar-groups", "{}");
  const collapsed = sidebarPref === "collapsed";
  const theme = (["light", "dark", "system"].includes(themePref ?? "") ? themePref : "system") as Theme;
  const openGroups = useMemo<Record<string, boolean>>(() => {
    try {
      return JSON.parse(groupsPref || "{}");
    } catch {
      return {};
    }
  }, [groupsPref]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(false);
      if (event.ctrlKey && event.key.toLowerCase() === "b") {
        event.preventDefault();
        toggleCollapsed();
      }
    };
    const onClick = (event: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(event.target as Node)) setMenu(false);
    };
    window.addEventListener("keydown", onKey);
    document.addEventListener("click", onClick);

    return () => {
      window.removeEventListener("keydown", onKey);
      document.removeEventListener("click", onClick);
    };
  });

  // Semua jalur menu Next.js, untuk memilih item yang paling spesifik.
  const navPaths = me.navigation
    .flatMap((entry) => (entry.type === "group" ? entry.items : [entry]))
    .filter((item) => item.app)
    .map(navPath);
  const activeGroup = me.navigation.find((entry): entry is Extract<NavEntry, { type: "group" }> => entry.type === "group" && entry.items.some((item) => isActive(item, pathname, navPaths)))?.key;

  function toggleCollapsed() {
    const next = !collapsed;
    document.documentElement.classList.toggle("sidebar-collapsed", next);
    setSidebarPref(next ? "collapsed" : "expanded");
  }

  function cycleTheme() {
    const order: Theme[] = ["light", "dark", "system"];
    const next = order[(order.indexOf(theme) + 1) % order.length];
    setThemePref(next);
    const dark = next === "dark" || (next === "system" && matchMedia("(prefers-color-scheme: dark)").matches);
    document.documentElement.classList.toggle("dark", dark);
  }

  function toggleGroup(key: string) {
    setGroupsPref(JSON.stringify({ ...openGroups, [key]: !(openGroups[key] ?? key === activeGroup) }));
  }

  const linkClass = (active: boolean) =>
    clsx(
      "flex h-7 items-center gap-2 rounded-lg px-2 text-[13px] whitespace-nowrap transition",
      active ? "bg-white font-medium text-slate-900 shadow-sm ring-1 ring-slate-200" : "text-slate-700 hover:bg-slate-100",
    );

  return (
    <>
      {open && <div className="fixed inset-0 z-40 bg-black/40 lg:hidden" onClick={() => setOpen(false)} />}

      <aside
        className={clsx(
          "fixed inset-y-0 left-0 z-50 flex w-60 flex-col border-r border-slate-200 bg-slate-50 p-2 transition-[transform,width] duration-200 lg:translate-x-0 lg:collapsed:w-14",
          open ? "translate-x-0" : "-translate-x-full",
        )}
      >
        <div className="flex items-center justify-between gap-2 px-1.5 pt-1 pb-2 lg:collapsed:justify-center lg:collapsed:px-0">
          <Link href="/" className="flex min-w-0 items-center gap-2 rounded-lg p-1 hover:bg-slate-100" title={me.app.name}>
            <AppLogo className="size-7" title={me.app.name} />
            <span className="min-w-0 leading-tight lg:collapsed:hidden">
              <span className="block truncate text-sm font-medium text-slate-900">{me.app.name}</span>
              <span className="block truncate text-xs text-slate-500">{me.app.tagline}</span>
            </span>
          </Link>
          <button type="button" className="btn-icon lg:hidden" onClick={() => setOpen(false)} aria-label="Tutup menu">
            <XMarkIcon />
          </button>
        </div>

        <nav className="sidebar-scroll flex-1 overflow-x-hidden overflow-y-auto">
          <ul className="space-y-px">
            {me.navigation.map((entry) => {
              if (entry.type === "link") {
                const active = isActive(entry, pathname, navPaths);
                const Tag = entry.app ? Link : "a";
                const href = entry.app ? entry.url.replace(/^\/app/, "") || "/" : entry.url;

                return (
                  <li key={entry.route}>
                    <Tag href={href} aria-current={active ? "page" : undefined} title={entry.label} className={clsx(linkClass(active), "lg:collapsed:justify-center lg:collapsed:px-0")}>
                      <Icon name={entry.icon} className={clsx("size-4 shrink-0", active ? "text-slate-900" : "text-slate-500")} />
                      <span className="truncate lg:collapsed:sr-only">{entry.label}</span>
                    </Tag>
                  </li>
                );
              }

              const groupActive = entry.key === activeGroup;
              const expanded = openGroups[entry.key] ?? groupActive;

              return (
                <li key={entry.key}>
                  <button
                    type="button"
                    onClick={() => toggleGroup(entry.key)}
                    aria-expanded={expanded}
                    title={entry.label}
                    className={clsx(
                      "flex h-7 w-full items-center gap-2 rounded-lg px-2 text-left text-[13px] whitespace-nowrap transition lg:collapsed:justify-center lg:collapsed:px-0",
                      groupActive
                        ? "font-medium text-slate-900 hover:bg-slate-100 lg:collapsed:bg-white lg:collapsed:shadow-sm lg:collapsed:ring-1 lg:collapsed:ring-slate-200"
                        : "text-slate-700 hover:bg-slate-100",
                    )}
                  >
                    <Icon name={entry.icon} className={clsx("size-4 shrink-0", groupActive ? "text-slate-900" : "text-slate-500")} />
                    <span className="flex-1 truncate lg:collapsed:sr-only">{entry.label}</span>
                    <ChevronRightIcon className={clsx("size-3.5 shrink-0 text-slate-400 transition-transform lg:collapsed:hidden", expanded && "rotate-90")} />
                  </button>
                  {expanded && (
                    <ul className="my-1 ml-[15px] space-y-px border-l border-slate-200 pl-1.5 lg:collapsed:hidden">
                      {entry.items.map((item) => {
                        const active = isActive(item, pathname, navPaths);
                        const Tag = item.app ? Link : "a";
                        const href = item.app ? item.url.replace(/^\/app/, "") || "/" : item.url;

                        return (
                          <li key={item.route}>
                            <Tag href={href} aria-current={active ? "page" : undefined} className={linkClass(active)}>
                              <span className="truncate">{item.label}</span>
                            </Tag>
                          </li>
                        );
                      })}
                    </ul>
                  )}
                </li>
              );
            })}
          </ul>
        </nav>

        <AppLink href={me.links.profile} className="flex items-center gap-2 rounded-lg p-1.5 hover:bg-slate-100 lg:collapsed:justify-center lg:collapsed:px-0" title={me.user.name}>
          <Avatar user={me.user} className="size-7 text-xs" />
          <span className="min-w-0 flex-1 leading-tight lg:collapsed:hidden">
            <span className="block truncate text-[13px] font-medium text-slate-900">{me.user.name}</span>
            <span className="block truncate text-xs text-slate-500">{me.user.roles.join(", ") || "Tanpa role"}</span>
          </span>
        </AppLink>
      </aside>

      <div className="transition-[padding] duration-200 lg:pl-60 lg:collapsed:pl-14">
        <header className="sticky top-0 z-30 flex h-12 items-center gap-3 border-b border-slate-200 bg-white px-4 sm:px-5">
          <button type="button" className="btn-icon -ml-1.5 lg:hidden" onClick={() => setOpen(true)} aria-label="Buka menu">
            <Bars3Icon />
          </button>
          <button
            type="button"
            className="btn-icon -ml-1.5 hidden lg:inline-flex"
            onClick={toggleCollapsed}
            title={(collapsed ? "Lebarkan" : "Ciutkan") + " sidebar (Ctrl+B)"}
            aria-pressed={collapsed}
          >
            {collapsed ? <ChevronDoubleRightIcon /> : <ChevronDoubleLeftIcon />}
          </button>

          <div className="min-w-0 flex-1">{breadcrumb && <nav className="flex items-center gap-1.5 text-sm text-slate-500 [&_svg]:size-3.5 [&_svg]:shrink-0">{breadcrumb}</nav>}</div>

          <NotificationBell href={me.links.notifications} />

          <button type="button" className="btn-icon" onClick={cycleTheme} title={themeLabels[theme]} aria-label={themeLabels[theme]}>
            {theme === "light" ? <SunIcon /> : theme === "dark" ? <MoonIcon /> : <ComputerDesktopIcon />}
          </button>

          <div className="relative" ref={menuRef}>
            <button type="button" onClick={() => setMenu((value) => !value)} className="flex items-center gap-1.5 rounded-lg p-1 hover:bg-slate-100" aria-label="Menu akun" aria-expanded={menu}>
              <Avatar user={me.user} className="size-7 text-xs" />
              <ChevronDownIcon className="hidden size-3.5 text-slate-500 sm:block" />
            </button>
            {menu && (
              <div className="absolute right-0 mt-1.5 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-lg">
                <div className="px-2.5 py-2">
                  <p className="truncate text-sm font-medium text-slate-900">{me.user.name}</p>
                  <p className="truncate text-xs text-slate-500">{me.user.email}</p>
                </div>
                <div className="my-1 border-t border-slate-100" />
                <AppLink href={me.links.profile} className="flex h-7 items-center gap-2 rounded-lg px-2.5 text-sm text-slate-700 hover:bg-slate-100" onClick={() => setMenu(false)}>
                  <UserCircleIcon className="size-4 text-slate-500" /> Profil Saya
                </AppLink>
                <AppLink href={me.links.settings} className="flex h-7 items-center gap-2 rounded-lg px-2.5 text-sm text-slate-700 hover:bg-slate-100" onClick={() => setMenu(false)}>
                  <Cog6ToothIcon className="size-4 text-slate-500" /> Pengaturan
                </AppLink>
                <button type="button" onClick={() => logout(me.links.logout)} className="flex h-7 w-full items-center gap-2 rounded-lg px-2.5 text-sm text-rose-600 hover:bg-rose-50">
                  <ArrowRightStartOnRectangleIcon className="size-4" /> Keluar
                </button>
              </div>
            )}
          </div>
        </header>

        <main className="px-4 py-5 sm:px-6">
          <div className="mx-auto max-w-6xl">{children}</div>
        </main>

        <footer className="px-4 pb-5 text-xs text-slate-400 sm:px-6">
          <div className="mx-auto max-w-6xl border-t border-slate-100 pt-3">
            &copy; {new Date().getFullYear()} {me.app.name} &middot; {me.app.tagline}
          </div>
        </footer>
      </div>
    </>
  );
}
