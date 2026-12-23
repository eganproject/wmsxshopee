"use client";

import { useState } from "react";
import { ChevronDownIcon, InformationCircleIcon, KeyIcon, PowerIcon } from "@heroicons/react/24/outline";
import clsx from "clsx";
import type { UserForm } from "@/lib/types";
import { FormSection, GroupErrors, Input, ResourceForm } from "@/components/forms/resource-form";
import { CheckCard, PermissionMatrix, Switch } from "./permission-matrix";

/** Form akun (padanan admin/users/_form.blade.php): informasi akun, password, status, role, akses gudang & toko, permission tambahan. */
export function UserFormView({ data }: { data: UserForm }) {
  const { record } = data;
  const isNew = record.id === null;
  const [roles, setRoles] = useState<number[]>(record.roles);
  const [active, setActive] = useState(record.is_active);
  const [allWarehouses, setAllWarehouses] = useState(record.all_warehouses);
  const [warehouses, setWarehouses] = useState<number[]>(record.warehouses);
  const [allShops, setAllShops] = useState(record.all_shops);
  const [shops, setShops] = useState<string[]>(record.shops);
  const [permissionsOpen, setPermissionsOpen] = useState(record.permissions.length > 0);

  const roleById = new Map(data.roles.map((r) => [r.id, r]));
  const fromRole = (name: string) => roles.some((id) => roleById.get(id)?.permissions.includes(name));
  const warehouseAllowed = (id: number | null) => allWarehouses || id === null || warehouses.includes(id);
  const toggleIn = <T,>(list: T[], value: T, on: boolean) => (on ? [...new Set([...list, value])] : list.filter((v) => v !== value));

  return (
    <ResourceForm
      action={data.urls.submit}
      method={isNew ? "POST" : "PUT"}
      back={data.urls.back}
      submitLabel={isNew ? "Simpan Akun" : "Simpan Perubahan"}
      title={isNew ? "Simpan akun" : "Simpan perubahan"}
      width="max-w-5xl"
    >
      <div className="space-y-6">
        <FormSection title="Informasi Akun">
          <Input name="name" label="Nama Lengkap" defaultValue={record.name} placeholder="cth. Budi Santoso" required />
          <Input
            name="username"
            label="Username"
            tip="Dipakai untuk login selain email. Tidak bisa diubah sendiri oleh user."
            defaultValue={record.username}
            placeholder="cth. budi_santoso"
            hint="Hanya huruf, angka, tanda - dan _ (tanpa spasi)."
            required
          />
          <Input name="email" type="email" label="Email" defaultValue={record.email} placeholder="budi@perusahaan.com" required />
          <Input name="phone" label="No. Telepon" defaultValue={record.phone} placeholder="08xxxxxxxxxx" />
        </FormSection>

        <FormSection title="Password" description={isNew ? undefined : "Kosongkan jika tidak ingin mengubah password."}>
          <Input
            name="password"
            type="password"
            label="Password"
            tip="Saat mengubah user, kosongkan bila password tidak ingin diganti."
            hint="Minimal 8 karakter, kombinasi huruf & angka."
            required={isNew}
            inputProps={{ autoComplete: "new-password" }}
          />
          <Input name="password_confirmation" type="password" label="Konfirmasi Password" required={isNew} inputProps={{ autoComplete: "new-password" }} />
        </FormSection>

        {data.is_self ? (
          <div className="flex items-start gap-3 rounded-xl bg-sky-50 p-4 text-sm text-sky-800 ring-1 ring-sky-200" data-testid="self-notice">
            <InformationCircleIcon className="size-5 shrink-0" />
            Anda sedang mengedit akun sendiri. Status, role, permission, akses gudang, dan akses toko tidak bisa diubah sendiri untuk mencegah akun terkunci.
          </div>
        ) : (
          <>
            <div className="card flex items-center justify-between gap-4 p-6">
              <div className="flex items-start gap-3">
                <PowerIcon className="size-6 shrink-0 text-slate-400" />
                <div>
                  <p className="font-semibold text-slate-900">Status Akun</p>
                  <p className="text-sm text-slate-500">Akun nonaktif tidak bisa login ke sistem.</p>
                </div>
              </div>
              <Switch name="is_active" checked={active} onChange={setActive} label="" />
            </div>

            <div className="card">
              <div className="border-b border-slate-100 px-5 py-3">
                <h2 className="text-base font-semibold text-slate-900">Role</h2>
                <p className="mt-0.5 text-sm text-slate-500">User otomatis mendapatkan semua permission dari role yang dipilih.</p>
              </div>
              <div className="space-y-3 p-5">
                <GroupErrors prefix="roles" />
                {data.roles.length === 0 ? (
                  <p className="text-sm text-slate-500">Belum ada role yang dapat Anda berikan.</p>
                ) : (
                  <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {data.roles.map((role) => (
                      <CheckCard
                        key={role.id}
                        name="roles[]"
                        value={role.id}
                        checked={roles.includes(role.id)}
                        onChange={(on) => setRoles((r) => toggleIn(r, role.id, on))}
                        title={role.name}
                        subtitle={role.is_super_admin ? "Akses penuh ke semua fitur" : `${role.permissions.length} permission`}
                        testId="role-card"
                      />
                    ))}
                  </div>
                )}
              </div>
            </div>

            <div className="card">
              <div className="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-3">
                <div>
                  <h2 className="text-base font-semibold text-slate-900">Akses Gudang</h2>
                  <p className="mt-0.5 text-sm text-slate-500">User hanya bisa melihat & mengelola data dari gudang yang dipilih.</p>
                </div>
                {data.can_grant_all_warehouses ? (
                  <Switch name="all_warehouses" checked={allWarehouses} onChange={setAllWarehouses} label="Semua gudang" />
                ) : (
                  <input type="hidden" name="all_warehouses" value="0" />
                )}
              </div>
              <div className="space-y-3 p-5">
                {allWarehouses ? (
                  <p className="text-sm text-slate-500">User bisa mengakses semua gudang, termasuk gudang yang ditambahkan nanti.</p>
                ) : (
                  <>
                    <GroupErrors prefix="all_warehouses" />
                    <GroupErrors prefix="warehouses" />
                    {data.warehouses.length === 0 ? (
                      <p className="text-sm text-slate-500">Belum ada gudang yang dapat Anda berikan.</p>
                    ) : (
                      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {data.warehouses.map((w) => (
                          <CheckCard
                            key={w.id}
                            name="warehouses[]"
                            value={w.id}
                            checked={warehouses.includes(w.id)}
                            onChange={(on) => setWarehouses((l) => toggleIn(l, w.id, on))}
                            title={`${w.code} · ${w.name}`}
                            subtitle={w.is_active === false ? "Nonaktif" : undefined}
                            testId="warehouse-card"
                          />
                        ))}
                      </div>
                    )}
                  </>
                )}
              </div>
            </div>

            <div className="card">
              <div className="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-3">
                <div>
                  <h2 className="text-base font-semibold text-slate-900">Akses Toko</h2>
                  <p className="mt-0.5 text-sm text-slate-500">Batasi toko marketplace yang bisa dilihat user. Toko tetap harus berada di gudang yang diakses user.</p>
                </div>
                {data.can_grant_all_shops ? <Switch name="all_shops" checked={allShops} onChange={setAllShops} label="Semua toko" /> : <input type="hidden" name="all_shops" value="0" />}
              </div>
              <div className="space-y-3 p-5">
                {allShops ? (
                  <p className="text-sm text-slate-500">User bisa mengakses semua toko di gudang yang diakses, termasuk toko yang dihubungkan nanti.</p>
                ) : (
                  <>
                    <GroupErrors prefix="all_shops" />
                    <GroupErrors prefix="shops" />
                    {data.shops.length === 0 ? (
                      <p className="text-sm text-slate-500">Belum ada toko marketplace yang dapat Anda berikan.</p>
                    ) : (
                      <>
                        {!allWarehouses && shops.length === 0 && warehouses.length === 0 && <p className="text-sm text-slate-500">Pilih gudang terlebih dahulu untuk melihat tokonya.</p>}
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                          {data.shops
                            .filter((s) => warehouseAllowed(s.warehouse_id))
                            .map((s) => (
                              <CheckCard
                                key={s.key}
                                name="shops[]"
                                value={s.key}
                                checked={shops.includes(s.key)}
                                onChange={(on) => setShops((l) => toggleIn(l, s.key, on))}
                                title={s.name}
                                subtitle={`${s.platform === "shopee" ? "Shopee" : "TikTok Shop"} · ${s.warehouse ?? "Belum ada gudang"}${s.is_active ? "" : " · Nonaktif"}`}
                                testId="shop-card"
                              />
                            ))}
                        </div>
                        <p className="text-xs text-slate-500">
                          Toko yang tidak terlihat di daftar hanya muncul bila gudangnya dipilih di Akses Gudang. Jika tidak ada toko yang dicentang, user tidak melihat toko dan pesanan marketplace
                          mana pun.
                        </p>
                      </>
                    )}
                  </>
                )}
              </div>
            </div>

            <div className="card">
              <button
                type="button"
                className="flex w-full items-center justify-between gap-4 px-5 py-3 text-left"
                onClick={() => setPermissionsOpen((o) => !o)}
                aria-expanded={permissionsOpen}
                data-testid="toggle-permissions"
              >
                <span>
                  <span className="flex items-center gap-2 font-semibold text-slate-900">
                    <KeyIcon className="size-5 text-slate-400" /> Permission Tambahan
                    <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500">opsional</span>
                  </span>
                  <span className="mt-0.5 block text-sm text-slate-500">Berikan akses khusus untuk user ini di luar permission dari role.</span>
                </span>
                <ChevronDownIcon className={clsx("size-5 shrink-0 text-slate-400 transition", permissionsOpen && "rotate-180")} />
              </button>
              <div className={clsx("border-t border-slate-100 p-5", !permissionsOpen && "hidden")}>
                <div className="mb-3">
                  <GroupErrors prefix="permissions" />
                </div>
                <PermissionMatrix groups={data.permission_groups} selected={record.permissions} inherited={fromRole} />
              </div>
            </div>
          </>
        )}
      </div>
    </ResourceForm>
  );
}
