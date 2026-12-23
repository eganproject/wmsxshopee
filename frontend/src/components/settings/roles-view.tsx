"use client";

import { PencilSquareIcon, PlusIcon, ShieldCheckIcon, ShieldExclamationIcon, UserGroupIcon } from "@heroicons/react/24/outline";
import clsx from "clsx";
import type { RoleForm, RolesPage } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";
import { DeleteButton } from "@/components/master/list-tools";
import { FormSection, GroupErrors, Input, ResourceForm } from "@/components/forms/resource-form";
import { PermissionMatrix } from "./permission-matrix";
import { SettingsPageHead } from "./settings-shared";

export const ROLES_PATH = "/pengaturan/role";

/** Role & Permission (padanan admin/roles/index.blade.php): kartu per role. */
export function RolesView({ data }: { data: RolesPage }) {
  const { can } = data;

  return (
    <>
      <SettingsPageHead title="Role & Permission" description="Kelompokkan hak akses ke dalam role, lalu berikan ke user." icon={ShieldCheckIcon}>
        {can.create && (
          <AppLink href={data.urls.create} className="btn-primary" data-testid="create-role">
            <PlusIcon className="size-5" /> Buat Role
          </AppLink>
        )}
      </SettingsPageHead>
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {data.rows.map((role) => {
          const pct = data.total_permissions ? Math.round((role.permissions_count / data.total_permissions) * 100) : 0;

          return (
            <div key={role.id} className="card flex flex-col p-5" data-testid="role-row">
              <div className="flex items-start justify-between gap-3">
                <div className="flex items-center gap-3">
                  <span className={clsx("flex size-9 items-center justify-center rounded-lg", role.is_super_admin ? "bg-slate-900 text-white" : "bg-slate-100 text-slate-600")}>
                    {role.is_super_admin ? <ShieldExclamationIcon className="size-5" /> : <ShieldCheckIcon className="size-5" />}
                  </span>
                  <div>
                    <h3 className="font-semibold text-slate-900">{role.name}</h3>
                    <p className="text-xs text-slate-500">{role.is_super_admin ? "Akses penuh (otomatis)" : `${role.permissions_count} dari ${data.total_permissions} permission`}</p>
                  </div>
                </div>
                {!role.is_super_admin && (
                  <div className="flex gap-1">
                    {can.edit && (
                      <AppLink href={role.edit_url} className="btn-icon" title="Edit">
                        <PencilSquareIcon className="size-5" />
                      </AppLink>
                    )}
                    {can.delete && <DeleteButton url={`/api/admin/roles/${role.id}`} title="Hapus role?" message={`Role ${role.name} akan dihapus permanen.`} />}
                  </div>
                )}
              </div>
              {!role.is_super_admin && (
                <div className="mt-5">
                  <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                    <div className="h-full rounded-full bg-violet-500" style={{ width: `${pct}%` }}></div>
                  </div>
                </div>
              )}
              <div className="min-h-5 flex-1"></div>
              <div className="flex items-center gap-2 border-t border-slate-100 pt-4 text-sm text-slate-500">
                <UserGroupIcon className="size-5 text-slate-400" />
                {role.users_count} user
                {can.users && (
                  <AppLink href={role.users_url} className="ml-auto text-sm text-slate-600 hover:text-slate-900">
                    Lihat user
                  </AppLink>
                )}
              </div>
            </div>
          );
        })}
      </div>
    </>
  );
}

/** Form role (padanan admin/roles/_form.blade.php). */
export function RoleFormView({ data }: { data: RoleForm }) {
  const isNew = data.record.id === null;

  return (
    <ResourceForm
      action={data.urls.submit}
      method={isNew ? "POST" : "PUT"}
      back={data.urls.back}
      submitLabel={isNew ? "Simpan Role" : "Simpan Perubahan"}
      title={isNew ? "Simpan role" : "Simpan perubahan"}
      width="max-w-4xl"
    >
      <div className="space-y-6">
        <FormSection title="Nama Role" cols={1}>
          <Input
            name="name"
            label="Nama Role"
            tip="Nama kelompok hak akses, misalnya Staff Packing atau Admin Toko. Satu user bisa punya beberapa role."
            defaultValue={data.record.name}
            placeholder="cth. Staff Packing"
            required
          />
        </FormSection>
        <div className="card">
          <div className="border-b border-slate-100 px-5 py-3">
            <h2 className="text-base font-semibold text-slate-900">Permission</h2>
            <p className="mt-0.5 text-sm text-slate-500">Centang hak akses yang dimiliki role ini.</p>
          </div>
          <div className="space-y-3 p-5">
            <GroupErrors prefix="permissions" />
            <PermissionMatrix groups={data.permission_groups} selected={data.record.permissions} />
          </div>
        </div>
      </div>
    </ResourceForm>
  );
}
