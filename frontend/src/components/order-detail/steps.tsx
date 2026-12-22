import clsx from "clsx";
import { CheckIcon } from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";

/** Langkah status Draft → Dikirim. */
export function Steps({ steps }: { steps: NonNullable<OrderDetail["steps"]> }) {
  return (
    <ol className="card mb-6 flex items-center gap-2 overflow-x-auto p-4 text-sm" data-testid="order-steps">
      {steps.map((step, index) => (
        <li key={step.key} className="flex shrink-0 items-center gap-2">
          <span
            className={clsx(
              "flex size-6 items-center justify-center rounded-full text-xs font-semibold",
              step.state === "done" && "bg-emerald-600 text-white",
              step.state === "current" && "bg-brand-500 text-white",
              step.state === "todo" && "bg-slate-100 text-slate-500",
            )}
          >
            {step.state === "done" ? <CheckIcon className="size-3.5" /> : index + 1}
          </span>
          <span className={clsx(step.state === "todo" ? "text-slate-500" : "font-medium text-slate-900")}>{step.label}</span>
          {index < steps.length - 1 && <span className="mx-1 h-px w-8 bg-slate-200 sm:w-14" />}
        </li>
      ))}
    </ol>
  );
}
