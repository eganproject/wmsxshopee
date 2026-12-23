import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { cache } from "react";
import type { CopyBatchPage } from "@/lib/types";
import { apiFetch, ApiError } from "@/lib/api";
import { CopyBatchView } from "@/components/marketplace/copy-batch-view";

export const dynamic = "force-dynamic";

const load = cache(async (copy: string) => {
  if (!/^\d+$/.test(copy)) notFound();
  try {
    return await apiFetch<CopyBatchPage>(`/marketplace/copy-products/${copy}`);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    throw e;
  }
});

type Props = PageProps<"/marketplace/salin-produk/[copy]">;

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { copy } = await params;
  const data = await load(copy);

  return { title: `Hasil Salin Produk · Batch #${data.id}` };
}

export default async function Page({ params }: Props) {
  const { copy } = await params;

  return <CopyBatchView data={await load(copy)} />;
}
