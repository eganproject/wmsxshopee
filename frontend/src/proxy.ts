import { NextResponse } from "next/server";
import type { NextRequest } from "next/server";

/**
 * Menyimpan path yang diminta di header supaya layout server bisa mengarahkan ke
 * halaman login Laravel dengan ?redirect= kembali ke halaman ini bila sesi habis.
 */
export function proxy(request: NextRequest) {
  const headers = new Headers(request.headers);
  headers.set("x-optima-path", request.nextUrl.basePath + request.nextUrl.pathname + request.nextUrl.search);

  return NextResponse.next({ request: { headers } });
}

export const config = {
  matcher: ["/((?!_next/static|_next/image|favicon.ico).*)"],
};
