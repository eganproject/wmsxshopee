import clsx from "clsx";
import { BanknotesIcon, CheckCircleIcon } from "@heroicons/react/24/outline";
import type { OrderDetail } from "@/lib/types";
import { money, signedMoney } from "@/lib/format";

/** Rincian Pendapatan Shopee (escrow): potongan per bagian, harga per produk, biaya ditanggung Shopee. */
export function ShopeeIncomeCard({ income }: { income: NonNullable<OrderDetail["shopee_income"]> }) {
  return (
    <div className="card mt-6" data-testid="shopee-income">
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
        <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
          <BanknotesIcon className="size-5 text-slate-400" /> Rincian Pendapatan Shopee
        </h2>
        {income.final ? (
          <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">
            <CheckCircleIcon className="size-4" /> Final
          </span>
        ) : (
          <span className="cursor-help rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700" title="Angka dari Shopee masih bisa berubah sampai pesanan berstatus Selesai, misalnya karena voucher, ongkir aktual atau retur.">
            Perkiraan
          </span>
        )}
      </div>

      <div className="grid gap-6 p-5 lg:grid-cols-2">
        <div className="space-y-4 text-sm">
          {income.sections.map((section) => (
            <div key={section.title}>
              <p className="mb-1 text-xs font-medium tracking-wide text-slate-500 uppercase">{section.title}</p>
              {section.rows.map((row) => (
                <div key={row.label} className="flex justify-between gap-4 py-0.5">
                  <span className="text-slate-600">{row.label}</span>
                  <span className={clsx("tabular-nums", row.amount < 0 ? "text-rose-600" : "text-slate-800")}>{signedMoney(row.amount)}</span>
                </div>
              ))}
            </div>
          ))}
          <div className="flex items-center justify-between gap-4 border-t border-slate-200 pt-3">
            <span className="font-medium text-slate-900">Dana diterima penjual</span>
            <span className="text-lg font-semibold tabular-nums text-emerald-600">{money(income.escrow)}</span>
          </div>
          <p className="text-xs text-slate-400">
            Angka dari Shopee (escrow). Total biaya Shopee {money(income.fees)}.{income.synced_at ? ` Diperbarui ${income.synced_at}.` : ""}
          </p>
        </div>

        <div className="space-y-4 text-sm">
          {income.items.length > 0 && (
            <div>
              <p className="mb-1 text-xs font-medium tracking-wide text-slate-500 uppercase">Harga per produk</p>
              <table className="min-w-full">
                <thead className="text-left text-xs text-slate-500">
                  <tr>
                    <th className="py-1 font-normal">Produk</th>
                    <th className="py-1 text-right font-normal">Qty</th>
                    <th className="py-1 text-right font-normal">Harga asli</th>
                    <th className="py-1 text-right font-normal">Setelah diskon</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {income.items.map((item, i) => (
                    <tr key={i}>
                      <td className="py-1.5 pr-2">
                        <p className="text-slate-800">{item.name}</p>
                        <p className="font-mono text-xs text-slate-400">
                          {item.sku}
                          {item.model ? ` · ${item.model}` : ""}
                        </p>
                        {item.voucher > 0 && <p className="text-xs text-slate-400">Voucher {money(item.voucher)}</p>}
                      </td>
                      <td className="py-1.5 text-right tabular-nums text-slate-700">{item.qty}</td>
                      <td className={clsx("py-1.5 text-right tabular-nums text-slate-500", item.discounted_price < item.original_price && "line-through")}>{money(item.original_price)}</td>
                      <td className="py-1.5 text-right tabular-nums text-slate-800">{money(item.discounted_price)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {income.funded.length > 0 && (
            <div>
              <p className="mb-1 text-xs font-medium tracking-wide text-slate-500 uppercase">Ditanggung Shopee (tidak memotong pendapatan)</p>
              {income.funded.map((row) => (
                <div key={row.label} className="flex justify-between gap-4 py-0.5">
                  <span className="text-slate-600">{row.label}</span>
                  <span className="tabular-nums text-slate-800">{money(row.amount)}</span>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

/** Rincian Pembayaran TikTok dari data pembayaran pesanan. */
export function TiktokPaymentCard({ payment }: { payment: NonNullable<OrderDetail["tiktok_payment"]> }) {
  return (
    <div className="card mt-6" data-testid="tiktok-payment">
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
        <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
          <BanknotesIcon className="size-5 text-slate-400" /> Rincian Pembayaran TikTok
        </h2>
        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{payment.currency}</span>
      </div>
      <div className="max-w-xl space-y-0.5 p-5 text-sm">
        {payment.rows.map((row) => (
          <div key={row.label} className={clsx("flex justify-between gap-4 py-0.5", row.total && "border-t border-slate-100 pt-1.5 font-medium")}>
            <span className="text-slate-600">{row.label}</span>
            <span className={clsx("tabular-nums", row.amount < 0 ? "text-rose-600" : "text-slate-800")}>{signedMoney(row.amount)}</span>
          </div>
        ))}
        <p className="pt-2 text-xs text-slate-400">Dari data pembayaran pesanan TikTok. Potongan komisi &amp; biaya TikTok (settlement) belum ditarik.</p>
      </div>
    </div>
  );
}
