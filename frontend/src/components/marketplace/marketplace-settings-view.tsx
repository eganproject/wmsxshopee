"use client";

import { useState, useTransition, type ReactNode } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import clsx from "clsx";
import {
  BellAlertIcon,
  BuildingStorefrontIcon,
  CheckCircleIcon,
  CheckIcon,
  ChevronRightIcon,
  ClipboardDocumentIcon,
  GlobeAltIcon,
  HashtagIcon,
  HomeIcon,
  IdentificationIcon,
  KeyIcon,
  LockClosedIcon,
  MusicalNoteIcon,
  ShoppingBagIcon,
} from "@heroicons/react/24/outline";
import { CheckCircleIcon as CheckCircleSolid } from "@heroicons/react/24/solid";
import type { MarketplaceSettingsPage, MasterResult } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { AppLink } from "@/components/ui/app-link";
import { useToast } from "@/components/ui/toast";

export const MARKETPLACE_SETTINGS_PATH = "/pengaturan/marketplace";

type Errors = Record<string, string[]>;

function useSave() {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Errors>({});
  const [, startTransition] = useTransition();

  const save = async (url: string, json: Record<string, unknown>, onSaved: () => void) => {
    setBusy(true);
    setErrors({});
    try {
      const result = await clientApi<MasterResult>(url, { method: "PUT", json });
      toast.push(result.type, result.message);
      onSaved();
      startTransition(() => router.refresh());
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 422) {
        setErrors(e.errors);
        toast.push("error", Object.values(e.errors).flat()[0] ?? e.message);
      } else toast.push("error", e instanceof Error ? e.message : "Gagal menyimpan pengaturan.");
    } finally {
      setBusy(false);
    }
  };

  return { save, busy, errors };
}

/** Pengaturan Marketplace (padanan marketplace/settings.blade.php + _shopee / _tiktok): kredensial app Shopee & TikTok. */
export function MarketplaceSettingsView({ data }: { data: MarketplaceSettingsPage }) {
  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <AppLink href={data.urls.settings_home} className="hover:text-slate-700">
          Pengaturan
        </AppLink>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">Pengaturan Marketplace</span>
      </div>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
            <KeyIcon className="size-6" />
          </span>
          <div>
            <h1 className="text-xl font-semibold text-slate-900">Pengaturan Marketplace</h1>
            <p className="mt-0.5 text-sm text-slate-500">Kredensial app Shopee Open Platform dan TikTok Shop Partner Center untuk toko-toko milik sendiri.</p>
          </div>
        </div>
        {data.can.shops && (
          <AppLink href={data.urls.shops} className="btn-secondary">
            <BuildingStorefrontIcon className="size-5" /> Toko Marketplace
          </AppLink>
        )}
      </div>

      <div className="max-w-4xl">
        <div className="mb-6 flex gap-1 border-b border-slate-200">
          {data.tabs.map((tab) => (
            <Link
              key={tab.value}
              href={`${MARKETPLACE_SETTINGS_PATH}?tab=${tab.value}`}
              className={clsx(
                "-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2 text-sm",
                data.tab === tab.value ? "border-slate-900 font-medium text-slate-900" : "border-transparent text-slate-500 hover:text-slate-700",
              )}
              data-testid={`settings-tab-${tab.value}`}
            >
              {tab.value === "shopee" ? <ShoppingBagIcon className="size-4" /> : <MusicalNoteIcon className="size-4" />}
              <span>{tab.label}</span>
              {tab.configured ? <CheckCircleSolid className="size-4 text-emerald-600" aria-label="Kredensial lengkap" /> : <span className="size-2 rounded-full bg-slate-300" title="Belum diisi" />}
              <span className="text-xs text-slate-400">{tab.shops} toko</span>
            </Link>
          ))}
        </div>

        {data.tab === "shopee" && data.shopee && <ShopeeForm data={data} shopee={data.shopee} />}
        {data.tab === "tiktok" && data.tiktok && <TiktokForm data={data} tiktok={data.tiktok} />}
      </div>
    </>
  );
}

function Field({ label, icon: Icon, error, hint, children }: { label: string; icon: typeof HashtagIcon; error?: string[]; hint?: string; children: ReactNode }) {
  return (
    <label className="block">
      <span className="form-label">{label}</span>
      <span className="relative block">
        <Icon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
        {children}
      </span>
      {error ? <p className="mt-1 text-xs text-rose-600">{error[0]}</p> : hint ? <p className="mt-1 text-xs text-slate-500">{hint}</p> : null}
    </label>
  );
}

