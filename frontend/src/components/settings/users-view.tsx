"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { BuildingOffice2Icon, BuildingStorefrontIcon, LockClosedIcon, NoSymbolIcon, PowerIcon, ShieldCheckIcon, UserPlusIcon, UsersIcon } from "@heroicons/react/24/outline";
import type { MasterResult, UserRow, UsersPage } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { clientApi } from "@/lib/client-api";
import { AppLink } from "@/components/ui/app-link";
import { Avatar } from "@/components/avatar";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { useToast } from "@/components/ui/toast";
import { DeleteButton, EditLink, ListFilters, ListFooter, StatusSelect } from "@/components/master/list-tools";
import { SettingsPageHead } from "./settings-shared";
import { SelectInput } from "@/components/ui/select-input";

export const USERS_PATH = "/pengaturan/pengguna";
const th = "h-8 px-4 py-0 font-normal";

function Chip({ icon: Icon, children }: { icon: typeof ShieldCheckIcon; children: string }) {
  return (
    <span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">
      <Icon className="size-3.5" /> {children}
    </span>
  );
}

/** Manajemen User (padanan admin/users/index.blade.php). */
export function UsersView({ data }: { data: UsersPage }) {
  const { query, can } = data;

  return (
    <>
      <SettingsPageHead title="Manajemen User" description="Kelola akun dan hak akses setiap pengguna." icon={UsersIcon}>
        {can.create && (
          <AppLink href={data.urls.create} className="btn-primary" data-testid="create-user">
            <UserPlusIcon className="size-5" /> Buat Akun
          </AppLink>
        )}
      </SettingsPageHead>
      <div className="card">
        <ListFilters path={USERS_PATH} search={query.search ?? ""} placeholder="Cari nama, username, atau email..." filtered={data.filtered}>
          <SelectInput name="role" defaultValue={query.role ?? ""} className="form-input md:w-48" aria-label="Role">
            <option value="">Semua role</option>
            {data.roles.map((r) => (
              <option key={r.value} value={r.value}>
                {r.label}
              </option>
            ))}
          </SelectInput>
          <StatusSelect
            value={query.status ?? ""}
            options={[
              { value: "active", label: "Aktif" },
              { value: "inactive", label: "Nonaktif" },
            ]}
          />
        </ListFilters>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>User</th>
                <th className={th}>
                  <span className="whitespace-nowrap">
                    Role <Hint text="Kelompok hak akses user. Menentukan menu dan tombol apa saja yang bisa dipakai." />
                  </span>
                </th>
                <th className={th}>
                  <span className="whitespace-nowrap">
                    Gudang <Hint text="Gudang yang datanya bisa dilihat dan dikelola user ini." />
                  </span>
                </th>
                <th className={th}>
                  <span className="whitespace-nowrap">
                    Toko <Hint text="Toko marketplace yang bisa dilihat user ini. Toko tetap harus berada di gudang yang diakses." />
                  </span>
                </th>
                <th className={th}>
                  <span className="whitespace-nowrap">
                    Status <Hint text="Nonaktif berarti user tidak bisa login, tapi riwayat aktivitasnya tetap tersimpan." />
                  </span>
                </th>
                <th className={th}>Login Terakhir</th>
                <th className={`${th} text-right`}>Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.map((user) => (
                <UserRowView key={user.id} user={user} can={can} />
              ))}
              {data.rows.length === 0 && <EmptyState colSpan={7} icon={UsersIcon} title="Belum ada user" description="Tambahkan user untuk tim gudang Anda." />}
            </tbody>
          </table>
        </div>
        {data.pagination.last_page > 1 && (
          <ListFooter>
            <Pagination
              {...data.pagination}
              current={data.pagination.current_page}
              last={data.pagination.last_page}
              href={(p) => `${USERS_PATH}${withQuery(query, { page: p > 1 ? String(p) : null })}`}
            />
          </ListFooter>
        )}
      </div>
    </>
  );
}

