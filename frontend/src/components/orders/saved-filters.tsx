"use client";

import { useRef, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import Link from "next/link";
import { BookmarkIcon, PlusIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { ActionResult, OrderList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { useOrdersScope } from "./scope";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { pill, pillOff, pillOn, ChipRow } from "./chip";

/** Pencarian tersimpan milik user ini: kombinasi filter yang dipakai ulang sekali klik. */
export function SavedFilters({ data }: { data: OrderList }) {
  const { base } = useOrdersScope();
  const router = useRouter();
  const toast = useToast();
  const [saving, setSaving] = useState(false);
  const [name, setName] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [deleting, setDeleting] = useState<OrderList["saved_filters"][number] | null>(null);
  const [pending, startTransition] = useTransition();
  const inputRef = useRef<HTMLInputElement>(null);
  const hasQuery = Object.keys(data.current_query).length > 0;

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      const result = await clientApi<ActionResult & { query: Record<string, string> }>(data.urls.saved_filter_store, {
        method: "POST",
        json: { name, query: data.current_query },
      });
      toast.push("success", result.message);
      setSaving(false);
      setName("");
      startTransition(() => router.refresh());
    } catch (err) {
      setError(err instanceof ClientApiError ? (err.errors.name?.[0] ?? err.message) : "Gagal menyimpan.");
    }
  };

  const remove = async () => {
    if (!deleting) return;
    try {
      const result = await clientApi<ActionResult>(deleting.delete_url, { method: "DELETE" });
      toast.push("success", result.message);
      startTransition(() => router.refresh());
    } catch (err) {
      toast.push("error", err instanceof Error ? err.message : "Gagal menghapus.");
    } finally {
      setDeleting(null);
    }
  };

  return (
    <ChipRow label="Tersimpan" testId="saved-filters">
      {data.saved_filters.map((saved) => (
        <span key={saved.id} className={clsx(pill, "gap-0 p-0", saved.active ? pillOn : pillOff)}>
          <Link href={`${base}${withQuery({}, saved.query)}`} className="flex items-center gap-1.5 py-1 pr-1 pl-2.5" title={saved.name}>
            <BookmarkIcon className="size-3.5" /> <span className="truncate">{saved.name}</span>
          </Link>
          <button type="button" className="rounded p-1 opacity-60 hover:opacity-100" title={`Hapus ${saved.name}`} aria-label={`Hapus ${saved.name}`} onClick={() => setDeleting(saved)}>
            <XMarkIcon className="size-3" />
          </button>
        </span>
      ))}
      {hasQuery && !saving && (
        <button
          type="button"
          className="inline-flex items-center gap-1 rounded-md border border-dashed border-slate-300 px-2.5 py-1 text-xs text-slate-600 hover:border-slate-400 hover:text-slate-900"
          onClick={() => {
            setSaving(true);
            setTimeout(() => inputRef.current?.focus(), 0);
          }}
        >
          <PlusIcon className="size-3.5" /> Simpan pencarian ini
        </button>
      )}
      {hasQuery && saving && (
        <form onSubmit={save} className="flex items-center gap-1.5" onKeyDown={(e) => e.key === "Escape" && setSaving(false)}>
          <input
            ref={inputRef}
            type="text"
            value={name}
            onChange={(e) => setName(e.target.value)}
            maxLength={60}
            required
            placeholder="Nama, mis. Shopee lewat batas kirim"
            className="form-input h-8 w-64 text-xs"
          />
          <button type="submit" className="btn-primary h-8 px-3 text-xs" disabled={pending}>
            Simpan
          </button>
          <button type="button" className="btn-icon" title="Batal" onClick={() => setSaving(false)}>
            <XMarkIcon className="size-4" />
          </button>
        </form>
      )}
      {!hasQuery && data.saved_filters.length === 0 && <span className="pt-1 text-xs text-slate-400">Pilih filter lalu simpan di sini supaya bisa dipakai ulang sekali klik.</span>}
      {error && <p className="w-full text-xs text-rose-600">{error}</p>}
      <ConfirmDialog
        options={deleting ? { title: "Hapus pencarian tersimpan?", message: `Pencarian "${deleting.name}" dihapus. Pesanannya tidak ikut terhapus.`, confirmText: "Hapus", variant: "danger" } : null}
        onConfirm={remove}
        onCancel={() => setDeleting(null)}
      />
    </ChipRow>
  );
}
