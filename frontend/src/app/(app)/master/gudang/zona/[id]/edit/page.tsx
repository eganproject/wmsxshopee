import type { Metadata } from "next";
import { Squares2X2Icon } from "@heroicons/react/24/outline";
import type { ZoneForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { ZoneFormView } from "@/components/master/zones";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/master/gudang/zona/[id]/edit">): Promise<Metadata> {
  const data = await loadMasterForm<ZoneForm>("zones", (await params).id);

  return { title: `Edit ${data.record.code}` };
}

export default async function Page({ params }: PageProps<"/master/gudang/zona/[id]/edit">) {
  const data = await loadMasterForm<ZoneForm>("zones", (await params).id);

  return (
    <>
      <MasterPageHead
        title="Edit Zona"
        description={data.record.code ?? undefined}
        icon={Squares2X2Icon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Zona", href: "/master/gudang/zona" }, { label: "Edit" }]}
      />
      <ZoneFormView data={data} />
    </>
  );
}
