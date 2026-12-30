"use client";

import { usePathname, useSearchParams } from "next/navigation";
import { useRouter } from "@/lib/use-router";
import { useTransition } from "react";
import type { Warehouse } from "@/lib/types";
import { SelectInput } from "@/components/ui/select-input";

/** Filter gudang: mengubah ?warehouse= di URL, halaman dimuat ulang dari server tanpa reload penuh. */
export function WarehouseFilter({ warehouses, value }: { warehouses: Warehouse[]; value: number | null }) {
  const router = useRouter();
  const pathname = usePathname();
  const params = useSearchParams();
  const [pending, startTransition] = useTransition();

  function change(next: string) {
    const query = new URLSearchParams(params.toString());
    if (next) query.set("warehouse", next);
    else query.delete("warehouse");
    startTransition(() => router.push(query.size ? `${pathname}?${query}` : pathname));
  }

  return (
    <div className="flex items-center gap-2">
      <SelectInput className="form-input sm:w-56" aria-label="Filter gudang" value={value ?? ""} onChange={(event) => change(event.target.value)} disabled={pending}>
        <option value="">Semua gudang</option>
        {warehouses.map((warehouse) => (
          <option key={warehouse.id} value={warehouse.id}>
            {warehouse.code} · {warehouse.name}
          </option>
        ))}
      </SelectInput>
    </div>
  );
}
