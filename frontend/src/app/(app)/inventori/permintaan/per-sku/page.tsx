import type { Metadata } from "next";
import Link from "next/link";
import {
    ClipboardDocumentListIcon,
    PlusIcon,
} from "@heroicons/react/24/outline";
import type { StockRequestSkuList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { StockRequestsSkuView } from "@/components/inventory/requests/requests-sku-view";
import { RequestsViewTabs } from "@/components/inventory/requests/requests-view-tabs";

export const metadata: Metadata = { title: "Permintaan Barang per SKU" };
export const dynamic = "force-dynamic";

/** Gudang pemasok: sisa semua permintaan terbuka satu rute digabung per SKU, pilih SKU + qty → satu transfer. */
export default async function Page({
    searchParams,
}: PageProps<"/inventori/permintaan/per-sku">) {
    const params = await searchParams;
    const data = await apiFetch<StockRequestSkuList>(
        `/inventory/requests/sku${toQuery(params)}`,
    );

    return (
        <>
            <InventoryPageHead
                title="Permintaan Barang"
                description="Gudang pemasok melihat sisa permintaan per SKU, memilih SKU dan jumlah yang dikirim; sistem membagi jumlah itu ke dokumen permintaan terkait secara otomatis."
                icon={ClipboardDocumentListIcon}
            >
                {data.can.create && (
                    <Link
                        href="/inventori/permintaan/baru"
                        className="btn-primary"
                    >
                        <PlusIcon className="size-5" /> Buat Permintaan
                    </Link>
                )}
            </InventoryPageHead>
            <RequestsViewTabs active="sku" />
            <StockRequestsSkuView key={JSON.stringify(params)} data={data} />
        </>
    );
}
