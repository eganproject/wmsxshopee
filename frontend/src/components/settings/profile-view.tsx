"use client";

import { useState, useTransition, type ReactNode } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { AtSymbolIcon, CheckIcon, ClockIcon, EnvelopeIcon, KeyIcon, PhoneIcon, UserCircleIcon, UserIcon } from "@heroicons/react/24/outline";
import type { MasterResult, ProfilePage } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { Avatar } from "@/components/avatar";
import { useToast } from "@/components/ui/toast";
import { PageHead } from "@/components/ui/page-head";

type Errors = Record<string, string[]>;

function useSave() {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Errors>({});
  const [, startTransition] = useTransition();

  const save = async (url: string, json: Record<string, unknown>, onSaved?: () => void) => {
    setBusy(true);
    setErrors({});
    try {
      const result = await clientApi<MasterResult>(url, { method: "PUT", json });
      toast.push(result.type, result.message);
      onSaved?.();
      startTransition(() => router.refresh());
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 422) {
        setErrors(e.errors);
        toast.push("error", Object.values(e.errors).flat()[0] ?? e.message);
      } else toast.push("error", e instanceof Error ? e.message : "Gagal menyimpan.");
    } finally {
      setBusy(false);
    }
  };

  return { save, busy, errors };
}

function Field({ label, icon: Icon, error, hint, className, children }: { label: string; icon?: typeof UserIcon; error?: string[]; hint?: string; className?: string; children: ReactNode }) {
  return (
    <label className={clsx("block", className)}>
      <span className="form-label">{label}</span>
      <span className="relative block">
        {Icon && <Icon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />}
        {children}
      </span>
      {error ? <p className="mt-1 text-xs text-rose-600">{error[0]}</p> : hint ? <p className="mt-1 text-xs text-slate-500">{hint}</p> : null}
    </label>
  );
}

/** Profil Saya (padanan profile/edit.blade.php): kartu akun, form informasi akun, form ubah password. */
export function ProfileView({ data }: { data: ProfilePage }) {
  const { user } = data;
  const profile = useSave();
  const password = useSave();
  const [passwordKey, setPasswordKey] = useState(0);
  const cls = (errors: Errors, name: string, icon = true) => clsx("form-input", icon && "pl-8", errors[name] && "border-rose-400");

  return (
    <>
      <PageHead title="Profil Saya" description="Kelola informasi akun dan password Anda." icon={UserCircleIcon} />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="card p-6 text-center lg:row-span-2 lg:self-start" data-testid="profile-card">
          <Avatar user={user} className="mx-auto size-20 text-2xl" />
          <h2 className="mt-4 font-semibold text-slate-900">{user.name}</h2>
          <p className="text-sm text-slate-500">@{user.username}</p>
          <div className="mt-4 flex flex-wrap justify-center gap-2">
            {user.roles.length ? (
              user.roles.map((r) => (
                <span key={r} className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-700">
                  {r}
                </span>
              ))
            ) : (
              <span className="text-xs text-slate-400">Tanpa role</span>
            )}
          </div>
          <dl className="mt-6 space-y-3 border-t border-slate-100 pt-5 text-left text-sm">
            <div className="flex items-center gap-2 text-slate-600">
              <EnvelopeIcon className="size-4 text-slate-400" /> {user.email}
            </div>
            <div className="flex items-center gap-2 text-slate-600">
              <ClockIcon className="size-4 text-slate-400" /> Login terakhir: {user.last_login_human ?? "-"}
            </div>
          </dl>
        </div>

        <form
          className="card lg:col-span-2"
          data-testid="profile-form"
          onSubmit={(e) => {
            e.preventDefault();
            const form = new FormData(e.currentTarget);
            void profile.save(data.urls.update, { name: form.get("name"), email: form.get("email"), phone: String(form.get("phone") ?? "") || null });
          }}
        >
          <div className="border-b border-slate-100 px-5 py-3">
            <h2 className="text-base font-semibold text-slate-900">Informasi Akun</h2>
          </div>
          <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
            <Field label="Nama Lengkap" icon={UserIcon} error={profile.errors.name} className="sm:col-span-2">
              <input name="name" defaultValue={user.name} required className={cls(profile.errors, "name")} />
            </Field>
            <Field label="Email" icon={EnvelopeIcon} error={profile.errors.email}>
              <input name="email" type="email" defaultValue={user.email} required className={cls(profile.errors, "email")} />
            </Field>
            <Field label="No. Telepon" icon={PhoneIcon} error={profile.errors.phone}>
              <input name="phone" defaultValue={user.phone ?? ""} className={cls(profile.errors, "phone")} />
            </Field>
            <Field label="Username" icon={AtSymbolIcon} hint="Username hanya bisa diubah oleh administrator." className="sm:col-span-2">
              <input value={user.username} disabled className="form-input pl-8" />
            </Field>
          </div>
          <div className="flex justify-end border-t border-slate-100 px-5 py-3">
            <button type="submit" className="btn-primary" disabled={profile.busy} data-testid="save-profile">
              <CheckIcon className="size-5" /> Simpan Perubahan
            </button>
          </div>
        </form>

        <form
          key={passwordKey}
          className="card lg:col-span-2"
          data-testid="password-form"
          onSubmit={(e) => {
            e.preventDefault();
            const form = new FormData(e.currentTarget);
            void password.save(data.urls.password, { current_password: form.get("current_password"), password: form.get("password"), password_confirmation: form.get("password_confirmation") }, () =>
              setPasswordKey((k) => k + 1),
            );
          }}
        >
          <div className="border-b border-slate-100 px-5 py-3">
            <h2 className="text-base font-semibold text-slate-900">Ubah Password</h2>
          </div>
          <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
            <Field label="Password Saat Ini" error={password.errors.current_password} className="sm:col-span-2">
              <input name="current_password" type="password" autoComplete="current-password" required className={cls(password.errors, "current_password", false)} />
            </Field>
            <Field label="Password Baru" error={password.errors.password} hint="Minimal 8 karakter, kombinasi huruf & angka.">
              <input name="password" type="password" autoComplete="new-password" required className={cls(password.errors, "password", false)} />
            </Field>
            <Field label="Konfirmasi Password Baru" error={password.errors.password_confirmation}>
              <input name="password_confirmation" type="password" autoComplete="new-password" required className={cls(password.errors, "password_confirmation", false)} />
            </Field>
          </div>
          <div className="flex justify-end border-t border-slate-100 px-5 py-3">
            <button type="submit" className="btn-primary" disabled={password.busy} data-testid="save-password">
              <KeyIcon className="size-5" /> Ubah Password
            </button>
          </div>
        </form>
      </div>
    </>
  );
}
