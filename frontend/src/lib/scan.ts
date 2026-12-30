"use client";

import { useEffect, useRef, type RefObject } from "react";

/*
 * Padanan resources/js/scan-code.js + scan.js untuk halaman Next.js.
 * QR label bin berisi tautan halaman bin ({APP_URL}/b/{kode}) QR label koli tautan halaman koli ({APP_URL}/k/{kode}), dan QR surat jalan tautan transfer ({APP_URL}/t/{nomor}); hasil scan dinormalkan jadi kodenya.
 */
const BIN_LINK = /^https?:\/\/[^/\s]+\/(?:b|k|t)\/([^/?#\s]+)\/?(?:[?#].*)?$/i;

export function normalizeScanCode(raw: string | null | undefined): string {
  const value = String(raw ?? "").trim();
  const match = value.match(BIN_LINK);
  if (!match) return value;

  try {
    return decodeURIComponent(match[1]).trim();
  } catch {
    return match[1];
  }
}

const SCANNER_GAP = 50; // ms antar karakter; lebih cepat = scanner
const SCANNER_IDLE = 150; // ms diam setelah burst scanner
const TYPING_IDLE = 1000; // ms diam setelah ketikan manual
const MIN_LENGTH = 3;

/**
 * Kolom scan yang terkirim sendiri tanpa Enter / klik. Scanner mengetik sangat cepat, jadi begitu
 * ketikan cepat berhenti sebentar kodenya langsung dikirim; ketikan manual dikirim setelah jeda lebih
 * lama. Bila scanner tetap mengirim Enter, Enter itu yang dipakai (tidak dobel).
 * `onScan` menerima kode yang sudah dinormalkan; kolom dikosongkan oleh pemanggil.
 */
export function useAutoScan(ref: RefObject<HTMLInputElement | null>, onScan: (code: string) => void) {
  const handler = useRef(onScan);
  useEffect(() => {
    handler.current = onScan;
  });

  useEffect(() => {
    const input = ref.current;
    if (!input) return;
    let timer: ReturnType<typeof setTimeout> | null = null;
    let last = 0;
    let fast = true;

    const fire = () => {
      const code = normalizeScanCode(input.value);
      if (code.length < MIN_LENGTH) return;
      handler.current(code);
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key !== "Enter") return;
      event.preventDefault();
      if (timer) clearTimeout(timer);
      fast = true;
      last = 0;
      fire();
    };
    const onInput = () => {
      const now = performance.now();
      if (last && now - last > SCANNER_GAP) fast = false;
      if (input.value === "") fast = true;
      last = now;

      if (timer) clearTimeout(timer);
      timer = setTimeout(
        () => {
          fire();
          fast = true;
          last = 0;
        },
        fast && input.value.length > 1 ? SCANNER_IDLE : TYPING_IDLE,
      );
    };

    input.addEventListener("keydown", onKeyDown);
    input.addEventListener("input", onInput);

    return () => {
      if (timer) clearTimeout(timer);
      input.removeEventListener("keydown", onKeyDown);
      input.removeEventListener("input", onInput);
    };
  }, [ref]);
}

/** Bunyi singkat: nada tinggi untuk scan cocok, nada rendah panjang untuk salah. */
export function beep(good: boolean) {
  try {
    const Ctx = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
    if (!Ctx) return;
    const ctx = new Ctx();
    const osc = ctx.createOscillator();
    osc.frequency.value = good ? 880 : 220;
    osc.connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + (good ? 0.08 : 0.35));
  } catch {}
}
