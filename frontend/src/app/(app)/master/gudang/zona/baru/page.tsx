import type { Metadata } from "next";
import { Squares2X2Icon } from "@heroicons/react/24/outline";
import type { ZoneForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { ZoneFormView } from "@/components/master/zones";

export const metadata: Metadata = { title: "Tambah Zona" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/gudang/zona/baru">) {
  const data = await loadMasterForm<ZoneForm>("zones", undefined, await searchParams);

  return (
    <>
      <MasterPageHead
        title="Tambah Zona"
        icon={Squares2X2Icon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Zona", href: "/master/gudang/zona" }, { label: "Tambah" }]}
      />
      <ZoneFormView data={data} />
    </>
  );
}
