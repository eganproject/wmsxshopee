"use client";

import { useEffect, useRef } from "react";
import clsx from "clsx";

type GlowingEffectProps = React.HTMLAttributes<HTMLDivElement> & {
  /** Jarak (px) di luar kartu tempat cahaya mulai muncul. */
  proximity?: number;
  /** Panjang busur yang menyala, dalam derajat keliling kartu. */
  spread?: number;
  /** Tebal garis cahaya (px). */
  borderWidth?: number;
  /** Tambahkan halo lembut (blur) di belakang garis. */
  halo?: boolean;
};

const OFF = -1e5;

/**
 * Busur cahaya di tepi kartu yang berputar mengikuti pointer dan memudar
 * saat pointer menjauh lebih dari `proximity` px. Letakkan sebagai anak
 * langsung dari kartu yang `relative`; radius sudut ikut kartu (rounded-[inherit]).
 * Fokus keyboard di dalam kartu menyalakan seluruh tepi; pengguna dengan
 * prefers-reduced-motion mendapat cahaya statis saat hover.
 */
export function GlowingEffect({ proximity = 64, spread = 80, borderWidth = 2, halo = true, className, style, ...props }: GlowingEffectProps) {
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    const reduce = matchMedia("(prefers-reduced-motion: reduce)");
    let x = OFF;
    let y = OFF;
    let angle = 0;
    let lit = false;
    let raf = 0;

    const frame = () => {
      raf = 0;
      if (reduce.matches) {
        el.style.removeProperty("--glow-o");
        return;
      }
      const r = el.getBoundingClientRect();
      const dx = Math.max(r.left - x, 0, x - r.right);
      const dy = Math.max(r.top - y, 0, y - r.bottom);
      const near = Math.max(0, 1 - Math.hypot(dx, dy) / Math.max(proximity, 1));
      el.style.setProperty("--glow-o", near.toFixed(3));
      if (!near) {
        lit = false;
        return;
      }
      // Sudut dari pusat kartu ke pointer; 0deg = atas, searah jarum jam (sama dengan conic-gradient).
      const target = (Math.atan2(x - r.left - r.width / 2, r.top + r.height / 2 - y) * 180) / Math.PI;
      // Bergerak lewat arah terpendek; langsung lompat saat cahaya baru muncul.
      const d = ((((target - angle) % 360) + 540) % 360) - 180;
      angle += !lit || Math.abs(d) < 0.5 ? d : d * 0.2;
      lit = true;
      el.style.setProperty("--glow-a", `${angle.toFixed(2)}deg`);
      if (Math.abs(d) >= 0.5) raf = requestAnimationFrame(frame);
    };
    const queue = () => {
      if (!raf) raf = requestAnimationFrame(frame);
    };
    const onMove = (e: PointerEvent) => {
      x = e.clientX;
      y = e.clientY;
      queue();
    };
    const onLeave = (e: PointerEvent) => {
      if (e.relatedTarget) return;
      x = y = OFF;
      queue();
    };
    const listen = (on: boolean) => {
      if (on) {
        document.addEventListener("pointermove", onMove, { passive: true });
        document.addEventListener("pointerout", onLeave);
        window.addEventListener("scroll", queue, { passive: true });
        queue();
      } else {
        document.removeEventListener("pointermove", onMove);
        document.removeEventListener("pointerout", onLeave);
        window.removeEventListener("scroll", queue);
      }
    };
    // Hanya dengarkan pointer selama kartu terlihat di layar.
    const io = new IntersectionObserver((entries) => listen(entries[entries.length - 1].isIntersecting));
    io.observe(el);

    return () => {
      io.disconnect();
      listen(false);
      cancelAnimationFrame(raf);
    };
  }, [proximity]);

  const arc = (
    <div className="glow-arc">
      <div className="glow-ring" />
    </div>
  );

  return (
    <div {...props} ref={ref} aria-hidden className={clsx("glow", className)} style={{ "--glow-s": `${spread}deg`, "--glow-w": `${borderWidth}px`, ...style } as React.CSSProperties}>
      {halo && <div className="glow-halo">{arc}</div>}
      {arc}
    </div>
  );
}
