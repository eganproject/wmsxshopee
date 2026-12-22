import type { Metadata } from "next";
import { ViewColumnsIcon } from "@heroicons/react/24/outline";
import type { RackForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { RackFormView } from "@/components/master/racks";

export const metadata: Metadata = { title: "Tambah Rak" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/gudang/rak/baru">) {
  const data = await loadMasterForm<RackForm>("racks", undefined, await searchParams);

  return (
    <>
      <MasterPageHead
        title="Tambah Rak"
        icon={ViewColumnsIcon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Rak", href: "/master/gudang/rak" }, { label: "Tambah" }]}
      />
      <RackFormView data={data} />
    </>
  );
}
