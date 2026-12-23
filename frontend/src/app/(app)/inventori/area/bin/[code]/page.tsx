import type { Metadata } from "next";
import type { AreaBinResponse } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { toQuery } from "@/lib/query";
import { BinChooseView, BinView } from "@/components/inventory/areas/bin-view";

export const dynamic = "force-dynamic";

const PATH = "/inventori/area/bin";

export async function generateMetadata({ params }: PageProps<"/inventori/area/bin/[code]">): Promise<Metadata> {
  const { code } = await params;

  return { title: `Bin ${decodeURIComponent(code)}` };
}

/** Bin dari QR label; ?w=id gudang bila kode bin ada di beberapa gudang, ?page untuk riwayat mutasi. */
export default async function Page({ params, searchParams }: PageProps<"/inventori/area/bin/[code]">) {
  const { code } = await params;
  const query = await searchParams;
  const data = await loadDoc<AreaBinResponse>(`/inventory/areas/bins/${encodeURIComponent(decodeURIComponent(code))}${toQuery(query)}`);

  if (data.choose) return <BinChooseView code={data.code} choices={data.choose} />;

  const w = typeof query.w === "string" ? query.w : undefined;

  return <BinView data={data} pageHref={(page) => `${PATH}/${encodeURIComponent(data.code)}${toQuery({ w, page: String(page) })}`} />;
}
