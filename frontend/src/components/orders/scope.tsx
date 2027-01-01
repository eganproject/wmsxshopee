"use client";

import { createContext, useContext } from "react";

/**
 * Cakupan halaman daftar pesanan: jalur dasar yang dipakai semua tautan filter/tab supaya
 * tetap di halaman yang sama (saat ini hanya /pesanan).
 */
export type OrdersScope = { base: string };

const DEFAULT_SCOPE: OrdersScope = { base: "/pesanan" };

const OrdersScopeContext = createContext<OrdersScope>(DEFAULT_SCOPE);

export const OrdersScopeProvider = OrdersScopeContext.Provider;

export function useOrdersScope(): OrdersScope {
  return useContext(OrdersScopeContext);
}
