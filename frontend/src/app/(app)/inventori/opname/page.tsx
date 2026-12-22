import type { Metadata } from "next";
import Link from "next/link";
import { ClipboardDocumentCheckIcon, PlusIcon } from "@heroicons/react/24/outline";
import type { CountList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { CountsView } from "@/components/inventory/counts/counts-view";

export const metadata: Metadata = { title: "Stock Opname" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/opname">) {
  const data = await apiFetch<CountList>(`/inventory/counts${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Stock Opname"
        description="Hitung fisik per gudang atau zona, bandingkan dengan saldo sistem, lalu posting selisihnya."
        icon={ClipboardDocumentCheckIcon}
        exportUrl={data.urls.export}
      >
        {data.can.create && (
          <Link href="/inventori/opname/baru" className="btn-primary">
            <PlusIcon className="size-5" /> Opname Baru
          </Link>
        )}
      </InventoryPageHead>
      <CountsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