function UserRowView({ user, can }: { user: UserRow; can: UsersPage["can"] }) {
  const router = useRouter();
  const toast = useToast();
  const [confirm, setConfirm] = useState<ConfirmOptions | null>(null);
  const [busy, setBusy] = useState(false);
  const [, startTransition] = useTransition();

  const toggleStatus = async () => {
    setBusy(true);
    try {
      const result = await clientApi<MasterResult>(`/api/admin/users/${user.id}/status`, { method: "PATCH" });
      toast.push(result.type, result.message);
      startTransition(() => router.refresh());
    } catch (e) {
      toast.push("error", e instanceof Error ? e.message : "Aksi gagal.");
    } finally {
      setBusy(false);
      setConfirm(null);
    }
  };

  return (
    <tr className="hover:bg-slate-50/60" data-testid="user-row">
      <td className="px-4 py-2.5">
        <div className="flex items-center gap-3">
          <Avatar user={user} className="size-10 text-sm" />
          <div className="min-w-0">
            <p className="flex items-center gap-1.5 font-medium text-slate-900">
              {user.name}
              {user.is_self && <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-500 uppercase">Anda</span>}
            </p>
            <p className="truncate text-xs text-slate-500">
              @{user.username} · {user.email}
            </p>
          </div>
        </div>
      </td>
      <td className="px-4 py-2.5">
        <div className="flex flex-wrap gap-1.5">
          {user.roles.length ? (
            user.roles.map((r) => (
              <Chip key={r} icon={ShieldCheckIcon}>
                {r}
              </Chip>
            ))
          ) : (
            <span className="text-xs text-slate-400">—</span>
          )}
        </div>
      </td>
      <td className="px-4 py-2.5">
        {user.all_warehouses ? (
          <span className="text-xs text-slate-500">Semua gudang</span>
        ) : user.warehouses.length ? (
          <div className="flex flex-wrap gap-1.5">
            {user.warehouses.map((w) => (
              <Chip key={w} icon={BuildingOffice2Icon}>
                {w}
              </Chip>
            ))}
          </div>
        ) : (
          <span className="text-xs text-rose-600">Belum ada gudang</span>
        )}
      </td>
      <td className="px-4 py-2.5">
        {user.all_shops ? (
          <span className="text-xs text-slate-500">Semua toko</span>
        ) : user.shops.length ? (
          <div className="flex flex-wrap gap-1.5">
            {user.shops.map((s) => (
              <Chip key={s} icon={BuildingStorefrontIcon}>
                {s}
              </Chip>
            ))}
          </div>
        ) : (
          <span className="text-xs text-rose-600">Belum ada toko</span>
        )}
      </td>
      <td className="px-4 py-2.5">
        <span className={clsx("inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium", user.is_active ? "bg-emerald-50 text-emerald-700" : "bg-slate-100 text-slate-600")}>
          <span className={clsx("size-1.5 rounded-full", user.is_active ? "bg-emerald-500" : "bg-slate-400")}></span> {user.is_active ? "Aktif" : "Nonaktif"}
        </span>
      </td>
      <td className="px-4 py-2.5 whitespace-nowrap text-slate-500">{user.last_login_human ?? "Belum pernah"}</td>
      <td className="px-4 py-2.5">
        <div className="flex items-center justify-end gap-1">
          {user.manageable ? (
            <>
              {can.edit && <EditLink href={user.edit_url} />}
              {can.edit && !user.is_self && (
                <button
                  type="button"
                  className={clsx("btn-icon", user.is_active ? "hover:text-amber-600" : "hover:text-emerald-600")}
                  title={user.is_active ? "Nonaktifkan" : "Aktifkan"}
                  disabled={busy}
                  data-testid="toggle-status"
                  onClick={() =>
                    setConfirm({
                      title: user.is_active ? "Nonaktifkan akun?" : "Aktifkan akun?",
                      message: user.is_active ? `${user.name} tidak akan bisa login sampai diaktifkan kembali.` : `${user.name} akan bisa login kembali.`,
                      confirmText: user.is_active ? "Nonaktifkan" : "Aktifkan",
                      variant: "warning",
                    })
                  }
                >
                  {user.is_active ? <NoSymbolIcon className="size-5" /> : <PowerIcon className="size-5" />}
                </button>
              )}
              {can.delete && !user.is_self && (
                <DeleteButton url={`/api/admin/users/${user.id}`} title="Hapus akun?" message={`Akun ${user.name} akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.`} />
              )}
            </>
          ) : (
            <span className="inline-flex items-center gap-1 text-xs text-slate-400" title="Hak akses user ini melebihi akses Anda">
              <LockClosedIcon className="size-4" /> Terkunci
            </span>
          )}
        </div>
        <ConfirmDialog options={confirm} busy={busy} onConfirm={toggleStatus} onCancel={() => !busy && setConfirm(null)} />
      </td>
    </tr>
  );
}
