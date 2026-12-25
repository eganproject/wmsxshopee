"use client";

import { useLayoutEffect, useRef, type TextareaHTMLAttributes } from "react";
import clsx from "clsx";

/**
 * Textarea satu baris yang tingginya mengikuti isi (tanpa scrollbar), untuk kolom teks bebas di tabel baris dokumen:
 * teks panjang terbaca utuh, bukan terpotong seperti di <input type="text">.
 */
export function AutoTextarea({
    className,
    value,
    ...props
}: TextareaHTMLAttributes<HTMLTextAreaElement> & { value: string }) {
    const ref = useRef<HTMLTextAreaElement>(null);
    useLayoutEffect(() => {
        const el = ref.current;
        if (!el) return;
        const fit = () => {
            el.style.height = "0px";
            // scrollHeight tidak memuat border; ukuran kotak = border-box.
            el.style.height = `${el.scrollHeight + el.offsetHeight - el.clientHeight}px`;
        };
        fit();
        // Lebar kolom berubah (jendela diubah, sidebar diciutkan) → tinggi dihitung ulang.
        const observer =
            typeof ResizeObserver === "undefined"
                ? null
                : new ResizeObserver(() => fit());
        observer?.observe(el.parentElement ?? el);
        return () => observer?.disconnect();
    }, [value]);
    return (
        <textarea
            ref={ref}
            rows={1}
            value={value}
            className={clsx(
                "form-input resize-none overflow-hidden",
                className,
            )}
            {...props}
        />
    );
}
