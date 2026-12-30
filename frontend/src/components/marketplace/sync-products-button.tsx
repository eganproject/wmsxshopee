"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowPathIcon } from "@heroicons/react/24/outline";
import type { MasterResult, SyncProductsButton as Props } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";

/** Tombol "Sinkron Produk": tarik produk semua toko, cocokkan SKU, kirim stok (job antrean per toko). Padanan x-marketplace.sync-products-button. */
export function SyncProductsButton({ button }: { button: Props }) {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();

  if (!button) return null;

  async function run() {
    if (!button) return;
    setBusy(true);
    try {
      const result = await clientApi<MasterResult>(button.url, { method: "POST" });
      toast.push(result.type, result.message);
      startTransition(() => router.refresh());
    } catch (e) {
      toast.push("error", e instanceof Error ? e.message : "Gagal memulai sinkron produk.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <button type="button" className="btn-secondary" title={button.title} onClick={run} disabled={busy} data-testid="sync-products">
      <ArrowPathIcon className={clsx("size-5", busy && "animate-spin")} /> {busy ? "Memulai..." : "Sinkron Produk"}
    </button>
  );
}