function CopyUrl({ label, url }: { label: string; url: string }) {
  const [copied, setCopied] = useState(false);

  return (
    <div>
      <p className="form-label">{label}</p>
      <div className="flex items-center gap-2">
        <code className="flex-1 truncate rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1.5 font-mono text-[13px] text-slate-800">{url}</code>
        <button
          type="button"
          className="btn-secondary"
          onClick={() => {
            void navigator.clipboard.writeText(url);
            setCopied(true);
            setTimeout(() => setCopied(false), 1500);
          }}
        >
          <ClipboardDocumentIcon className="size-5" /> {copied ? "Tersalin" : "Salin"}
        </button>
      </div>
    </div>
  );
}

function Badge({ ok }: { ok: boolean }) {
  return ok ? (
    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">
      <CheckCircleIcon className="size-4" /> Lengkap
    </span>
  ) : (
    <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">Belum diisi</span>
  );
}

function ShopeeForm({ data, shopee }: { data: MarketplaceSettingsPage; shopee: NonNullable<MarketplaceSettingsPage["shopee"]> }) {
  const { save, busy, errors } = useSave();
  const [environment, setEnvironment] = useState(shopee.environment);
  const [formKey, setFormKey] = useState(0);
  const inputClass = (name: string) => clsx("form-input pl-8", errors[name] && "border-rose-400");

  return (
    <form
      key={formKey}
      className="space-y-6"
      data-testid="shopee-settings"
      onSubmit={(e) => {
        e.preventDefault();
        const form = new FormData(e.currentTarget);
        const json: Record<string, unknown> = { environment };
        for (const key of ["test_partner_id", "test_partner_key", "test_push_key", "live_partner_id", "live_partner_key", "live_push_key", "redirect_base_url"])
          json[key] = String(form.get(key) ?? "") || null;
        for (const key of ["clear_test_partner_key", "clear_test_push_key", "clear_live_partner_key", "clear_live_push_key"]) if (form.get(key)) json[key] = true;
        void save(data.urls.shopee, json, () => setFormKey((k) => k + 1));
      }}
    >
      <div className="card">
        <div className="border-b border-slate-100 px-5 py-3">
          <h2 className="text-base font-semibold text-slate-900">Mode Koneksi</h2>
        </div>
        <div className="grid gap-3 p-5 sm:grid-cols-2">
          {shopee.environments.map((env) => (
            <label
              key={env.value}
              className={clsx("flex cursor-pointer items-start gap-3 rounded-lg border p-3", environment === env.value ? "border-slate-900 bg-slate-50" : "border-slate-200 hover:bg-slate-50")}
            >
              <input type="radio" name="environment" value={env.value} checked={environment === env.value} onChange={() => setEnvironment(env.value)} className="mt-1" />
              <span>
                <span className="block font-medium text-slate-900">{env.label}</span>
                <span className="block text-xs text-slate-500">{env.hint}</span>
                {env.host && <span className="mt-1 block font-mono text-[11px] text-slate-400">{env.host}</span>}
              </span>
            </label>
          ))}
        </div>
        <p className="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
          Toko yang dihubungkan memakai mode yang aktif saat tombol Hubungkan Toko diklik. Toko test dan live tersimpan terpisah.
        </p>
      </div>

      {shopee.credentials.map((cred) => (
        <div key={cred.env} className="card">
          <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
            <h2 className="text-base font-semibold text-slate-900">{cred.title}</h2>
            <Badge ok={cred.configured} />
          </div>
          <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
            <Field label="Partner ID" icon={HashtagIcon} error={errors[`${cred.env}_partner_id`]}>
              <input name={`${cred.env}_partner_id`} type="number" min={1} defaultValue={cred.partner_id ?? ""} placeholder="cth. 2001234" className={inputClass(`${cred.env}_partner_id`)} />
            </Field>
            <div>
              <Field
                label="Partner Key"
                icon={LockClosedIcon}
                error={errors[`${cred.env}_partner_key`]}
                hint={cred.has_partner_key ? "Kosongkan untuk tetap memakai key yang tersimpan." : "Disimpan terenkripsi, tidak ditampilkan lagi."}
              >
                <input
                  name={`${cred.env}_partner_key`}
                  type="password"
                  autoComplete="new-password"
                  placeholder={cred.has_partner_key ? "•••••••• (tersimpan)" : "Tempel partner key"}
                  className={inputClass(`${cred.env}_partner_key`)}
                />
              </Field>
              {cred.has_partner_key && (
                <label className="mt-1.5 flex items-center gap-2 text-xs text-slate-500">
                  <input type="checkbox" name={`clear_${cred.env}_partner_key`} value="1" /> Hapus key yang tersimpan
                </label>
              )}
            </div>
            <div className="sm:col-span-2">
              <Field
                label="Live Push Partner Key"
                icon={BellAlertIcon}
                error={errors[`${cred.env}_push_key`]}
                hint="Dari menu Push Mechanism di console app Shopee (beda dengan Partner Key). Wajib agar pesanan masuk seketika lewat Live Push."
              >
                <input
                  name={`${cred.env}_push_key`}
                  type="password"
                  autoComplete="new-password"
                  placeholder={cred.has_push_key ? "•••••••• (tersimpan)" : "Tempel Live Push Partner Key"}
                  className={inputClass(`${cred.env}_push_key`)}
                />
              </Field>
              {cred.has_push_key && (
                <label className="mt-1.5 flex items-center gap-2 text-xs text-slate-500">
                  <input type="checkbox" name={`clear_${cred.env}_push_key`} value="1" /> Hapus key yang tersimpan
                </label>
              )}
            </div>
          </div>
        </div>
      ))}

      <div className="card">
        <div className="border-b border-slate-100 px-5 py-3">
          <h2 className="text-base font-semibold text-slate-900">Redirect URL & Live Push</h2>
        </div>
        <div className="space-y-4 p-5">
          <CopyUrl label="Redirect URL (callback otorisasi)" url={shopee.callback_url} />
          <CopyUrl label="Live Push URL (opsional)" url={shopee.webhook_url} />
          <div
            className={clsx(
              "rounded-md border px-3 py-2 text-xs",
              shopee.last_push
                ? shopee.last_push.ok
                  ? "border-emerald-200 bg-emerald-50 text-emerald-800"
                  : "border-amber-200 bg-amber-50 text-amber-800"
                : "border-slate-200 bg-slate-50 text-slate-500",
            )}
          >
            {shopee.last_push ? (
              <>
                <span className="font-medium">Push terakhir {shopee.last_push.human}</span> ({shopee.last_push.at}): {shopee.last_push.result}
              </>
            ) : (
              "Belum ada push dari Shopee yang sampai ke Optima. Pastikan Live Push URL di atas didaftarkan di Push Mechanism dan bisa diakses dari internet."
            )}
          </div>
          <p className="text-xs text-slate-400">
            Daftarkan domain Redirect URL sebagai Redirect URL Domain di console app Shopee Open Platform. Live Push URL diisi di menu Push Mechanism (centang order status & tracking number), lalu
            salin Live Push Partner Key di halaman itu ke kolom di atas bila Optima bisa diakses dari internet; tanpa itu sinkron terjadwal tiap 5 menit tetap berjalan.
          </p>
          <Field
            label="Domain redirect (opsional)"
            icon={GlobeAltIcon}
            error={errors.redirect_base_url}
            hint={`Isi bila domain yang didaftarkan di Shopee berbeda dengan alamat Optima saat ini, cth. domain publik atau tunnel. Kosong = ${data.default_base_url}.`}
          >
            <input name="redirect_base_url" type="url" defaultValue={shopee.redirect_base_url ?? ""} placeholder="cth. https://optima.tokosaya.com" className={inputClass("redirect_base_url")} />
          </Field>
        </div>
      </div>

      <div className="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
        <p className="font-medium text-slate-800">Langkah menyiapkan app di Shopee</p>
        <ol className="mt-1 list-decimal space-y-1 pl-5">
          <li>
            Daftar di <span className="font-medium">open.shopee.com</span> sebagai seller, lalu buat app jenis <span className="font-medium">Seller In House System</span> (bukan ISV / pihak ketiga).
          </li>
          <li>
            Salin <span className="font-medium">Test Partner ID & Key</span> ke kredensial test di atas, dan daftarkan Redirect URL Domain.
          </li>
          <li>
            Buka menu Toko Marketplace, pilih platform Shopee dan gudang pengirim, klik <span className="font-medium">Hubungkan Toko</span>, lalu login dengan akun toko (test) dan setujui.
          </li>
          <li>Setelah app Go Live, isi kredensial live, ganti mode ke Live dan hubungkan toko asli. Otorisasi toko berlaku ± 1 tahun lalu perlu diulang.</li>
        </ol>
      </div>

      <div className="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/90 py-3 backdrop-blur">
        <button type="submit" className="btn-primary" disabled={busy} data-testid="save-shopee">
          <CheckIcon className="size-5" /> Simpan Pengaturan Shopee
        </button>
      </div>
    </form>
  );
}

