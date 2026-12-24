import { useSyncExternalStore } from "react";

const noop = () => () => {};

/** true hanya setelah komponen dirender di browser (false saat SSR & hidrasi pertama). */
export function useMounted(): boolean {
  return useSyncExternalStore(
    noop,
    () => true,
    () => false,
  );
}
