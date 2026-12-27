"use client";

/*
 * Ucapan singkat lewat Web Speech API (speechSynthesis), dipakai halaman scan supaya petugas
 * tahu hasilnya tanpa melihat layar (mis. nama ekspedisi saat serah terima).
 * Browser tanpa speechSynthesis diam saja; ucapan sebelumnya dipotong supaya scan beruntun tidak antre.
 */
export const VOICE_KEY = "handover-voice"; // "off" = suara dimatikan; selain itu nyala

export function canSpeak(): boolean {
  return typeof window !== "undefined" && "speechSynthesis" in window && typeof SpeechSynthesisUtterance !== "undefined";
}

export function speak(text: string | null | undefined, lang = "id-ID") {
  const value = String(text ?? "").trim();
  if (!value || !canSpeak()) return;
  try {
    const synth = window.speechSynthesis;
    synth.cancel();
    const utterance = new SpeechSynthesisUtterance(value);
    utterance.lang = lang;
    utterance.rate = 1.05;
    // Pilih suara Indonesia bila ada; kalau tidak, biarkan browser memilih dari `lang`.
    const voice = synth.getVoices().find((v) => v.lang.replace("_", "-").toLowerCase().startsWith("id"));
    if (voice) utterance.voice = voice;
    synth.speak(utterance);
  } catch {}
}
