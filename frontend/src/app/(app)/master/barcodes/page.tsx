import type { Metadata } from "next";
import { CubeIcon } from "@heroicons/react/24/outline";
import type { BarcodeAliasList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, ProductTabs } from "@/components/master/master-page";
import { BarcodeTabs } from "@/components/master/barcodes/barcode-tabs";
import { BarcodeAliasButtons, BarcodeAliasesView } from "@/components/master/barcodes/aliases-view";

export const metadata: Metadata = { title: "Barcode Alias" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/barcodes">) {
  const data = await loadMasterList<BarcodeAliasList>("barcodes", await searchParams);

  return (
    <>
      <MasterPageHead
        title="Master Produk"
        description="Satu SKU bisa punya banyak barcode. Scan barcode alias dikenali sama seperti SKU dan barcode utama di QC, penerimaan, opname dan aplikasi."
        icon={CubeIcon}
        crumbs={[{ label: "Master Data" }, { label: "Barcode" }]}
      >
        <BarcodeAliasButtons data={data} />
      </MasterPageHead>
      <ProductTabs active="barcodes" />
      <BarcodeTabs active="aliases" openMisses={data.open_misses} />
      <BarcodeAliasesView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
