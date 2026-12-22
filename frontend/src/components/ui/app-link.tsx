import type { AnchorHTMLAttributes, ReactNode } from "react";
import Link from "next/link";

/** Tautan dari API: URL halaman Next.js (/app/...) dinavigasi client-side tanpa awalan basePath ganda; URL Blade dimuat penuh. */
export function appHref(url: string): string | null {
  if (url === "/app") return "/";
  return url.startsWith("/app/") ? url.slice(4) : null;
}

export function AppLink({ href, children, ...rest }: { href: string; children: ReactNode } & Omit<AnchorHTMLAttributes<HTMLAnchorElement>, "href">) {
  const local = appHref(href);
  if (local !== null) {
    return (
      <Link href={local} {...rest}>
        {children}
      </Link>
    );
  }

  return (
    <a href={href} {...rest}>
      {children}
    </a>
  );
}
