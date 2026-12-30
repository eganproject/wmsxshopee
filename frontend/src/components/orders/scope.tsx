"use client";

import { createContext, useContext } from "react";

/**
 * Cakupan halaman daftar pesanan: halaman Pesanan biasa (/pesanan) atau Penjualan Manual
 * (/pesanan/manual, platform=manual & jenis penjualan terkunci). Semua tautan filter/tab
 * memakai `base` supaya tetap di halaman yang sama.
 */
export type OrdersScope = { base: string; manual: boolean };

const DEFAULT_SCOPE: OrdersScope = { base: "/pesanan", manual: false };

const OrdersScopeContext = createContext<OrdersScope>(DEFAULT_SCOPE);

export const OrdersScopeProvider = OrdersScopeContext.Provider;

export function useOrdersScope(): OrdersScope {
  return useContext(OrdersScopeContext);
}
