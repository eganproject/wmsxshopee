import type { Metadata } from "next";
import { cache } from "react";
import { notFound } from "next/navigation";
import type { ReportPage } from "@/lib/types";
import { apiFetch, ApiError } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { ReportView } from "@/components/reports/report-view";

export const dynamic = "force-dynamic";

const load = cache(async (slug: string, params: Record<string, string | string[] | undefined>): Promise<ReportPage> => {
  if (!/^[a-z0-9-]+$/.test(slug)) notFound();
  try {
    return await apiFetch<ReportPage>(`/reports/${slug}${toQuery(params)}`);
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) notFound();
    throw err;
  }
});

export async function generateMetadata({ params, searchParams }: PageProps<"/laporan/[report]">): Promise<Metadata> {
  const data = await load((await params).report, await searchParams);

  return { title: data.report.title };
}

/** Satu halaman untuk semua laporan: isi (filter, kartu, kolom, baris) datang dari API dalam bentuk deklaratif. */
export default async function Page({ params, searchParams }: PageProps<"/laporan/[report]">) {
  const slug = (await params).report;
  const data = await load(slug, await searchParams);

  return <ReportView key={JSON.stringify(data.query)} data={data} slug={slug} />;
}
