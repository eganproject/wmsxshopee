import type { ComponentType, ReactNode, SVGProps } from "react";

/** Baris kosong di tabel (pengganti x-empty-state di Blade). */
export function EmptyState({
  colSpan,
  icon: Icon,
  title,
  description,
  children,
}: {
  colSpan: number;
  icon: ComponentType<SVGProps<SVGSVGElement>>;
  title: string;
  description: string;
  children?: ReactNode;
}) {
  return (
    <tr>
      <td colSpan={colSpan} className="px-4 py-12 text-center">
        <Icon className="mx-auto size-10 text-slate-300" />
        <p className="mt-3 text-sm font-medium text-slate-700">{title}</p>
        <p className="mt-1 text-sm text-slate-500">{description}</p>
        {children && <div className="mt-4 flex justify-center">{children}</div>}
      </td>
    </tr>
  );
}
