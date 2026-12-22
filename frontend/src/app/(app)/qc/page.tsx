import type { Metadata } from "next";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import type { QcQueue } from "@/lib/types";
import { QcPageHead, QcTabs } from "@/components/qc/qc-page";
import { QueueView } from "@/components/qc/queue-view";

export const metadata: Metadata = { title: "QC Kemas" };
export const dynamic = "force-dynamic";

export default async function QcQueuePage({ searchParams }: PageProps<"/qc">) {
  const params = await searchParams;
  const notice = typeof params.notice === "string" && params.notice !== "" ? { text: params.notice, type: typeof params.notice_type === "string" ? params.notice_type : "info" } : null;
  const data = await apiFetch<QcQueue>(`/sales/qc${toQuery(params, ["notice", "notice_type"])}`);

  return (
    <>
      <QcPageHead crumb={null} description="Scan resi atau nomor SO, lalu scan setiap barang. Paket ditutup otomatis bila semua barang cocok." />
      <QcTabs active="queue" />
      <QueueView data={data} notice={notice} />
    </>
  );
}
