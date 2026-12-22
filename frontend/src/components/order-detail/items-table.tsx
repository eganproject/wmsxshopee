import clsx from "clsx";
import { GiftIcon } from "@heroicons/react/24/outline";
import type { OrderDetail, OrderDetailItem } from "@/lib/types";
import { money, num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";

/** Tabel barang pesanan dengan isi paket menjorok, stok tersedia (draft), bin picking, dan total. */
export function ItemsTable({ items }: { items: OrderDetail["items"] }) {
  const extraCols = (items.show_availability ? 1 : 0) + (items.show_picks ? 1 : 0);

  return (
    <div className="card">
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm" data-testid="items-table">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className="h-8 px-4 py-0 font-normal">#</th>
              <th className="h-8 px-4 py-0 font-normal">SKU</th>
              <th className="h-8 px-4 py-0 font-normal">Produk / Varian</th>
              <th className="h-8 px-4 py-0 text-right font-normal">Jumlah</th>
              {items.show_availability && (
                <th className="h-8 px-4 py-0 text-right font-normal">
                  Stok{" "}
                  <span className="whitespace-nowrap">
                    Tersedia <Hint text="Stok tersedia di gudang pengirim untuk barang ini. Bila kurang dari jumlah dipesan, pesanan belum bisa dikonfirmasi." />
                  </span>
                </th>
              )}
              {items.show_picks && (
                <th className="h-8 px-4 py-0 font-normal">
                  Diambil <span className="whitespace-nowrap">dari <Hint text="Bin tempat barang diambil saat picking, beserta jumlahnya." /></span>
                </th>
              )}
              <th className="h-8 px-4 py-0 text-right font-normal">Harga</th>
              <th className="h-8 px-4 py-0 text-right font-normal">Subtotal</th>
              <th className="h-8 px-4 py-0 font-normal">Keterangan</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {items.rows.map((row) => (
              <Row key={row.key} row={row} showAvailability={items.show_availability} showPicks={items.show_picks} />
            ))}
          </tbody>
          <tfoot className="border-t border-slate-200 bg-slate-50 text-[13px]">
            <tr>
              <td colSpan={3} className="px-4 py-2 text-right text-slate-500">
                Total barang
              </td>
              <td className="px-4 py-2 text-right font-semibold tabular-nums text-slate-900">{num(items.total_qty)}</td>
              <td colSpan={extraCols + 1} className="px-4 py-2 text-right text-slate-500">
                Subtotal
              </td>
              <td className="px-4 py-2 text-right font-medium tabular-nums text-slate-700">{money(items.subtotal)}</td>
              <td />
            </tr>
            {items.discount > 0 && (
              <tr>
                <td colSpan={extraCols + 5} className="px-4 py-1 text-right text-slate-500">
                  Diskon
                </td>
                <td className="px-4 py-1 text-right tabular-nums text-rose-600">-{money(items.discount)}</td>
                <td />
              </tr>
            )}
            <tr>
              <td colSpan={extraCols + 5} className="px-4 py-1 text-right text-slate-500">
                Ongkir
              </td>
              <td className="px-4 py-1 text-right tabular-nums text-slate-700">{money(items.shipping_fee)}</td>
              <td />
            </tr>
            <tr>
              <td colSpan={extraCols + 5} className="px-4 py-2 text-right text-slate-500">
                Total Pesanan
              </td>
              <td className="px-4 py-2 text-right font-semibold tabular-nums text-slate-900" data-testid="grand-total">
                {money(items.grand_total)}
              </td>
              <td />
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  );
}

function Row({ row, showAvailability, showPicks }: { row: OrderDetailItem; showAvailability: boolean; showPicks: boolean }) {
  const component = row.kind === "component";
  const bundle = row.kind === "bundle";

  return (
    <tr className={clsx(bundle && "bg-slate-50/60")} data-kind={row.kind}>
      <td className="px-4 py-2.5 text-slate-400">{row.number ?? ""}</td>
      <td className={clsx("py-2.5 pr-4 font-mono font-medium text-slate-900", component ? "pl-8" : "pl-4")}>
        {component && <span className="text-slate-300">└</span>} {row.sku}
      </td>
      <td className="px-4 py-2.5">
        <p className="flex items-center gap-1.5 font-medium text-slate-900">
          {row.product}
          {bundle && (
            <span className="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 text-[11px] font-medium text-violet-700">
              <GiftIcon className="size-3" /> Paket
            </span>
          )}
        </p>
        {row.variant && <p className="text-xs text-slate-500">{row.variant}</p>}
      </td>
      <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-slate-900">
        {num(row.qty)} <span className="text-xs font-normal text-slate-500">{row.unit}</span>
        {component && <p className="text-xs font-normal text-slate-400">{row.per_bundle} per paket</p>}
      </td>
      {showAvailability && (
        <td className={clsx("px-4 py-2.5 text-right tabular-nums", row.short ? "font-medium text-rose-600" : "text-slate-600")} title={bundle ? "Jumlah paket yang bisa dipenuhi dari stok tersedia barang isinya." : undefined}>
          {num(row.available)}
          {bundle && <span className="text-xs font-normal"> paket</span>}
        </td>
      )}
      {showPicks && (
        <td className="px-4 py-2.5">
          {row.picks.map((pick, i) => (
            <p key={i} className="text-xs whitespace-nowrap">
              <span className={clsx(pick.location ? "font-mono text-slate-700" : "text-slate-400")}>{pick.location ?? "Tanpa bin"}</span>{" "}
              <span className="text-slate-500">× {pick.qty}</span>
            </p>
          ))}
        </td>
      )}
      {component ? (
        <>
          <td className="px-4 py-2.5 text-right text-slate-400">—</td>
          <td className="px-4 py-2.5 text-right text-slate-400">—</td>
          <td className="px-4 py-2.5 text-xs text-slate-400">Isi paket</td>
        </>
      ) : (
        <>
          <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">{money(row.price)}</td>
          <td className="px-4 py-2.5 text-right tabular-nums text-slate-900">{money(row.subtotal)}</td>
          <td className="px-4 py-2.5 text-slate-600">{row.notes ?? "—"}</td>
        </>
      )}
    </tr>
  );
}
