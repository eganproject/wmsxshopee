import clsx from "clsx";

const palette = [
  "bg-brand-100 text-brand-700",
  "bg-sky-100 text-sky-700",
  "bg-emerald-100 text-emerald-700",
  "bg-violet-100 text-violet-700",
  "bg-amber-100 text-amber-700",
];

/** Inisial pengguna dengan warna tetap per id, sama dengan <x-avatar> di Blade. */
export function Avatar({ user, className }: { user: { id: number; initials: string }; className?: string }) {
  return (
    <span
      className={clsx(
        "inline-flex shrink-0 items-center justify-center rounded-full font-semibold",
        palette[user.id % palette.length],
        className,
      )}
    >
      {user.initials}
    </span>
  );
}
