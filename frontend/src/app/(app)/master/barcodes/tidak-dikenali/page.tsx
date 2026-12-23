import type { Metadata } from "next";
import { CubeIcon } from "@heroicons/react/24/outline";
import type { BarcodeMissList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, ProductTabs } from "@/components/master/master-page";
import { BarcodeTabs } from "@/components/master/barcodes/barcode-tabs";
import { BarcodeMissButtons, BarcodeMissesView } from "@/components/master/barcodes/misses-view";

export const metadata: Metadata = { title: "Barcode Tidak Dikenali" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/barcodes/tidak-dikenali">) {
  const data = await loadMasterList<BarcodeMissList>("barcodes/misses", await searchParams);

  return (
    <>
      <MasterPageHead
        title="Master Produk"
        description="Kode yang di-scan tapi tidak dikenali sebagai SKU, barcode, paket, lokasi maupun resi. Jadikan barcode alias, atau tandai selesai setelah master datanya dibetulkan."
        icon={CubeIcon}
        crumbs={[{ label: "Master Data" }, { label: "Barcode", href: "/master/barcodes" }, { label: "Tidak Dikenali" }]}
      >
        <BarcodeMissButtons data={data} />
      </MasterPageHead>
      <ProductTabs active="barcodes" />
      <BarcodeTabs active="misses" openMisses={data.open_misses} />
      <BarcodeMissesView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
