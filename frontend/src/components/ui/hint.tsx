import { QuestionMarkCircleIcon } from "@heroicons/react/24/outline";

/** Ikon tanda tanya dengan penjelasan singkat (pengganti x-hint di Blade). */
export function Hint({ text }: { text: string }) {
  return (
    <span className="inline-flex cursor-help align-middle text-slate-400" title={text} aria-label={text} role="img">
      <QuestionMarkCircleIcon className="size-3.5" />
    </span>
  );
}
