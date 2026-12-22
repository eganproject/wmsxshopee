import type { Metadata } from "next";
import { ScaleIcon } from "@heroicons/react/24/outline";
import type { UnitForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { UnitFormView } from "@/components/master/units";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/master/produk/satuan/[id]/edit">): Promise<Metadata> {
  const data = await loadMasterForm<UnitForm>("units", (await params).id);

  return { title: `Edit ${data.record.code}` };
}

export default async function Page({ params }: PageProps<"/master/produk/satuan/[id]/edit">) {
  const data = await loadMasterForm<UnitForm>("units", (await params).id);

  return (
    <>
      <MasterPageHead
        title="Edit Satuan"
        description={data.record.code ?? undefined}
        icon={ScaleIcon}
        crumbs={[{ label: "Master" }, { label: "Produk", href: "/master/produk" }, { label: "Satuan", href: "/master/produk/satuan" }, { label: "Edit" }]}
      />
      <UnitFormView data={data} />
    </>
  );
}
