/** Angka gaya Indonesia: 12.345 */
export function num(value: number | null | undefined): string {
  return new Intl.NumberFormat("id-ID", { maximumFractionDigits: 0 }).format(Math.trunc(value ?? 0));
}
