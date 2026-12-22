/** Angka gaya Indonesia: 12.345 */
export function num(value: number | null | undefined): string {
  return new Intl.NumberFormat("id-ID", { maximumFractionDigits: 0 }).format(Math.trunc(value ?? 0));
}

/** Rupiah tanpa desimal: Rp 12.345 (sama dengan $money di Blade). */
export function money(value: number | null | undefined): string {
  return `Rp ${num(value)}`;
}

/** Nilai bertanda untuk rincian pendapatan: − Rp 1.000 bila negatif. */
export function signedMoney(value: number): string {
  return (value < 0 ? "− " : "") + money(Math.abs(value));
}
