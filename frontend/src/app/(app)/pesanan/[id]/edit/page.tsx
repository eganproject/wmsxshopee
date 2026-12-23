import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { ArrowLeftIcon, PencilSquareIcon } from "@heroicons/react/24/outline";
import type { OrderForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { AppLink, appHref } from "@/components/ui/app-link";
import { SalesPageHead } from "@/components/sales/sales-page";
import { OrderFormView } from "@/components/sales/orders/order-form";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<OrderForm>(`/sales/orders/${id}/form`, id);

export async function generateMetadata({ params }: PageProps<"/pesanan/[id]/edit">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.locked ? "Pesanan" : `Edit ${data.record.number}` };
}

export default async function Page({ params }: PageProps<"/pesanan/[id]/edit">) {
  const { id } = await params;
  const data = await load(id);
  // Hanya draft yang bisa diubah: pesanan lain kembali ke detail.
  if (data.locked) redirect((data.redirect && appHref(data.redirect)) || `/pesanan/${id}`);

  return (
    <>
      <SalesPageHead
        title={`Edit ${data.record.number}`}
        description="Draft masih bisa diubah sampai dikonfirmasi."
        icon={PencilSquareIcon}
        crumbs={[
          { label: "Pesanan", href: data.urls.list },
          { label: data.record.number ?? "", href: data.urls.back },
        ]}
        current="Edit"
      >
        <AppLink href={data.urls.back} className="btn-secondary">
          <ArrowLeftIcon className="size-5" /> Kembali
        </AppLink>
      </SalesPageHead>
      <OrderFormView key={JSON.stringify(data.record)} data={data} />
    </>
  );
}