function TiktokForm({ data, tiktok }: { data: MarketplaceSettingsPage; tiktok: NonNullable<MarketplaceSettingsPage["tiktok"]> }) {
  const { save, busy, errors } = useSave();
  const [formKey, setFormKey] = useState(0);
  const inputClass = (name: string) => clsx("form-input pl-8", errors[name] && "border-rose-400");

  return (
    <form
      key={formKey}
      className="space-y-6"
      data-testid="tiktok-settings"
      onSubmit={(e) => {
        e.preventDefault();
        const form = new FormData(e.currentTarget);
        const json: Record<string, unknown> = {};
        for (const key of ["app_key", "app_secret", "service_id", "redirect_base_url"]) json[key] = String(form.get(key) ?? "") || null;
        void save(data.urls.tiktok, json, () => setFormKey((k) => k + 1));
      }}
    >
      <div className="card">
        <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
          <h2 className="text-base font-semibold text-slate-900">Kredensial App</h2>
          <Badge ok={tiktok.configured} />
        </div>
        <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
          <Field label="App Key" icon={HashtagIcon} error={errors.app_key}>
            <input name="app_key" defaultValue={tiktok.app_key ?? ""} placeholder="cth. 6abc1d2ef3g4h" required className={inputClass("app_key")} />
          </Field>
          <Field
            label="App Secret"
            icon={LockClosedIcon}
            error={errors.app_secret}
            hint={tiktok.has_app_secret ? "Kosongkan untuk tetap memakai secret yang tersimpan." : "Disimpan terenkripsi, tidak ditampilkan lagi."}
          >
            <input
              name="app_secret"
              type="password"
              autoComplete="new-password"
              placeholder={tiktok.has_app_secret ? "•••••••• (tersimpan)" : "Tempel app secret"}
              className={inputClass("app_secret")}
            />
          </Field>
          <Field label="Service ID" icon={IdentificationIcon} error={errors.service_id} hint="Dari Partner Center › App › Authorization. Dipakai untuk tautan otorisasi toko.">
            <input name="service_id" defaultValue={tiktok.service_id ?? ""} placeholder="cth. 7312345678901234567" className={inputClass("service_id")} />
          </Field>
        </div>
        <p className="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
          Sejak API versi 202309 TikTok tidak punya sandbox terpisah. Uji coba memakai toko uji (test shop) dari Partner Center. <span className="font-mono text-slate-400">{tiktok.api_host}</span>
        </p>
      </div>

      <div className="card">
        <div className="border-b border-slate-100 px-5 py-3">
          <h2 className="text-base font-semibold text-slate-900">Redirect URL & Webhook</h2>
        </div>
        <div className="space-y-4 p-5">
          <CopyUrl label="Redirect URL (callback otorisasi)" url={tiktok.callback_url} />
          <CopyUrl label="Webhook URL" url={tiktok.webhook_url} />
          <p className="text-xs text-slate-400">
            Redirect URL didaftarkan di pengaturan app Partner Center. Webhook (Partner Center › Manage Webhooks: Order status, Package update, Recipient address, Cancellation, Return status, Seller
            deauthorization, Upcoming authorization expiration) butuh alamat HTTPS publik; tanpa webhook, sinkron terjadwal tiap 5 menit tetap berjalan.
          </p>
          <Field
            label="Domain publik (opsional)"
            icon={GlobeAltIcon}
            error={errors.redirect_base_url}
            hint={`Isi bila domain yang didaftarkan di TikTok berbeda dengan alamat Optima saat ini, cth. domain publik atau tunnel. Kosong = ${data.default_base_url}.`}
          >
            <input name="redirect_base_url" type="url" defaultValue={tiktok.redirect_base_url ?? ""} placeholder="cth. https://optima.tokosaya.com" className={inputClass("redirect_base_url")} />
          </Field>
        </div>
      </div>

      <div className="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
        <p className="font-medium text-slate-800">Langkah menyiapkan app di TikTok Shop Partner Center</p>
        <ol className="mt-1 list-decimal space-y-1 pl-5">
          <li>
            Daftar di <span className="font-medium">partner.tiktokshop.com</span> sebagai developer seller, lalu buat app untuk toko sendiri (custom / in-house), bukan app publik.
          </li>
          <li>Aktifkan scope: Authorization, Order, Product, Logistics/Fulfillment, Finance dan Return/Refund. Daftarkan Redirect URL di atas.</li>
          <li>Salin App Key, App Secret dan Service ID ke form ini lalu simpan.</li>
          <li>
            Buka menu Toko Marketplace, pilih platform TikTok dan gudang pengirim, klik <span className="font-medium">Hubungkan Toko</span>, login dengan akun Seller Center lalu setujui. Satu akun
            seller bisa membawa beberapa toko sekaligus.
          </li>
        </ol>
      </div>

      <div className="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/90 py-3 backdrop-blur">
        <button type="submit" className="btn-primary" disabled={busy} data-testid="save-tiktok">
          <CheckIcon className="size-5" /> Simpan Pengaturan TikTok
        </button>
      </div>
    </form>
  );
}
