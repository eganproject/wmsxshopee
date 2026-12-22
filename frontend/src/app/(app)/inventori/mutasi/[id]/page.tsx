import type { Metadata } from "next";
import { cache } from "react";
import { notFound } from "next/navigation";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import { ApiError, apiFetch } from "@/lib/api";
import type { MovementDetail } from "@/lib/types";
import { MovementDetailView } from "@/components/inventory/movement-detail";

export const dynamic = "force-dynamic";

const load = cache(async (id: string): Promise<MovementDetail> => {
  if (!/^\d+$/.test(id)) notFound();
  try {
    return await apiFetch<MovementDetail>(`/inventory/movements/${id}`);
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) notFound();
    throw err;
  }
});

export async function generateMetadata({ params }: PageProps<"/inventori/mutasi/[id]">): Promise<Metadata> {
  const { id } = await params;

  return { title: (await load(id)).movement.number };
}

export default async function MovementPage({ params }: PageProps<"/inventori/mutasi/[id]">) {
  const { id } = await params;
  const data = await load(id);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/mutasi" className="hover:text-slate-700">
          Mutasi Stok
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.movement.number}</span>
      </div>
      <MovementDetailView data={data} />
    </>
  );
}
