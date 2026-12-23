import clsx from "clsx";
import { CheckCircleIcon, ExclamationTriangleIcon, InformationCircleIcon } from "@heroicons/react/24/outline";

export type Notice = { text: string; type: string } | null;

/** Pesan dari ?notice=&notice_type= setelah pindah halaman penuh (padanan flash session di Blade). */
export function noticeFrom(params: Record<string, string | string[] | undefined>): Notice {
  if (typeof params.notice !== "string" || params.notice === "") return null;
  // Hanya jenis yang dikenal; teks dari URL dibatasi panjangnya dan ditampilkan sebagai teks biasa.
  const type = typeof params.notice_type === "string" && ["success", "error", "info"].includes(params.notice_type) ? params.notice_type : "info";
  return { text: params.notice.slice(0, 300), type };
}

export function NoticeBanner({ notice }: { notice: Notice }) {
  if (!notice) return null;
  const Icon = notice.type === "success" ? CheckCircleIcon : notice.type === "error" ? ExclamationTriangleIcon : InformationCircleIcon;

  return (
    <p
      role="status"
      data-testid="notice"
      className={clsx(
        "mb-4 flex items-center gap-2 rounded-lg border px-4 py-3 text-sm",
        notice.type === "success"
          ? "border-emerald-200 bg-emerald-50 text-emerald-800"
          : notice.type === "error"
            ? "border-rose-200 bg-rose-50 text-rose-800"
            : "border-sky-200 bg-sky-50 text-sky-800",
      )}
    >
      <Icon className="size-5 shrink-0" /> {notice.text}
    </p>
  );
}
