import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: { default: "Optima", template: "%s · Optima" },
  description: "Optima · Warehouse Management System",
  icons: { icon: "/favicon.svg" },
};

/*
 * Tema (light / dark / system) disimpan di localStorage "theme", kunci yang sama dengan halaman
 * Blade, jadi pilihan pengguna berlaku di kedua sisi. Dipasang sebelum render agar tidak berkedip.
 */
const themeScript = `(function(){try{var t=localStorage.getItem('theme')||'system';var d=t==='dark'||(t==='system'&&matchMedia('(prefers-color-scheme: dark)').matches);document.documentElement.classList.toggle('dark',d);if(localStorage.getItem('sidebar')==='collapsed')document.documentElement.classList.add('sidebar-collapsed')}catch(e){}})();`;

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="id" className="h-full bg-white" suppressHydrationWarning>
      <head>
        <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)" />
        <meta name="theme-color" content="#1c1c1c" media="(prefers-color-scheme: dark)" />
        <link rel="preconnect" href="https://fonts.bunny.net" />
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />
        <script dangerouslySetInnerHTML={{ __html: themeScript }} />
      </head>
      <body className="h-full font-sans text-sm text-slate-900 antialiased">{children}</body>
    </html>
  );
}
