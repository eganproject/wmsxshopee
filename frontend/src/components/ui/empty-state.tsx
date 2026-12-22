import type { ComponentType, SVGProps } from "react";

/** Baris kosong di tabel (pengganti x-empty-state di Blade). */
export function EmptyState({ colSpan, icon: Icon, title, description }: { colSpan: number; icon: ComponentType<SVGProps<SVGSVGElement>>; title: string; description: string }) {
  return (
    <tr>
      <td colSpan={colSpan} className="px-4 py-12 text-center">
        <Icon className="mx-auto size-10 text-slate-300" />
        <p className="mt-3 text-sm font-medium text-slate-700">{title}</p>
        <p className="mt-1 text-sm text-slate-500">{description}</p>
      </td>
    </tr>
  );
}
