import type { Metadata } from "next";
import { PaperAirplaneIcon } from "@heroicons/react/24/outline";
import type { HandoverList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { SalesPageHead } from "@/components/sales/sales-page";
import { HandoversView } from "@/components/sales/handovers/handovers-view";

export const metadata: Metadata = { title: "Serah Terima" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/serah-terima">) {
  const data = await apiFetch<HandoverList>(`/sales/handovers${toQuery(await searchParams)}`);

  return (
    <>
      <SalesPageHead
        title="Serah Terima"
        description="Scan resi atau no. pesanan tiap paket yang diserahkan ke kurir / cabang drop off. Paket langsung tercatat Dikirim dan masuk manifest harian kurirnya."
        icon={PaperAirplaneIcon}
      />
      <HandoversView data={data} />
    </>
  );
}
